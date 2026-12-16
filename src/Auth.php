<?php
declare(strict_types=1);

final class Auth
{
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

    public static function primaryUser(): ?array
    {
        $pdo = Database::getConnection();
        $user = $pdo->query('SELECT id, username, email FROM users ORDER BY id ASC LIMIT 1')->fetch();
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

    public static function attemptLogin(string $identifier, string $password): bool
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT id, username, email, password_hash FROM users WHERE username = :id OR email = :mail LIMIT 1'
        );
        $stmt->execute([':id' => trim($identifier), ':mail' => trim($identifier)]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            return false;
        }
        start_app_session();
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        return true;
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
        string $currentPassword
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

        if ($wantsPasswordChange || $wantsEmailChange) {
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
