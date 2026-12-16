<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('CONFIG_FILE', APP_ROOT . '/config/config.php');
define('UPLOADS_DIR', APP_ROOT . '/uploads');

require_once __DIR__ . '/Crypto.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Settings.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/EventRepository.php';
require_once __DIR__ . '/TwitchApi.php';
require_once __DIR__ . '/SmtpMailer.php';
require_once __DIR__ . '/PdfReport.php';
require_once __DIR__ . '/Layout.php';

/**
 * Startet eine gehärtete PHP-Session.
 */
function start_app_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => app_base_path() ?: '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('TSD_SESSION');
    session_start();
}

/**
 * Ermittelt den Basis-Pfad (unterstützt Domain-Root und Unterordner).
 */
function app_base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
    $dir = dirname($scriptName);
    if (str_ends_with($dir, '/api')) {
        $dir = dirname($dir);
    }
    $dir = rtrim($dir, '/');
    $base = ($dir === '' || $dir === '.') ? '' : $dir;
    return $base;
}

/**
 * Erzeugt eine saubere relative URL ohne Dateiendungen.
 */
function app_url(string $path = '/'): string
{
    $path = '/' . ltrim($path, '/');
    return app_base_path() . $path;
}

/**
 * Erzeugt eine vollständige absolute URL (z. B. für Webhook-Callback & OAuth).
 */
function app_full_url(string $path = '/'): string
{
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);
    $scheme = $isHttps ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . app_url($path);
}

/**
 * Lädt die Konfiguration, falls vorhanden.
 */
function app_config(): ?array
{
    static $cfg = false;
    if ($cfg !== false) {
        return $cfg;
    }
    if (!is_file(CONFIG_FILE)) {
        $cfg = null;
        return null;
    }
    $loaded = require CONFIG_FILE;
    $cfg = is_array($loaded) ? $loaded : null;
    if ($cfg && !empty($cfg['timezone'])) {
        date_default_timezone_set((string) $cfg['timezone']);
    } else {
        date_default_timezone_set('Europe/Berlin');
    }
    return $cfg;
}

/**
 * Prüft, ob Konfiguration und mindestens ein Benutzer existieren.
 */
function is_app_installed(): bool
{
    $cfg = app_config();
    if ($cfg === null) {
        return false;
    }
    try {
        $pdo = Database::getConnection();
        $count = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        return $count > 0;
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Erzwingt abgeschlossenes Erst-Setup. Leitet andernfalls auf /setup um.
 */
function require_installed(): void
{
    if (!is_app_installed()) {
        redirect_to('/setup');
    }
}

/**
 * Saubere Weiterleitung ohne Dateiendung.
 */
function redirect_to(string $path): never
{
    header('Location: ' . app_url($path));
    exit;
}

/**
 * HTML-Escaping Kurzform.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * CSRF-Token abrufen oder erzeugen.
 */
function csrf_token(): string
{
    start_app_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Prüft das übermittelte CSRF-Token.
 */
function verify_csrf(?string $token): bool
{
    start_app_session();
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Sendet eine JSON-Antwort und beendet das Skript.
 */
function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

date_default_timezone_set('Europe/Berlin');
