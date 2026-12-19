<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Bootstrap.php';

require_installed();
start_app_session();

if (Auth::user() !== null) {
    redirect_to('/');
}

$error = '';
$success = '';
$identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Sicherheits-Token abgelaufen. Bitte erneut versuchen.';
    } else {
        $identifier = trim((string) ($_POST['identifier'] ?? ''));
        $res = Auth::requestOneTimePassword($identifier);
        if ($res['ok']) {
            $_SESSION['flash_login_info'] = $res['message'] . ' Gib es einfach unten im Passwort-Feld ein.';
            redirect_to('/login');
        } else {
            $error = $res['message'];
        }
    }
}

$theme = Settings::get('theme_mode', 'dark');
$logoVer = Settings::logoVersion();
$twitchName = Settings::get('twitch_display_name') ?: Settings::get('twitch_username') ?: 'Stream Dashboard';

Layout::renderHead('Passwort vergessen | ' . $twitchName, $theme, $logoVer);
?>
<main class="auth-wrapper">
    <div class="auth-card">
        <div class="auth-header">
            <img src="<?= e(app_url('/logo') . '?v=' . rawurlencode($logoVer)) ?>" alt="Logo" class="auth-logo">
            <h1>Passwort vergessen?</h1>
            <p class="text-muted">Wir senden dir ein einmaliges Passwort (10 Minuten gültig) an deine hinterlegte E-Mail-Adresse.</p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= e(app_url('/forgot-password')) ?>" class="stack-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div class="form-group">
                <label for="identifier">Benutzername oder E-Mail-Adresse</label>
                <input type="text" id="identifier" name="identifier" value="<?= e($identifier) ?>" placeholder="Dein Benutzername oder deine E-Mail" required autofocus>
            </div>

            <button type="submit" class="btn btn-primary btn-block">Einmal-Passwort anfordern</button>
        </form>

        <div class="auth-footer-link">
            <a href="<?= e(app_url('/login')) ?>">&larr; Zurück zum Login</a>
        </div>
    </div>
</main>
<?php Layout::renderFooter(); ?>
