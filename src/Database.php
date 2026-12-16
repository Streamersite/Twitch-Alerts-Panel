<?php
declare(strict_types=1);

final class Database
{
    private static ?PDO $pdo = null;

    public static function getConnection(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $cfg = app_config();
        if ($cfg === null || empty($cfg['db'])) {
            throw new RuntimeException('Datenbankkonfiguration fehlt.');
        }

        $db = $cfg['db'];
        self::$pdo = self::createPdo(
            (string) ($db['host'] ?? '127.0.0.1'),
            (int) ($db['port'] ?? 3306),
            (string) ($db['name'] ?? ''),
            (string) ($db['user'] ?? ''),
            (string) ($db['pass'] ?? ''),
            (string) ($db['charset'] ?? 'utf8mb4')
        );

        return self::$pdo;
    }

    public static function createPdo(
        string $host,
        int $port,
        string $name,
        string $user,
        string $pass,
        string $charset = 'utf8mb4'
    ): PDO {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $name, $charset);
        return new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
}
