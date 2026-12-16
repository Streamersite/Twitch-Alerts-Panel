<?php
declare(strict_types=1);

final class Layout
{
    public static function renderHead(string $title, string $theme = 'dark', string $logoVersion = '1'): void
    {
        $themeAttr = ($theme === 'light') ? 'light' : 'dark';
        $cssUrl = app_url('/assets/css/style.css') . '?v=1.0.0';
        $faviconUrl = app_url('/favicon') . '?v=' . rawurlencode($logoVersion);
        ?>
<!DOCTYPE html>
<html lang="de" data-theme="<?= e($themeAttr) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?></title>
    <link rel="icon" href="<?= e($faviconUrl) ?>">
    <link rel="stylesheet" href="<?= e($cssUrl) ?>">
    <script>
        (function () {
            var saved = localStorage.getItem('tsd_theme');
            if (saved === 'light' || saved === 'dark') {
                document.documentElement.setAttribute('data-theme', saved);
            }
        })();
    </script>
</head>
<body>
        <?php
    }

    public static function renderNavbar(string $activePage, array $user): void
    {
        $twitchName = Settings::get('twitch_display_name')
            ?: Settings::get('twitch_username')
            ?: (string) ($user['username'] ?? 'Twitch Dashboard');
        $logoVer = Settings::logoVersion();
        $logoUrl = app_url('/logo') . '?v=' . rawurlencode($logoVer);
        $soundEnabled = Settings::get('sound_enabled', '1') === '1';
        $theme = Settings::get('theme_mode', 'dark');
        $emailReady = Settings::isEmailReportReady();
        $csrf = csrf_token();
        ?>
<header class="navbar" data-csrf="<?= e($csrf) ?>" data-base-url="<?= e(app_base_path()) ?>" data-email-ready="<?= $emailReady ? '1' : '0' ?>">
    <!-- LINKS: Logo + Twitchname -->
    <div class="nav-left">
        <a href="<?= e(app_url('/')) ?>" class="brand-link">
            <img src="<?= e($logoUrl) ?>" alt="Logo" class="brand-logo">
            <span class="brand-name"><?= e($twitchName) ?></span>
        </a>
    </div>

    <!-- MITTIG: Panels, Benutzerkonto, Logout -->
    <nav class="nav-center" aria-label="Hauptnavigation">
        <a href="<?= e(app_url('/')) ?>" class="nav-link <?= $activePage === 'panels' ? 'active' : '' ?>">Panels</a>
        <a href="<?= e(app_url('/settings')) ?>" class="nav-link <?= $activePage === 'settings' ? 'active' : '' ?>">Benutzerkonto</a>
        <a href="<?= e(app_url('/logout')) ?>" class="nav-link nav-link-logout">Logout</a>
    </nav>

    <!-- RECHTS: Status, Dark/Light, Ton, Testalarm, Streambericht, Neuer Stream -->
    <div class="nav-right">
        <span id="statusBadge" class="status-badge status-connecting" title="Live-Verbindungsstatus">
            <span class="status-dot"></span>
            <span id="statusText">Verbindet</span>
        </span>

        <button type="button" id="themeToggleBtn" class="btn btn-icon" title="Dark-/Light-Mode umschalten" aria-label="Farbschema wechseln">
            <span id="themeIcon"><?= $theme === 'light' ? '&#9728;' : '&#9790;' ?></span>
        </button>

        <button type="button" id="soundToggleBtn" class="btn btn-icon <?= $soundEnabled ? 'is-active' : 'is-muted' ?>"
                data-enabled="<?= $soundEnabled ? '1' : '0' ?>"
                title="Hinweiston ein- oder ausschalten" aria-label="Hinweiston umschalten">
            <span id="soundIcon"><?= $soundEnabled ? '&#128266;' : '&#128263;' ?></span>
            <span class="btn-label-sm" id="soundLabel"><?= $soundEnabled ? 'Ton An' : 'Ton Aus' ?></span>
        </button>

        <button type="button" id="testAlarmBtn" class="btn btn-secondary" title="Zufälligen Testalarm auslösen">
            Testalarm
        </button>

        <?php if ($emailReady): ?>
            <button type="button" id="reportBtn" class="btn btn-primary" data-mode="email" title="Streambericht per E-Mail senden">
                Streambericht senden
            </button>
        <?php else: ?>
            <a href="<?= e(app_url('/report')) ?>" id="reportBtn" class="btn btn-primary" data-mode="download" title="Streambericht als PDF herunterladen">
                Streambericht downloaden
            </a>
        <?php endif; ?>

        <button type="button" id="resetStreamBtn" class="btn btn-danger" title="Aktuellen Stream-Stand zurücksetzen">
            Neuer Stream (Reset)
        </button>
    </div>
</header>

<div id="toastContainer" class="toast-container" aria-live="polite"></div>

<!-- Reset Sicherheitsabfrage Modal -->
<div id="resetModal" class="modal-backdrop" hidden>
    <div class="modal-card modal-sm" role="dialog" aria-modal="true" aria-labelledby="resetModalTitle">
        <div class="modal-header">
            <h2 id="resetModalTitle">Neuer Stream (Reset)</h2>
            <button type="button" class="modal-close" data-close-modal="resetModal" aria-label="Schließen">&times;</button>
        </div>
        <div class="modal-body">
            <p>Möchtest du den aktuellen Stream-Stand wirklich zurücksetzen?</p>
            <p class="text-muted">Alle 7 Panels starten danach wieder bei 0. Dein gespeicherter Hype-Train-Rekord bleibt erhalten.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-close-modal="resetModal">Abbrechen</button>
            <button type="button" id="confirmResetBtn" class="btn btn-danger">Ja, jetzt zurücksetzen</button>
        </div>
    </div>
</div>
        <?php
    }

    public static function renderFooter(array $scripts = []): void
    {
        echo '<script src="' . e(app_url('/assets/js/app.js')) . '?v=1.0.0"></script>' . "\n";
        foreach ($scripts as $script) {
            echo '<script src="' . e(app_url($script)) . '?v=1.0.0"></script>' . "\n";
        }
        echo "</body>\n</html>\n";
    }
}
