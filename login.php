<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Bootstrap.php';

require_installed();
start_app_session();

if (Auth::user() !== null) {
    redirect_to('/');
}

$error = '';
$info = $_SESSION['flash_login_info'] ?? '';
unset($_SESSION['flash_login_info']);
$identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Sicherheits-Token abgelaufen. Bitte erneut versuchen.';
    } else {
        $identifier = trim((string) ($_POST['identifier'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($identifier === '' || $password === '') {
            $error = 'Bitte gib Benutzername/E-Mail und Passwort (oder Einmal-Passwort) ein.';
        } else {
            $loginRes = Auth::attemptLogin($identifier, $password);
            if ($loginRes['ok']) {
                if ($loginRes['via_otp']) {
                    $_SESSION['flash_success'] = 'Du hast dich erfolgreich mit deinem Einmal-Passwort angemeldet. Bitte vergib jetzt direkt ein neues Passwort.';
                    redirect_to('/settings');
                }
                redirect_to('/');
            } else {
                $error = 'Zugangsdaten sind ungültig oder dein Einmal-Passwort ist abgelaufen.';
            }
        }
    }
}

$theme = Settings::get('theme_mode', 'dark');
$logoVer = Settings::logoVersion();
$twitchName = Settings::get('twitch_display_name') ?: Settings::get('twitch_username') ?: 'Stream Dashboard';

Layout::renderHead('Login | ' . $twitchName, $theme, $logoVer);
?>
<main class="auth-wrapper">
    <div class="auth-card">
        <div class="auth-header">
            <img src="<?= e(app_url('/logo') . '?v=' . rawurlencode($logoVer)) ?>" alt="Logo" class="auth-logo">
            <h1><?= e($twitchName) ?></h1>
            <p class="text-muted">Melde dich an, um dein Live-Dashboard zu öffnen.</p>
        </div>

        <?php if ($info !== ''): ?>
            <div class="alert alert-success"><?= e($info) ?></div>
        <?php endif; ?>
        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= e(app_url('/login')) ?>" class="stack-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <div class="form-group">
                <label for="identifier">Benutzername oder E-Mail</label>
                <input type="text" id="identifier" name="identifier" value="<?= e($identifier) ?>" autocomplete="username" required autofocus>
            </div>

            <div class="form-group">
                <div class="label-row">
                    <label for="password">Passwort oder Einmal-Passwort</label>
                    <a href="<?= e(app_url('/forgot-password')) ?>" class="forgot-link">Passwort vergessen?</a>
                </div>
                <input type="password" id="password" name="password" autocomplete="current-password" required>
            </div>

            <button type="submit" class="btn btn-primary btn-block">Anmelden</button>
        </form>
    </div>
</main>
<?php Layout::renderFooter(); ?>
