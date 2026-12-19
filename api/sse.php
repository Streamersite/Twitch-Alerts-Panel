<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Bootstrap.php';

if (!is_app_installed()) {
    http_response_code(503);
    exit;
}

$user = Auth::user();
if ($user === null) {
    http_response_code(401);
    exit;
}

session_write_close();

@ini_set('output_buffering', 'off');
@ini_set('zlib.output_compression', '0');
while (ob_get_level() > 0) {
    @ob_end_flush();
}

header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Connection: keep-alive');
header('X-Accel-Buffering: no');

// Immer die höchste ID aus Query-Parameter und Last-Event-ID Header nutzen (verhindert Endlos-Wiederholungen)
$getLastId    = isset($_GET['last_id']) ? (int) $_GET['last_id'] : 0;
$headerLastId = !empty($_SERVER['HTTP_LAST_EVENT_ID']) ? (int) $_SERVER['HTTP_LAST_EVENT_ID'] : 0;
$lastId       = max($getLastId, $headerLastId);

$knownResetCounter = (int) Settings::get('reset_counter', '0');

$currentStatus = TwitchApi::getStreamStatus();
$lastSentMode = $currentStatus['mode'];

echo "retry: 3000\n";
echo "event: status\n";
echo 'data: ' . json_encode($currentStatus, JSON_UNESCAPED_UNICODE) . "\n\n";
flush();

$startedAt = time();
$maxRuntime = 25;
$tick = 0;

while (!connection_aborted() && (time() - $startedAt) < $maxRuntime) {
    $tick++;
    try {
        $freshSettings = Settings::all(true);
        $currentReset = (int) ($freshSettings['reset_counter'] ?? 0);

        if ($tick % 5 === 0) {
            $st = TwitchApi::getStreamStatus();
            if ($st['mode'] !== $lastSentMode) {
                $lastSentMode = $st['mode'];
                echo "event: status\n";
                echo 'data: ' . json_encode($st, JSON_UNESCAPED_UNICODE) . "\n\n";
                flush();
            }
        }

        if ($currentReset !== $knownResetCounter) {
            $knownResetCounter = $currentReset;
            $snap = EventRepository::getDashboardSnapshot();
            $lastId = (int) $snap['last_id'];
            echo "event: reset\n";
            echo 'data: ' . json_encode($snap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
            flush();
        } else {
            $newEvents = EventRepository::getEventsAfterId($lastId);
            if (!empty($newEvents)) {
                $record = (int) ($freshSettings['hype_train_record'] ?? 0);
                foreach ($newEvents as $ev) {
                    $lastId = (int) $ev['id'];
                    $ev['hype_train_record'] = $record;
                    echo "id: {$lastId}\n";
                    echo "event: stream_event\n";
                    echo 'data: ' . json_encode($ev, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
                }
                flush();
            } else {
                echo ": heartbeat\n\n";
                flush();
            }
        }
    } catch (Throwable $e) {
        echo "event: error\n";
        echo 'data: ' . json_encode(['message' => 'Verbindungsfehler']) . "\n\n";
        flush();
        break;
    }

    sleep(1);
}

// Sauberes Reconnect-Signal mit aktueller last_id (funktioniert auch hinter Proxys wie Cloudflare/Nginx)
if (!connection_aborted()) {
    echo "event: reconnect\n";
    echo 'data: ' . json_encode(['last_id' => $lastId]) . "\n\n";
    flush();
}
