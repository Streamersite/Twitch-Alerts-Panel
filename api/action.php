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
        if (!Settings::isEmailReportReady()) {
            json_response([
                'ok'      => false,
                'message' => 'E-Mail-Versand ist nicht aktiv. Nutze den PDF-Download oder aktiviere SMTP im Benutzerkonto.',
            ], 400);
        }
        $channel = Settings::get('twitch_display_name') ?: Settings::get('twitch_username') ?: $user['username'];
        $snapshot = EventRepository::getDashboardSnapshot();
        $events = EventRepository::getReportEvents();
        $pdf = PdfReport::generate($channel, $snapshot, $events);
        $filename = 'stream-bericht-' . date('Y-m-d_Hi') . '.pdf';

        $subject = 'Stream-Bericht für ' . $channel . ' (' . date('d.m.Y H:i') . ')';
        $body = "Hallo {$user['username']},\n\n"
            . "im Anhang findest du deinen aktuellen PDF-Streambericht für den Kanal {$channel}.\n"
            . "Zeitraum seit: " . date('d.m.Y H:i', strtotime($snapshot['last_reset_at'])) . "\n"
            . "Hype-Train-Rekord: Stufe {$snapshot['hype_train_record']}\n\n"
            . "Viele Grüße\nDein Twitch Stream Dashboard";

        $mailRes = SmtpMailer::sendWithSettings($user['email'], $subject, $body, $pdf, $filename);
        json_response($mailRes, $mailRes['ok'] ? 200 : 500);

    case 'test_email':
        $subject = 'Test-E-Mail | Twitch Stream Dashboard';
        $body = "Hallo {$user['username']},\n\n"
            . "dein E-Mail-Versand für das Twitch Stream Dashboard funktioniert einwandfrei!\n"
            . "Gesendet am: " . date('d.m.Y H:i:s');
        $mailRes = SmtpMailer::sendWithSettings($user['email'], $subject, $body);
        json_response($mailRes, $mailRes['ok'] ? 200 : 500);

    case 'register_eventsub':
        $reg = TwitchApi::registerEventSubWebhooks();
        json_response($reg, $reg['ok'] ? 200 : 400);

    default:
        json_response(['ok' => false, 'message' => 'Unbekannte Aktion.'], 400);
}
