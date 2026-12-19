<?php
declare(strict_types=1);

final class Auth
{
    public const OTP_LIFETIME_SECONDS = 600; // 10 Minuten

    public static function user(): ?array
    {
        start_app_session();
        if (empty($_SESSION['user_id'])) {
            return null;
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT id, username, email, created_at, updated_at FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => (int) $_SESSION['user_id']]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    public static function requireLogin(): array
    {
        require_installed();
        $user = self::user();
        if ($user === null) {
            redirect_to('/login');
        }
        return $user;
    }

    /**
     * Prüft reguläres Passwort ODER gültiges 1x-Passwort (10 Minuten gültig, einmalig nutzbar).
     * Rückgabe: ['ok' => bool, 'via_otp' => bool]
     */
    public static function attemptLogin(string $identifier, string $password): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT id, username, email, password_hash FROM users WHERE username = :id OR email = :mail LIMIT 1'
        );
        $stmt->execute([':id' => trim($identifier), ':mail' => trim($identifier)]);
        $user = $stmt->fetch();
        if (!$user) {
            return ['ok' => false, 'via_otp' => false];
        }

        // 1. Reguläres Passwort prüfen
        if (password_verify($password, (string) $user['password_hash'])) {
            start_app_session();
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['id'];
            unset($_SESSION['force_password_change']);
            return ['ok' => true, 'via_otp' => false];
        }

        // 2. Einmal-Passwort (10 Minuten gültig) prüfen
        $otpHash    = Settings::get('pw_reset_hash');
        $otpExpires = (int) Settings::get('pw_reset_expires', '0');
        $otpUserId  = (int) Settings::get('pw_reset_user_id', '0');

        if ($otpHash !== '' && $otpExpires > 0 && time() <= $otpExpires && $otpUserId === (int) $user['id']) {
            $normalizedInput = strtoupper(trim($password));
            if (password_verify($normalizedInput, $otpHash) || password_verify(trim($password), $otpHash)) {
                // Einmal-Passwort sofort entwerten (echtes 1x-Passwort)
                Settings::setMany([
                    'pw_reset_hash'    => '',
                    'pw_reset_expires' => '0',
                    'pw_reset_user_id' => '',
                ]);

                start_app_session();
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['force_password_change'] = true;
                return ['ok' => true, 'via_otp' => true];
            }
        }

        return ['ok' => false, 'via_otp' => false];
    }

    /**
     * Erzeugt ein gut lesbares Einmal-Passwort (z. B. K7M9-P4R2-W8), speichert den Hash
     * für exakt 10 Minuten und verschickt es an die hinterlegte E-Mail-Adresse.
     */
    public static function requestOneTimePassword(string $identifier): array
    {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return ['ok' => false, 'message' => 'Bitte gib deinen Benutzernamen oder deine E-Mail-Adresse ein.'];
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT id, username, email FROM users WHERE username = :id OR email = :mail LIMIT 1'
        );
        $stmt->execute([':id' => $identifier, ':mail' => $identifier]);
        $user = $stmt->fetch();

        if (!$user) {
            return [
                'ok'      => false,
                'message' => 'Zu diesen Angaben wurde kein Benutzerkonto gefunden.',
            ];
        }

        // Gut ablesbares 1x-Passwort ohne verwechselbare Zeichen (0/O, 1/I/L)
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $maxIdx = strlen($alphabet) - 1;
        $chars = '';
        for ($i = 0; $i < 10; $i++) {
            $chars .= $alphabet[random_int(0, $maxIdx)];
        }
        $otpCode = substr($chars, 0, 4) . '-' . substr($chars, 4, 4) . '-' . substr($chars, 8, 2);

        $expiresAt = time() + self::OTP_LIFETIME_SECONDS;
        Settings::setMany([
            'pw_reset_hash'    => password_hash($otpCode, PASSWORD_DEFAULT),
            'pw_reset_expires' => (string) $expiresAt,
            'pw_reset_user_id' => (string) $user['id'],
        ]);

        $mailRes = SmtpMailer::sendOneTimePassword((string) $user['email'], (string) $user['username'], $otpCode);
        if (!$mailRes['ok']) {
            // Bei Versandfehler Code wieder löschen
            Settings::setMany([
                'pw_reset_hash'    => '',
                'pw_reset_expires' => '0',
                'pw_reset_user_id' => '',
            ]);
            return $mailRes;
        }

        return [
            'ok'      => true,
            'message' => 'Ein Einmal-Passwort (10 Minuten gültig) wurde an deine hinterlegte E-Mail-Adresse gesendet.',
        ];
    }

    public static function loginById(int $userId): void
    {
        start_app_session();
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
    }

    public static function logout(): void
    {
        start_app_session();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                (bool) $params['secure'],
                (bool) $params['httponly']
            );
        }
        session_destroy();
    }

    public static function updateCredentials(
        int $userId,
        string $username,
        string $email,
        ?string $newPassword,
        string $currentPassword,
        bool $bypassCurrentPassword = false
    ): array {
        $username = trim($username);
        $email = trim($email);

        if ($username === '' || mb_strlen($username) < 3) {
            return ['ok' => false, 'message' => 'Der Benutzername muss mindestens 3 Zeichen lang sein.'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'Bitte gib eine gültige E-Mail-Adresse ein.'];
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT id, username, email, password_hash FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $existing = $stmt->fetch();
        if (!$existing) {
            return ['ok' => false, 'message' => 'Benutzerkonto nicht gefunden.'];
        }

        $wantsPasswordChange = ($newPassword !== null && $newPassword !== '');
        $wantsEmailChange = ($email !== $existing['email']);

        if (!$bypassCurrentPassword && ($wantsPasswordChange || $wantsEmailChange)) {
            if ($currentPassword === '' || !password_verify($currentPassword, (string) $existing['password_hash'])) {
                return ['ok' => false, 'message' => 'Bitte bestätige die Änderung mit deinem aktuellen Passwort.'];
            }
        }

        if ($wantsPasswordChange && mb_strlen($newPassword) < 8) {
            return ['ok' => false, 'message' => 'Das neue Passwort muss mindestens 8 Zeichen lang sein.'];
        }

        if ($wantsPasswordChange) {
            $upd = $pdo->prepare(
                'UPDATE users SET username = :u, email = :e, password_hash = :p WHERE id = :id'
            );
            $upd->execute([
                ':u'  => $username,
                ':e'  => $email,
                ':p'  => password_hash($newPassword, PASSWORD_DEFAULT),
                ':id' => $userId,
            ]);
            start_app_session();
            unset($_SESSION['force_password_change']);
        } else {
            $upd = $pdo->prepare('UPDATE users SET username = :u, email = :e WHERE id = :id');
            $upd->execute([
                ':u'  => $username,
                ':e'  => $email,
                ':id' => $userId,
            ]);
        }

        return ['ok' => true, 'message' => 'Zugangsdaten wurden erfolgreich gespeichert.'];
    }
}
