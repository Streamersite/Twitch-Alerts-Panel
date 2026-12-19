<?php
declare(strict_types=1);

final class Settings
{
    private const ENCRYPTED_KEYS = [
        'twitch_client_secret',
        'twitch_user_token',
        'twitch_refresh_token',
        'twitch_app_token',
        'smtp_pass',
    ];

    private static ?array $cache = null;

    public static function all(bool $fresh = false): array
    {
        if (self::$cache !== null && !$fresh) {
            return self::$cache;
        }
        $pdo = Database::getConnection();
        $rows = $pdo->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
        $result = [];
        foreach ($rows as $row) {
            $key = (string) $row['setting_key'];
            $val = (string) ($row['setting_value'] ?? '');
            if (in_array($key, self::ENCRYPTED_KEYS, true)) {
                $val = Crypto::decrypt($val);
            }
            $result[$key] = $val;
        }
        self::$cache = $result;
        return $result;
    }

    public static function get(string $key, string $default = ''): string
    {
        $all = self::all();
        return array_key_exists($key, $all) ? (string) $all[$key] : $default;
    }

    public static function set(string $key, string $value): void
    {
        $storeValue = in_array($key, self::ENCRYPTED_KEYS, true)
            ? Crypto::encrypt($value)
            : $value;

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO settings (setting_key, setting_value)
             VALUES (:k, :v)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        $stmt->execute([':k' => $key, ':v' => $storeValue]);

        if (self::$cache !== null) {
            self::$cache[$key] = $value;
        }
    }

    public static function setMany(array $pairs): void
    {
        foreach ($pairs as $k => $v) {
            self::set((string) $k, (string) $v);
        }
    }

    public static function hasExternalSmtpConfigured(): bool
    {
        return trim(self::get('smtp_host')) !== ''
            && trim(self::get('smtp_user')) !== ''
            && self::get('smtp_pass') !== '';
    }

    /**
     * Ermittelt den aktiven Mail-Anbieter für Streamberichte:
     * Nur wenn "external" gewählt UND vollständig konfiguriert ist, wird der eigene Mailserver genutzt.
     * In allen anderen Fällen greift automatisch der streamersite.de Mailserver.
     */
    public static function resolveMailProvider(): string
    {
        $mode = self::get('report_mode', 'streamersite');
        if ($mode === 'external' && self::hasExternalSmtpConfigured()) {
            return 'external';
        }
        return 'streamersite';
    }

    public static function soundVolume(): int
    {
        $vol = (int) self::get('sound_volume', '70');
        return max(0, min(100, $vol));
    }

    public static function logoVersion(): string
    {
        return self::get('logo_updated_at', '1');
    }
}
