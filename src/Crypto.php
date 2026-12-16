<?php
declare(strict_types=1);

final class Crypto
{
    private const CIPHER = 'aes-256-gcm';

    public static function encrypt(string $plaintext): string
    {
        if ($plaintext === '') {
            return '';
        }
        $key = self::getKey();
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag);
        if ($ciphertext === false) {
            throw new RuntimeException('Verschlüsselung fehlgeschlagen.');
        }
        return 'enc::' . base64_encode($iv . $tag . $ciphertext);
    }

    public static function decrypt(?string $encoded): string
    {
        if ($encoded === null || $encoded === '') {
            return '';
        }
        if (!str_starts_with($encoded, 'enc::')) {
            return $encoded;
        }
        $raw = base64_decode(substr($encoded, 5), true);
        if ($raw === false || strlen($raw) < 29) {
            return '';
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $ciphertext = substr($raw, 28);
        $plaintext = openssl_decrypt($ciphertext, self::CIPHER, self::getKey(), OPENSSL_RAW_DATA, $iv, $tag);
        return $plaintext === false ? '' : $plaintext;
    }

    private static function getKey(): string
    {
        $cfg = app_config();
        $hex = $cfg['app_key'] ?? '';
        $bin = @hex2bin($hex);
        if ($bin === false || strlen($bin) !== 32) {
            return hash('sha256', (string) $hex, true);
        }
        return $bin;
    }
}
