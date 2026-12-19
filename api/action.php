<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Bootstrap.php';

if (!is_app_installed()) {
    json_response(['ok' => false, 'message' => 'Nicht eingerichtet.'], 503);
}

$user = Auth::user();
if ($user === null) {
    json_response(['ok' => false, 'message' => 'Nicht angemeldet.'], 401);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'message' => 'Methode nicht erlaubt.'], 405);
}

$input = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($input)) {
    $input = $_POST;
}

$csrf = (string) ($input['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
if (!verify_csrf($csrf)) {
    json_response(['ok' => false, 'message' => 'Ungültiges Sicherheits-Token.'], 403);
}

$action = (string) ($input['action'] ?? '');

switch ($action) {
    case 'toggle_theme':
        $theme = (($input['theme'] ?? 'dark') === 'light') ? 'light' : 'dark';
        Settings::set('theme_mode', $theme);
        json_response(['ok' => true, 'theme' => $theme]);

    case 'toggle_sound':
        $enabled = !empty($input['enabled']) ? '1' : '0';
        Settings::set('sound_enabled', $enabled);
        json_response(['ok' => true, 'enabled' => $enabled === '1']);

    case 'set_volume':
        $vol = max(0, min(100, (int) ($input['volume'] ?? 70)));
        Settings::set('sound_volume', (string) $vol);
        json_response(['ok' => true, 'volume' => $vol]);

    case 'test_alarm':
        $ev = EventRepository::createRandomTestAlarm();
        json_response([
            'ok'      => true,
            'message' => 'Testalarm ausgelöst (' . ($ev['event_type'] ?? 'panel') . ').',
            'event'   => $ev,
        ]);

    case 'reset_stream':
        $ts = EventRepository::resetStream();
        json_response([
            'ok'            => true,
            'message'       => 'Neuer Stream gestartet – alle 7 Panels wurden zurückgesetzt.',
            'last_reset_at' => $ts,
            'snapshot'      => EventRepository::getDashboardSnapshot(),
        ]);

    case 'send_report':
        $channel = Settings::get('twitch_display_name') ?: Settings::get('twitch_username') ?: $user['username'];
        $snapshot = EventRepository::getDashboardSnapshot();
        $events = EventRepository::getReportEvents();
        $pdf = PdfReport::generate($channel, $snapshot, $events);
        $filename = 'stream-bericht-' . date('Y-m-d_Hi') . '.pdf';

        $mailRes = SmtpMailer::sendStreamReport(
            (string) $user['email'],
            (string) $user['username'],
            (string) $channel,
            $snapshot,
            $pdf,
            $filename
        );
        json_response($mailRes, $mailRes['ok'] ? 200 : 500);

    case 'test_email':
        $mailRes = SmtpMailer::sendTestMail((string) $user['email'], (string) $user['username']);
        json_response($mailRes, $mailRes['ok'] ? 200 : 500);

    case 'send_feedback':
        $message = trim((string) ($input['message'] ?? ''));
        if (mb_strlen($message) < 3) {
            json_response(['ok' => false, 'message' => 'Bitte gib mindestens 3 Zeichen als Feedback ein.'], 400);
        }
        if (mb_strlen($message) > 4000) {
            json_response(['ok' => false, 'message' => 'Dein Feedback darf maximal 4000 Zeichen lang sein.'], 400);
        }

        $senderName = Settings::get('twitch_display_name')
            ?: Settings::get('twitch_username')
            ?: (string) $user['username'];
        $senderEmail = (string) $user['email'];

        $fbRes = SmtpMailer::sendFeedback($senderName, $senderEmail, $message);
        json_response($fbRes, $fbRes['ok'] ? 200 : 500);

    case 'register_eventsub':
        $reg = TwitchApi::registerEventSubWebhooks();
        json_response($reg, $reg['ok'] ? 200 : 400);

    default:
        json_response(['ok' => false, 'message' => 'Unbekannte Aktion.'], 400);
}
