<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Bootstrap.php';

Auth::requireLogin();
start_app_session();

$state = (string) ($_GET['state'] ?? '');
$code  = (string) ($_GET['code'] ?? '');
$error = (string) ($_GET['error_description'] ?? $_GET['error'] ?? '');

if ($error !== '') {
    $_SESSION['flash_error'] = 'Twitch-Autorisierung abgebrochen: ' . $error;
    redirect_to('/settings');
}

$expectedState = (string) ($_SESSION['twitch_oauth_state'] ?? '');
unset($_SESSION['twitch_oauth_state']);

if ($code === '' || $expectedState === '' || !hash_equals($expectedState, $state)) {
    $_SESSION['flash_error'] = 'Ungültiger OAuth-Status. Bitte starte die Twitch-Autorisierung erneut.';
    redirect_to('/settings');
}

$exchange = TwitchApi::exchangeAuthorizationCode($code);
if (!$exchange['ok']) {
    $_SESSION['flash_error'] = $exchange['message'];
    redirect_to('/settings');
}

$reg = TwitchApi::registerEventSubWebhooks();
if ($reg['ok']) {
    $_SESSION['flash_success'] = 'Autorisierung erfolgreich! ' . $reg['message'];
} else {
    $_SESSION['flash_error'] = 'Autorisierung erfolgreich, aber EventSub-Hinweis: ' . $reg['message'];
}

redirect_to('/settings');
