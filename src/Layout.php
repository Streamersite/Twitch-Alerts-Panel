<?php
declare(strict_types=1);

final class Layout
{
    public static function renderHead(
        string $title,
        string $theme = 'dark',
        string $logoVersion = '1',
        string $bodyClass = ''
    ): void {
        $themeAttr = ($theme === 'light') ? 'light' : 'dark';
        $cssUrl = app_url('/assets/css/style.css') . '?v=1.5.0';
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
<body<?= $bodyClass !== '' ? ' class="' . e($bodyClass) . '"' : '' ?>>
        <?php
    }

    public static function renderNavbar(string $activePage, array $user): void
    {
        $twitchName = Settings::get('twitch_display_name')
            ?: Settings::get('twitch_username')
            ?: (string) ($user['username'] ?? 'Stream Dashboard');
        $logoVer = Settings::logoVersion();
        $logoUrl = app_url('/logo') . '?v=' . rawurlencode($logoVer);
        $soundEnabled = Settings::get('sound_enabled', '1') === '1';
        $soundVolume = Settings::soundVolume();
        $theme = Settings::get('theme_mode', 'dark');
        $mailProvider = Settings::resolveMailProvider();
        $streamStatus = TwitchApi::getStreamStatus();
        $csrf = csrf_token();
        ?>
<header class="navbar" data-csrf="<?= e($csrf) ?>" data-base-url="<?= e(app_base_path()) ?>">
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

    <!-- RECHTS: Status, Dark/Light, Ton + Lautstärke, Testalarm, Streambericht erhalten, Feedback, Neuer Stream -->
    <div class="nav-right">
        <span id="statusBadge" class="status-badge status-<?= e($streamStatus['mode']) ?>" title="Twitch Verbindungs- &amp; Streamstatus">
            <span class="status-dot"></span>
            <span id="statusText"><?= e($streamStatus['label']) ?></span>
        </span>

        <button type="button" id="themeToggleBtn" class="btn btn-icon" title="Dark-/Light-Mode umschalten" aria-label="Farbschema wechseln">
            <span id="themeIcon"><?= $theme === 'light' ? '&#9728;' : '&#9790;' ?></span>
        </button>

        <div class="sound-control" title="Hinweiston ein/aus &amp; Lautstärke">
            <button type="button" id="soundToggleBtn" class="btn btn-icon sound-toggle-btn <?= $soundEnabled ? 'is-active' : 'is-muted' ?>"
                    data-enabled="<?= $soundEnabled ? '1' : '0' ?>"
                    aria-label="Hinweiston umschalten">
                <span id="soundIcon"><?= $soundEnabled ? '&#128266;' : '&#128263;' ?></span>
                <span class="btn-label-sm" id="soundLabel"><?= $soundEnabled ? 'Ton An' : 'Ton Aus' ?></span>
            </button>
            <input type="range" id="volumeSlider" class="volume-slider" min="0" max="100" step="5"
                   value="<?= $soundVolume ?>" aria-label="Lautstärke Hinweiston"
                   title="Lautstärke: <?= $soundVolume ?>%">
        </div>

        <button type="button" id="testAlarmBtn" class="btn btn-secondary" title="Alle 7 Panels nacheinander einmal testen">
            Testalarm
        </button>

        <button type="button" id="openReportModalBtn" class="btn btn-primary" title="Streambericht herunterladen oder per E-Mail erhalten">
            Streambericht erhalten
        </button>

        <button type="button" id="openFeedbackModalBtn" class="btn btn-secondary" title="Feedback zum Dashboard senden">
            Feedback
        </button>

        <button type="button" id="resetStreamBtn" class="btn btn-danger" title="Aktuellen Stream-Stand zurücksetzen">
            Neuer Stream (Reset)
        </button>
    </div>
</header>

<div id="toastContainer" class="toast-container" aria-live="polite"></div>

<!-- Streambericht erhalten Popup -->
<div id="reportModal" class="modal-backdrop" hidden>
    <div class="modal-card modal-sm" role="dialog" aria-modal="true" aria-labelledby="reportModalTitle">
        <div class="modal-header">
            <h2 id="reportModalTitle">Streambericht erhalten</h2>
            <button type="button" class="modal-close" data-close-modal="reportModal" aria-label="Schließen">&times;</button>
        </div>
        <div class="modal-body">
            <p>Wie möchtest du den aktuellen PDF-Streambericht erhalten?</p>
            <p class="text-muted">
                Bei <strong>E-Mail</strong> wird der Bericht an <strong><?= e($user['email']) ?></strong> gesendet
                (<?= $mailProvider === 'external' ? 'über deinen eigenen Mailserver' : 'Absender: notification@streamersite.de' ?>).
            </p>
            <div class="report-modal-actions">
                <a href="<?= e(app_url('/report')) ?>" id="modalReportDownloadBtn" class="btn btn-primary">Download</a>
                <button type="button" id="modalReportEmailBtn" class="btn btn-accent">E-Mail</button>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-close-modal="reportModal">Abbrechen</button>
        </div>
    </div>
</div>

<!-- Feedback senden Popup -->
<div id="feedbackModal" class="modal-backdrop" hidden>
    <div class="modal-card modal-sm" role="dialog" aria-modal="true" aria-labelledby="feedbackModalTitle">
        <div class="modal-header">
            <h2 id="feedbackModalTitle">Feedback</h2>
            <button type="button" class="modal-close" data-close-modal="feedbackModal" aria-label="Schließen">&times;</button>
        </div>
        <div class="modal-body">
            <div id="feedbackFormWrap">
                <p class="text-muted">Hast du Wünsche, Ideen oder einen Fehler gefunden? Schreib uns direkt dein Feedback:</p>
                <div class="form-group">
                    <label for="feedbackMessage">Dein Feedback</label>
                    <textarea id="feedbackMessage" class="feedback-textarea" rows="5" maxlength="4000" placeholder="Schreibe hier dein Feedback..."></textarea>
                </div>
                <small class="form-hint">
                    Absender: <strong><?= e($twitchName) ?></strong> (<?= e($user['email']) ?>)
                </small>
            </div>
            <div id="feedbackSuccessBox" class="feedback-success-box" hidden>
                <strong>Danke für dein Feedback!</strong>
                <p class="text-muted">Dieses Fenster schließt sich in 3 Sekunden automatisch.</p>
            </div>
        </div>
        <div class="modal-footer" id="feedbackModalFooter">
            <button type="button" class="btn btn-secondary" data-close-modal="feedbackModal">Abbrechen</button>
            <button type="button" id="sendFeedbackBtn" class="btn btn-primary">Senden</button>
        </div>
    </div>
</div>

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
        echo '<script src="' . e(app_url('/assets/js/app.js')) . '?v=1.5.0"></script>' . "\n";
        foreach ($scripts as $script) {
            echo '<script src="' . e(app_url($script)) . '?v=1.5.0"></script>' . "\n";
        }
        echo "</body>\n</html>\n";
    }
}
