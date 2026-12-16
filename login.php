<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Bootstrap.php';

require_installed();
start_app_session();

if (Auth::user() !== null) {
    redirect_to('/');
}

$error = '';
$identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Sicherheits-Token abgelaufen. Bitte erneut versuchen.';
    } else {
        $identifier = trim((string) ($_POST['identifier'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($identifier === '' || $password === '') {
            $error = 'Bitte gib Benutzername/E-Mail und Passwort ein.';
        } elseif (Auth::attemptLogin($identifier, $password)) {
            redirect_to('/');
        } else {
            $error = 'Zugangsdaten sind ungültig.';
        }
    }
}

$theme = Settings::get('theme_mode', 'dark');
$logoVer = Settings::logoVersion();
$twitchName = Settings::get('twitch_display_name') ?: Settings::get('twitch_username') ?: 'Twitch Stream Dashboard';

Layout::renderHead('Login | ' . $twitchName, $theme, $logoVer);
?>
<main class="auth-wrapper">
    <div class="auth-card">
        <div class="auth-header">
            <img src="<?= e(app_url('/logo') . '?v=' . rawurlencode($logoVer)) ?>" alt="Logo" class="auth-logo">
            <h1><?= e($twitchName) ?></h1>
            <p class="text-muted">Melde dich an, um dein Live-Dashboard zu öffnen.</p>
        </div>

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
                <label for="password">Passwort</label>
                <input type="password" id="password" name="password" autocomplete="current-password" required>
            </div>

            <button type="submit" class="btn btn-primary btn-block">Anmelden</button>
        </form>
    </div>
</main>
<?php Layout::renderFooter(); ?>
