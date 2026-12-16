<?php
declare(strict_types=1);

/**
 * Abhängigkeitsfreier E-Mail-Versand (SMTP mit STARTTLS/SSL + PHP mail() Fallback).
 * Unterstützt UTF-8 Betreff/Text sowie binäre PDF-Anhänge.
 */
final class SmtpMailer
{
    public static function sendWithSettings(
        string $toEmail,
        string $subject,
        string $bodyText,
        ?string $pdfBinary = null,
        string $pdfFilename = 'stream-bericht.pdf'
    ): array {
        $method = Settings::get('mail_method', 'smtp');
        $fromName = Settings::get('smtp_from_name', 'Twitch Stream Dashboard');
        $fromEmail = Settings::get('smtp_from_email');

        if ($method === 'mail') {
            if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
                $host = preg_replace('/^www\./', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
                $fromEmail = 'noreply@' . ($host ?: 'localhost.local');
            }
            return self::sendViaPhpMail($toEmail, $fromEmail, $fromName, $subject, $bodyText, $pdfBinary, $pdfFilename);
        }

        $host = trim(Settings::get('smtp_host'));
        $port = (int) Settings::get('smtp_port', '587');
        $enc  = Settings::get('smtp_encryption', 'tls');
        $user = trim(Settings::get('smtp_user'));
        $pass = Settings::get('smtp_pass');

        if ($host === '' || $user === '' || $pass === '') {
            return ['ok' => false, 'message' => 'SMTP-Zugangsdaten sind unvollständig.'];
        }
        if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            $fromEmail = filter_var($user, FILTER_VALIDATE_EMAIL) ? $user : $toEmail;
        }

        return self::sendViaSmtp(
            $host,
            $port,
            $enc,
            $user,
            $pass,
            $fromEmail,
            $fromName,
            $toEmail,
            $subject,
            $bodyText,
            $pdfBinary,
            $pdfFilename
        );
    }

    private static function buildMimeMessage(
        string $fromEmail,
        string $fromName,
        string $toEmail,
        string $subject,
        string $bodyText,
        ?string $pdfBinary,
        string $pdfFilename
    ): array {
        $boundary = 'TSD_' . bin2hex(random_bytes(12));
        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $encodedFromName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';

        $headers = [
            'Date: ' . date(DATE_RFC2822),
            'From: ' . $encodedFromName . ' <' . $fromEmail . '>',
            'To: <' . $toEmail . '>',
            'Subject: ' . $encodedSubject,
            'MIME-Version: 1.0',
        ];

        if ($pdfBinary !== null) {
            $headers[] = 'Content-Type: multipart/mixed; boundary="' . $boundary . '"';
            $body  = "--{$boundary}\r\n";
            $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
            $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
            $body .= chunk_split(base64_encode($bodyText)) . "\r\n";
            $body .= "--{$boundary}\r\n";
            $body .= 'Content-Type: application/pdf; name="' . $pdfFilename . '"' . "\r\n";
            $body .= "Content-Transfer-Encoding: base64\r\n";
            $body .= 'Content-Disposition: attachment; filename="' . $pdfFilename . '"' . "\r\n\r\n";
            $body .= chunk_split(base64_encode($pdfBinary)) . "\r\n";
            $body .= "--{$boundary}--\r\n";
        } else {
            $headers[] = 'Content-Type: text/plain; charset=UTF-8';
            $headers[] = 'Content-Transfer-Encoding: base64';
            $body = chunk_split(base64_encode($bodyText));
        }

        return ['headers' => $headers, 'body' => $body, 'encodedSubject' => $encodedSubject];
    }

    private static function sendViaPhpMail(
        string $toEmail,
        string $fromEmail,
        string $fromName,
        string $subject,
        string $bodyText,
        ?string $pdfBinary,
        string $pdfFilename
    ): array {
        $mime = self::buildMimeMessage($fromEmail, $fromName, $toEmail, $subject, $bodyText, $pdfBinary, $pdfFilename);
        // To & Subject entfernt, da mail() diese als Parameter setzt
        $mailHeaders = array_filter($mime['headers'], static function (string $h): bool {
            return !str_starts_with($h, 'To:') && !str_starts_with($h, 'Subject:');
        });

        $ok = @mail($toEmail, $mime['encodedSubject'], $mime['body'], implode("\r\n", $mailHeaders));
        if (!$ok) {
            return [
                'ok'      => false,
                'message' => 'PHP mail() wurde vom Server abgelehnt. Bitte wechsle auf SMTP (z. B. Gmail, GMX oder Webspace-Postfach).',
            ];
        }
        return ['ok' => true, 'message' => 'E-Mail erfolgreich über Server-Standard versendet.'];
    }

    private static function sendViaSmtp(
        string $host,
        int $port,
        string $encryption,
        string $username,
        string $password,
        string $fromEmail,
        string $fromName,
        string $toEmail,
        string $subject,
        string $bodyText,
        ?string $pdfBinary,
        string $pdfFilename
    ): array {
        $transport = ($encryption === 'ssl') ? 'ssl://' . $host : 'tcp://' . $host;
        $ctx = stream_context_create([
            'ssl' => [
                'verify_peer'       => true,
                'verify_peer_name'  => true,
                'allow_self_signed' => false,
            ],
        ]);

        $socket = @stream_socket_client($transport . ':' . $port, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$socket) {
            return ['ok' => false, 'message' => "SMTP-Verbindung fehlgeschlagen ({$errno}): {$errstr}"];
        }

        stream_set_timeout($socket, 15);

        try {
            self::expect($socket, [220]);
            $ehloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', $_SERVER['HTTP_HOST'] ?? 'localhost') ?: 'localhost';
            self::command($socket, "EHLO {$ehloHost}", [250]);

            if ($encryption === 'tls') {
                self::command($socket, 'STARTTLS', [220]);
                $cryptoOk = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT);
                if (!$cryptoOk) {
                    throw new RuntimeException('STARTTLS-Verschlüsselung konnte nicht aufgebaut werden.');
                }
                self::command($socket, "EHLO {$ehloHost}", [250]);
            }

            self::command($socket, 'AUTH LOGIN', [334]);
            self::command($socket, base64_encode($username), [334]);
            self::command($socket, base64_encode($password), [235]);

            self::command($socket, 'MAIL FROM:<' . $fromEmail . '>', [250]);
            self::command($socket, 'RCPT TO:<' . $toEmail . '>', [250, 251]);
            self::command($socket, 'DATA', [354]);

            $mime = self::buildMimeMessage($fromEmail, $fromName, $toEmail, $subject, $bodyText, $pdfBinary, $pdfFilename);
            $rawMessage = implode("\r\n", $mime['headers']) . "\r\n\r\n" . $mime['body'];
            // Dot-Stuffing nach RFC 5321
            $rawMessage = preg_replace('/^\./m', '..', $rawMessage);
            fwrite($socket, $rawMessage . "\r\n.\r\n");
            self::expect($socket, [250]);

            self::command($socket, 'QUIT', [221, 250]);
            fclose($socket);
            return ['ok' => true, 'message' => 'E-Mail erfolgreich per SMTP versendet.'];
        } catch (Throwable $e) {
            if (is_resource($socket)) {
                @fclose($socket);
            }
            return ['ok' => false, 'message' => 'SMTP-Fehler: ' . $e->getMessage()];
        }
    }

    private static function command($socket, string $cmd, array $expectedCodes): string
    {
        fwrite($socket, $cmd . "\r\n");
        return self::expect($socket, $expectedCodes);
    }

    private static function expect($socket, array $expectedCodes): string
    {
        $response = '';
        while (($line = fgets($socket, 515)) !== false) {
            $response .= $line;
            if (strlen($line) >= 4 && $line[3] === ' ') {
                break;
            }
        }
        $code = (int) substr($response, 0, 3);
        if (!in_array($code, $expectedCodes, true)) {
            throw new RuntimeException(trim($response) ?: ('Unerwarteter SMTP-Code ' . $code));
        }
        return $response;
    }
}
