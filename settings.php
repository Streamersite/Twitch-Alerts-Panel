<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Bootstrap.php';

$user = Auth::requireLogin();
start_app_session();

$flashSuccess = $_SESSION['flash_success'] ?? '';
$flashError   = $_SESSION['flash_error'] ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $_SESSION['flash_error'] = 'Ungültiges Sicherheits-Token. Bitte versuche es erneut.';
        redirect_to('/settings');
    }

    $section = (string) ($_POST['section'] ?? '');

    if ($section === 'credentials') {
        $res = Auth::updateCredentials(
            (int) $user['id'],
            (string) ($_POST['username'] ?? ''),
            (string) ($_POST['email'] ?? ''),
            (string) ($_POST['new_password'] ?? ''),
            (string) ($_POST['current_password'] ?? '')
        );
        if ($res['ok']) {
            $_SESSION['flash_success'] = $res['message'];
        } else {
            $_SESSION['flash_error'] = $res['message'];
        }
        redirect_to('/settings');
    }

    if ($section === 'twitch') {
        $clientId = trim((string) ($_POST['twitch_client_id'] ?? ''));
        $clientSecret = trim((string) ($_POST['twitch_client_secret'] ?? ''));
        $twitchUser = ltrim(trim((string) ($_POST['twitch_username'] ?? '')), '@');

        Settings::set('twitch_client_id', $clientId);
        Settings::set('twitch_username', $twitchUser);
        if ($clientSecret !== '') {
            Settings::set('twitch_client_secret', $clientSecret);
        }

        if (TwitchApi::isConfigured()) {
            $tokenRes = TwitchApi::getAppAccessToken();
            if ($tokenRes['ok']) {
                $lookup = TwitchApi::lookupBroadcaster($twitchUser, $tokenRes['access_token']);
                if ($lookup['ok']) {
                    $_SESSION['flash_success'] = 'Twitch-Verbindung gespeichert. Kanal erkannt: ' . $lookup['display_name'] . ' (ID: ' . $lookup['id'] . ').';
                } else {
                    $_SESSION['flash_error'] = 'Daten gespeichert, aber ' . $lookup['message'];
                }
            } else {
                $_SESSION['flash_error'] = 'Daten gespeichert, aber ' . $tokenRes['message'];
            }
        } else {
            $_SESSION['flash_success'] = 'Twitch-Einstellungen wurden gespeichert.';
        }
        redirect_to('/settings');
    }

    if ($section === 'email') {
        $allowedModes = ['download', 'streamersite', 'external'];
        $reportMode = in_array($_POST['report_mode'] ?? 'download', $allowedModes, true)
            ? (string) $_POST['report_mode']
            : 'download';

        $smtpEnc = in_array($_POST['smtp_encryption'] ?? 'tls', ['tls', 'ssl', 'none'], true)
            ? (string) $_POST['smtp_encryption']
            : 'tls';

        Settings::setMany([
            'report_mode'     => $reportMode,
            'smtp_host'       => trim((string) ($_POST['smtp_host'] ?? '')),
            'smtp_port'       => (string) max(1, (int) ($_POST['smtp_port'] ?? 587)),
            'smtp_encryption' => $smtpEnc,
            'smtp_user'       => trim((string) ($_POST['smtp_user'] ?? '')),
            'smtp_from_email' => trim((string) ($_POST['smtp_from_email'] ?? '')),
            'smtp_from_name'  => trim((string) ($_POST['smtp_from_name'] ?? 'Twitch Stream Dashboard')),
        ]);

        $smtpPass = (string) ($_POST['smtp_pass'] ?? '');
        if ($smtpPass !== '') {
            Settings::set('smtp_pass', $smtpPass);
        }

        $_SESSION['flash_success'] = 'PDF- & E-Mail-Versandeinstellungen wurden gespeichert.';
        redirect_to('/settings');
    }

    if ($section === 'hypetrain') {
        $record = max(0, (int) ($_POST['hype_train_record'] ?? 0));
        Settings::set('hype_train_record', (string) $record);
        $_SESSION['flash_success'] = 'Hype-Train-Rekord wurde auf Stufe ' . $record . ' gesetzt.';
        redirect_to('/settings');
    }

    if ($section === 'logo_upload') {
        if (!isset($_FILES['logo_file']) || $_FILES['logo_file']['error'] !== UPLOAD_ERR_OK) {
            $_SESSION['flash_error'] = 'Bitte wähle eine gültige Bilddatei (PNG, JPG, WebP oder SVG) aus.';
            redirect_to('/settings');
        }
        $file = $_FILES['logo_file'];
        if ($file['size'] > 2 * 1024 * 1024) {
            $_SESSION['flash_error'] = 'Das Logo darf maximal 2 MB groß sein.';
            redirect_to('/settings');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($file['tmp_name']);
        $allowed = [
            'image/png'     => 'png',
            'image/jpeg'    => 'jpg',
            'image/webp'    => 'webp',
            'image/svg+xml' => 'svg',
        ];
        if (!isset($allowed[$mime])) {
            $_SESSION['flash_error'] = 'Nicht unterstütztes Bildformat. Erlaubt sind PNG, JPG, WebP und SVG.';
            redirect_to('/settings');
        }

        $oldFile = Settings::get('custom_logo_file');
        if ($oldFile !== '' && is_file(UPLOADS_DIR . '/' . basename($oldFile))) {
            @unlink(UPLOADS_DIR . '/' . basename($oldFile));
        }

        $ext = $allowed[$mime];
        $newName = 'custom_logo.' . $ext;
        $target = UPLOADS_DIR . '/' . $newName;

        if (!move_uploaded_file($file['tmp_name'], $target)) {
            $_SESSION['flash_error'] = 'Logo konnte nicht im Ordner uploads/ gespeichert werden (Schreibrechte prüfen).';
            redirect_to('/settings');
        }

        Settings::setMany([
            'custom_logo_file' => $newName,
            'logo_updated_at'  => (string) time(),
        ]);
        $_SESSION['flash_success'] = 'Logo wurde gespeichert und ist ab sofort als Login-Logo, Navigations-Logo und Favicon aktiv.';
        redirect_to('/settings');
    }

    if ($section === 'logo_delete') {
        $oldFile = Settings::get('custom_logo_file');
        if ($oldFile !== '' && is_file(UPLOADS_DIR . '/' . basename($oldFile))) {
            @unlink(UPLOADS_DIR . '/' . basename($oldFile));
        }
        Settings::setMany([
            'custom_logo_file' => '',
            'logo_updated_at'  => (string) time(),
        ]);
        $_SESSION['flash_success'] = 'Eigenes Logo wurde gelöscht. Das Standard-Logo ist wieder aktiv.';
        redirect_to('/settings');
    }
}

$s = Settings::all(true);
$theme = $s['theme_mode'] ?? 'dark';
$logoVer = Settings::logoVersion();
$hasCustomLogo = !empty($s['custom_logo_file']) && is_file(UPLOADS_DIR . '/' . basename($s['custom_logo_file']));
$webhookUrl = app_full_url('/webhook');
$oauthRedirectUrl = app_full_url('/twitch-auth');
$oauthState = bin2hex(random_bytes(16));
$_SESSION['twitch_oauth_state'] = $oauthState;
$authorizeUrl = TwitchApi::isConfigured() ? TwitchApi::buildAuthorizeUrl($oauthState) : '';

$reportMode = $s['report_mode'] ?? 'download';
if ($reportMode === 'email') {
    $reportMode = 'external';
}

Layout::renderHead('Benutzerkonto | Twitch Stream Dashboard', $theme, $logoVer);
Layout::renderNavbar('settings', $user);
?>

<main class="settings-main">
    <div class="settings-container">
        <div class="page-intro">
            <h1>Benutzerkonto &amp; Einstellungen</h1>
            <p class="text-muted">Verwalte deine Zugangsdaten, Twitch-Verbindung, E-Mail-Berichte, Hype-Train-Rekord und dein Logo.</p>
        </div>

        <?php if ($flashSuccess !== ''): ?>
            <div class="alert alert-success"><?= e($flashSuccess) ?></div>
        <?php endif; ?>
        <?php if ($flashError !== ''): ?>
            <div class="alert alert-error"><?= e($flashError) ?></div>
        <?php endif; ?>

        <!-- 1. Zugangsdaten ändern -->
        <section class="settings-card">
            <div class="settings-card-header">
                <h2>1. Zugangsdaten ändern</h2>
            </div>
            <form method="post" action="<?= e(app_url('/settings')) ?>" class="stack-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="section" value="credentials">

                <div class="form-grid-2">
                    <div class="form-group">
                        <label for="cred_username">Benutzername</label>
                        <input type="text" id="cred_username" name="username" value="<?= e($user['username']) ?>" minlength="3" required>
                    </div>
                    <div class="form-group">
                        <label for="cred_email">E-Mail-Adresse</label>
                        <input type="email" id="cred_email" name="email" value="<?= e($user['email']) ?>" required>
                        <small class="form-hint">Diese Adresse wird automatisch als Empfänger für deinen Streambericht und als Antwortadresse bei Feedback verwendet.</small>
                    </div>
                </div>

                <div class="form-grid-2">
                    <div class="form-group">
                        <label for="cred_new_pw">Neues Passwort (optional)</label>
                        <input type="password" id="cred_new_pw" name="new_password" minlength="8" autocomplete="new-password" placeholder="Leer lassen, um es beizubehalten">
                    </div>
                    <div class="form-group">
                        <label for="cred_current_pw">Aktuelles Passwort</label>
                        <input type="password" id="cred_current_pw" name="current_password" autocomplete="current-password" placeholder="Erforderlich bei E-Mail- oder Passwortänderung">
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Zugangsdaten speichern</button>
                </div>
            </form>
        </section>

        <!-- 2. Twitch-Verbindung -->
        <section class="settings-card">
            <div class="settings-card-header">
                <h2>2. Twitch-Verbindung</h2>
                <button type="button" class="btn btn-secondary btn-sm" id="openTwitchHelpBtn">
                    ? Hilfe: Wie bekomme ich die Schlüssel?
                </button>
            </div>

            <form method="post" action="<?= e(app_url('/settings')) ?>" class="stack-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="section" value="twitch">

                <div class="form-grid-2">
                    <div class="form-group">
                        <label for="twitch_username">Twitchname</label>
                        <input type="text" id="twitch_username" name="twitch_username" value="<?= e($s['twitch_username'] ?? '') ?>" placeholder="z. B. dein_kanalname" required>
                    </div>
                    <div class="form-group">
                        <label for="twitch_client_id">Twitch-Client-ID</label>
                        <input type="text" id="twitch_client_id" name="twitch_client_id" value="<?= e($s['twitch_client_id'] ?? '') ?>" placeholder="Aus der Twitch Developer Console" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="twitch_client_secret">Twitch-Client-Secret</label>
                    <input type="password" id="twitch_client_secret" name="twitch_client_secret"
                           placeholder="<?= !empty($s['twitch_client_secret']) ? '•••••••••••• (bereits sicher verschlüsselt gespeichert – nur zum Ändern ausfüllen)' : 'Client-Secret einfügen' ?>">
                </div>

                <div class="info-box">
                    <div class="copy-row">
                        <div>
                            <strong>OAuth-Weiterleitungs-URL (in Twitch Dev Console eintragen):</strong>
                            <code id="oauthUrlCode"><?= e($oauthRedirectUrl) ?></code>
                        </div>
                        <button type="button" class="btn btn-secondary btn-sm" data-copy="#oauthUrlCode">Kopieren</button>
                    </div>
                    <div class="copy-row">
                        <div>
                            <strong>EventSub Webhook-URL (automatisch verwendet):</strong>
                            <code id="webhookUrlCode"><?= e($webhookUrl) ?></code>
                        </div>
                        <button type="button" class="btn btn-secondary btn-sm" data-copy="#webhookUrlCode">Kopieren</button>
                    </div>
                </div>

                <div class="form-actions form-actions-wrap">
                    <button type="submit" class="btn btn-primary">Twitch-Daten speichern</button>
                    <?php if (TwitchApi::isConfigured()): ?>
                        <a href="<?= e($authorizeUrl) ?>" class="btn btn-accent">Mit Twitch autorisieren &amp; EventSub aktivieren</a>
                        <button type="button" id="registerEventSubBtn" class="btn btn-secondary">EventSub-Webhooks erneut prüfen</button>
                    <?php endif; ?>
                </div>
            </form>
        </section>

        <!-- 3. PDF-Streambericht & E-Mail-Versand (Reihenfolge: a) Download, b) Per E-Mail, c) Eigener Mailserver) -->
        <section class="settings-card">
            <div class="settings-card-header">
                <h2>3. PDF-Streambericht &amp; E-Mail-Versand</h2>
            </div>

            <form method="post" action="<?= e(app_url('/settings')) ?>" class="stack-form" id="emailSettingsForm">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="section" value="email">

                <div class="mode-toggle-group mode-toggle-group-3" role="radiogroup" aria-label="Versandart für den PDF-Streambericht">
                    <label class="mode-option <?= $reportMode === 'download' ? 'selected' : '' ?>">
                        <input type="radio" name="report_mode" value="download" <?= $reportMode === 'download' ? 'checked' : '' ?>>
                        <span>
                            <strong>a) Download</strong>
                            <small>Direkter PDF-Download im Browser.</small>
                        </span>
                    </label>

                    <label class="mode-option <?= $reportMode === 'streamersite' ? 'selected' : '' ?>">
                        <input type="radio" name="report_mode" value="streamersite" <?= $reportMode === 'streamersite' ? 'checked' : '' ?>>
                        <span>
                            <strong>b) Per E-Mail</strong>
                            <small>Absender: <strong>notification@streamersite.de</strong></small>
                        </span>
                    </label>

                    <label class="mode-option <?= $reportMode === 'external' ? 'selected' : '' ?>">
                        <input type="radio" name="report_mode" value="external" <?= $reportMode === 'external' ? 'checked' : '' ?>>
                        <span>
                            <strong>c) Eigener Mailserver</strong>
                            <small>Versand über deinen eigenen SMTP-Server an <strong><?= e($user['email']) ?></strong>.</small>
                        </span>
                    </label>
                </div>

                <!-- Nur bei Option b) sichtbar -->
                <div id="streamersiteInfoWrap" class="info-box" <?= $reportMode === 'streamersite' ? '' : 'hidden' ?>>
                    <span>Der Streambericht wird an <strong><?= e($user['email']) ?></strong> gesendet. Absender ist <strong>notification@streamersite.de</strong>.</span>
                </div>

                <!-- Nur bei Option c) sichtbar -->
                <div id="externalSmtpWrap" class="collapsible-box" <?= $reportMode === 'external' ? '' : 'hidden' ?>>
                    <div class="form-grid-3">
                        <div class="form-group">
                            <label for="smtp_host">SMTP-Server (Host)</label>
                            <input type="text" id="smtp_host" name="smtp_host" value="<?= e($s['smtp_host'] ?? '') ?>" placeholder="z. B. smtp.gmail.com oder mail.gmx.net">
                        </div>
                        <div class="form-group">
                            <label for="smtp_port">Port</label>
                            <input type="number" id="smtp_port" name="smtp_port" value="<?= e($s['smtp_port'] ?? '587') ?>" placeholder="587">
                        </div>
                        <div class="form-group">
                            <label for="smtp_encryption">Verschlüsselung</label>
                            <?php $enc = $s['smtp_encryption'] ?? 'tls'; ?>
                            <select id="smtp_encryption" name="smtp_encryption">
                                <option value="tls" <?= $enc === 'tls' ? 'selected' : '' ?>>STARTTLS (Port 587)</option>
                                <option value="ssl" <?= $enc === 'ssl' ? 'selected' : '' ?>>SSL / TLS (Port 465)</option>
                                <option value="none" <?= $enc === 'none' ? 'selected' : '' ?>>Keine</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label for="smtp_user">SMTP-Benutzername / E-Mail</label>
                            <input type="text" id="smtp_user" name="smtp_user" value="<?= e($s['smtp_user'] ?? '') ?>" placeholder="dein.postfach@anbieter.de">
                        </div>
                        <div class="form-group">
                            <label for="smtp_pass">SMTP-Passwort / App-Passwort</label>
                            <input type="password" id="smtp_pass" name="smtp_pass"
                                   placeholder="<?= !empty($s['smtp_pass']) ? '•••••••••••• (verschlüsselt gespeichert)' : 'Passwort eingeben' ?>">
                        </div>
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label for="smtp_from_email">Absender-E-Mail (optional)</label>
                            <input type="email" id="smtp_from_email" name="smtp_from_email" value="<?= e($s['smtp_from_email'] ?? '') ?>" placeholder="Standard: SMTP-Benutzername">
                        </div>
                        <div class="form-group">
                            <label for="smtp_from_name">Absender-Name</label>
                            <input type="text" id="smtp_from_name" name="smtp_from_name" value="<?= e($s['smtp_from_name'] ?? 'Twitch Stream Dashboard') ?>">
                        </div>
                    </div>
                </div>

                <div class="form-actions form-actions-wrap">
                    <button type="submit" class="btn btn-primary">Versand-Einstellungen speichern</button>
                    <button type="button" id="sendTestEmailBtn" class="btn btn-secondary" <?= ($reportMode === 'streamersite' || $reportMode === 'external') ? '' : 'hidden' ?>>
                        Test-E-Mail an <?= e($user['email']) ?> senden
                    </button>
                </div>
            </form>
        </section>

        <!-- 4. Bisheriger Hype-Train-Rekord -->
        <section class="settings-card">
            <div class="settings-card-header">
                <h2>4. Bisheriger Hype-Train-Rekord</h2>
            </div>
            <form method="post" action="<?= e(app_url('/settings')) ?>" class="stack-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="section" value="hypetrain">

                <div class="form-group form-group-narrow">
                    <label for="hype_train_record">Höchste erreichte Stufe</label>
                    <input type="number" id="hype_train_record" name="hype_train_record" min="0" max="999" value="<?= (int) ($s['hype_train_record'] ?? 0) ?>" required>
                    <small class="form-hint">Nur die Stufe angeben. Sobald in einem Stream eine höhere Stufe erreicht wird, überschreibt das Dashboard diesen Wert automatisch.</small>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Rekord speichern</button>
                </div>
            </form>
        </section>

        <!-- 5. Logo-Verwaltung -->
        <section class="settings-card">
            <div class="settings-card-header">
                <h2>5. Eigenes Logo (Login, Navigationsleiste &amp; Favicon)</h2>
            </div>
            <div class="logo-manager">
                <div class="logo-preview-box">
                    <img src="<?= e(app_url('/logo') . '?v=' . rawurlencode($logoVer)) ?>" alt="Aktuelles Logo" class="logo-preview-img">
                    <span class="text-muted"><?= $hasCustomLogo ? 'Eigenes Logo aktiv' : 'Standard-Logo aktiv' ?></span>
                </div>

                <div class="logo-actions-col">
                    <form method="post" action="<?= e(app_url('/settings')) ?>" enctype="multipart/form-data" class="stack-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="section" value="logo_upload">
                        <div class="form-group">
                            <label for="logo_file"><?= $hasCustomLogo ? 'Logo ersetzen' : 'Logo hochladen' ?> (PNG, JPG, WebP, SVG · max. 2 MB)</label>
                            <input type="file" id="logo_file" name="logo_file" accept="image/png,image/jpeg,image/webp,image/svg+xml" required>
                        </div>
                        <button type="submit" class="btn btn-primary"><?= $hasCustomLogo ? 'Logo ersetzen' : 'Logo hochladen' ?></button>
                    </form>

                    <?php if ($hasCustomLogo): ?>
                        <form method="post" action="<?= e(app_url('/settings')) ?>" class="inline-form">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="section" value="logo_delete">
                            <button type="submit" class="btn btn-danger btn-sm">Eigenes Logo löschen</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </section>
    </div>
</main>

<!-- Hilfe-Modal für Twitch Developer Schlüssel -->
<div id="twitchHelpModal" class="modal-backdrop" hidden>
    <div class="modal-card modal-lg" role="dialog" aria-modal="true" aria-labelledby="twitchHelpTitle">
        <div class="modal-header">
            <h2 id="twitchHelpTitle">Anleitung: Twitch Client-ID &amp; Client-Secret erstellen</h2>
            <button type="button" class="modal-close" data-close-modal="twitchHelpModal" aria-label="Schließen">&times;</button>
        </div>
        <div class="modal-body help-steps">
            <ol>
                <li>
                    <strong>Twitch Developer Console öffnen:</strong><br>
                    Gehe auf <a href="https://dev.twitch.tv/console/apps" target="_blank" rel="noopener noreferrer">dev.twitch.tv/console/apps</a> und melde dich mit deinem Twitch-Account an (2-Faktor-Authentifizierung muss in deinem Twitch-Konto aktiv sein).
                </li>
                <li>
                    <strong>Neue Anwendung registrieren:</strong><br>
                    Klicke auf <em>„Anwendung registrieren“</em> und vergib einen weltweit eindeutigen Namen, z. B. <code>DeinKanalDashboard2026</code>.
                </li>
                <li>
                    <strong>OAuth-Weiterleitungs-URL eintragen:</strong><br>
                    Kopiere deine OAuth-URL von dieser Seite und füge sie bei <em>„OAuth-Weiterleitungs-URLs“</em> ein:<br>
                    <code><?= e($oauthRedirectUrl) ?></code>
                </li>
                <li>
                    <strong>Kategorie &amp; Client-Typ wählen:</strong><br>
                    Wähle als Kategorie <em>„Broadcaster Suite“</em> (oder <em>„Website Integration“</em>) und als Client-Typ <em>„Vertraulich“</em> (Confidential). Klicke auf <em>„Erstellen“</em>.
                </li>
                <li>
                    <strong>Client-ID &amp; Client-Secret kopieren:</strong><br>
                    Öffne die erstellte App über <em>„Verwalten“</em>. Kopiere die angezeigte <strong>Client-ID</strong> und klicke auf <em>„Neues Geheimnis“</em>, um dein <strong>Client-Secret</strong> zu erzeugen.
                </li>
                <li>
                    <strong>Hier eintragen &amp; autorisieren:</strong><br>
                    Trage Twitchname, Client-ID und Client-Secret ein, klicke auf <em>„Twitch-Daten speichern“</em> und danach einmalig auf <em>„Mit Twitch autorisieren &amp; EventSub aktivieren“</em>. Fertig!
                </li>
            </ol>
            <p class="text-muted"><strong>Wichtig:</strong> Für echte Twitch EventSub-Webhooks muss dein Dashboard über eine gültige <code>https://</code>-Domain erreichbar sein.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-primary" data-close-modal="twitchHelpModal">Verstanden</button>
        </div>
    </div>
</div>

<?php Layout::renderFooter(['/assets/js/settings.js']); ?>
