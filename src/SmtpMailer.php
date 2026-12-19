<?php
declare(strict_types=1);

/**
 * Abhängigkeitsfreier E-Mail-Versand:
 *  - Eigener SMTP-Server (AUTH PLAIN + AUTH LOGIN Fallback, SSL/STARTTLS)
 *  - streamersite.de Mailserver (über HTTPS-Relay ohne Passwörter im Repo)
 *  - Feedback an github@streamersite.de & 1x-Passwort (10 Min. gültig)
 */
final class SmtpMailer
{
    private const STREAMERSITE_RELAY_URL = 'https://streamersite.de/mail-relay/';

    public static function sendStreamReport(
        string $toEmail,
        string $username,
        string $channelName,
        array $snapshot,
        string $pdfBinary,
        string $pdfFilename
    ): array {
        $since = date('d.m.Y H:i', strtotime((string) ($snapshot['last_reset_at'] ?? 'now')));
        $record = (int) ($snapshot['hype_train_record'] ?? 0);

        if (Settings::resolveMailProvider() === 'external') {
            $subject = 'Stream-Bericht für ' . $channelName . ' (' . date('d.m.Y H:i') . ')';
            $body = "Hallo {$username},\n\n"
                . "im Anhang findest du deinen aktuellen PDF-Streambericht für den Kanal {$channelName}.\n"
                . "Zeitraum seit: {$since}\n"
                . "Bisheriger Hype-Train-Rekord: Stufe {$record}\n\n"
                . "Viele Grüße\nDein Stream Dashboard";

            return self::sendViaExternalSmtp($toEmail, $subject, $body, $pdfBinary, $pdfFilename);
        }

        return self::sendViaStreamersiteRelay([
            'type'              => 'report',
            'to_email'          => $toEmail,
            'username'          => $username,
            'channel_name'      => $channelName,
            'since'             => $since,
            'hype_train_record' => $record,
            'pdf_filename'      => $pdfFilename,
            'pdf_base64'        => base64_encode($pdfBinary),
        ]);
    }

    public static function sendTestMail(string $toEmail, string $username): array
    {
        if (Settings::resolveMailProvider() === 'external') {
            $subject = 'Test-E-Mail | Stream Dashboard';
            $body = "Hallo {$username},\n\n"
                . "dein E-Mail-Versand über deinen eigenen Mailserver funktioniert einwandfrei!\n"
                . "Gesendet am: " . date('d.m.Y H:i:s');

            return self::sendViaExternalSmtp($toEmail, $subject, $body, null, '');
        }

        return self::sendViaStreamersiteRelay([
            'type'     => 'test',
            'to_email' => $toEmail,
            'username' => $username,
        ]);
    }

    public static function sendOneTimePassword(string $toEmail, string $username, string $otpCode): array
    {
        if (Settings::resolveMailProvider() === 'external') {
            $subject = 'Dein Einmal-Passwort (10 Minuten gültig) | Stream Dashboard';
            $body = "Hallo {$username},\n\n"
                . "du hast ein Einmal-Passwort zum Anmelden angefordert.\n\n"
                . "Einmal-Passwort: {$otpCode}\n\n"
                . "Dieses Einmal-Passwort ist 10 Minuten gültig und kann genau einmal auf der Login-Seite verwendet werden.\n"
                . "Danach kannst du direkt im Benutzerkonto ein neues Passwort vergeben.\n\n"
                . "Falls du diese Anfrage nicht gestellt hast, kannst du diese E-Mail einfach ignorieren.";

            return self::sendViaExternalSmtp($toEmail, $subject, $body, null, '');
        }

        return self::sendViaStreamersiteRelay([
            'type'     => 'otp',
            'to_email' => $toEmail,
            'username' => $username,
            'otp_code' => $otpCode,
        ]);
    }

    public static function sendFeedback(string $senderName, string $senderEmail, string $message): array
    {
        return self::sendViaStreamersiteRelay([
            'type'         => 'feedback',
            'sender_name'  => $senderName,
            'sender_email' => $senderEmail,
            'message'      => $message,
        ]);
    }

    private static function sendViaStreamersiteRelay(array $payload): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'message' => 'PHP cURL-Erweiterung ist auf diesem Server nicht aktiviert.'];
        }

        $ch = curl_init(self::STREAMERSITE_RELAY_URL);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_TIMEOUT        => 25,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        $response = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($error !== '') {
            return ['ok' => false, 'message' => 'Verbindung zum streamersite.de-Mailserver fehlgeschlagen: ' . $error];
        }

        $json = is_string($response) ? json_decode($response, true) : null;
        if (is_array($json) && isset($json['ok'])) {
            return [
                'ok'      => (bool) $json['ok'],
                'message' => (string) ($json['message'] ?? ($json['ok'] ? 'E-Mail erfolgreich versendet.' : 'Versand fehlgeschlagen.')),
            ];
        }

        return [
            'ok'      => false,
            'message' => 'Unerwartete Antwort vom streamersite.de-Mailserver (HTTP ' . $status . ').',
        ];
    }

    private static function sendViaExternalSmtp(
        string $toEmail,
        string $subject,
        string $bodyText,
        ?string $pdfBinary,
        string $pdfFilename
    ): array {
        $host      = trim(Settings::get('smtp_host'));
        $port      = (int) Settings::get('smtp_port', '587');
        $enc       = Settings::get('smtp_encryption', 'tls');
        $user      = trim(Settings::get('smtp_user'));
        $pass      = Settings::get('smtp_pass');
        $fromName  = trim(Settings::get('smtp_from_name', 'Stream Dashboard')) ?: 'Stream Dashboard';
        $fromEmail = trim(Settings::get('smtp_from_email'));

        if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            $fromEmail = filter_var($user, FILTER_VALIDATE_EMAIL) ? $user : $toEmail;
        }

        $transport = ($enc === 'ssl') ? 'ssl://' . $host : 'tcp://' . $host;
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
            $ehloRes = self::command($socket, "EHLO {$ehloHost}", [250]);

            if ($enc === 'tls') {
                self::command($socket, 'STARTTLS', [220]);
                $cryptoOk = @stream_socket_enable_crypto(
                    $socket,
                    true,
                    STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT
                );
                if (!$cryptoOk) {
                    throw new RuntimeException('STARTTLS-Verschlüsselung konnte nicht aufgebaut werden.');
                }
                $ehloRes = self::command($socket, "EHLO {$ehloHost}", [250]);
            }

            if (stripos($ehloRes, 'PLAIN') !== false) {
                $authToken = base64_encode("\0" . $user . "\0" . $pass);
                try {
                    self::command($socket, 'AUTH PLAIN ' . $authToken, [235]);
                } catch (RuntimeException $plainErr) {
                    self::command($socket, 'AUTH LOGIN', [334]);
                    self::command($socket, base64_encode($user), [334]);
                    self::command($socket, base64_encode($pass), [235]);
                }
            } else {
                self::command($socket, 'AUTH LOGIN', [334]);
                self::command($socket, base64_encode($user), [334]);
                self::command($socket, base64_encode($pass), [235]);
            }

            self::command($socket, 'MAIL FROM:<' . $fromEmail . '>', [250]);
            self::command($socket, 'RCPT TO:<' . $toEmail . '>', [250, 251]);
            self::command($socket, 'DATA', [354]);

            $boundary = 'TSD_' . bin2hex(random_bytes(12));
            $headers = [
                'Date: ' . date(DATE_RFC2822),
                'From: =?UTF-8?B?' . base64_encode($fromName) . '?= <' . $fromEmail . '>',
                'To: <' . $toEmail . '>',
                'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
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

            $rawMessage = implode("\r\n", $headers) . "\r\n\r\n" . $body;
            $rawMessage = preg_replace('/^\./m', '..', $rawMessage);
            fwrite($socket, $rawMessage . "\r\n.\r\n");
            self::expect($socket, [250]);

            self::command($socket, 'QUIT', [221, 250]);
            fclose($socket);
            return ['ok' => true, 'message' => 'E-Mail erfolgreich über deinen eigenen Mailserver versendet.'];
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
