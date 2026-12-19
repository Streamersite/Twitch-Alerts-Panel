<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Bootstrap.php';

if (!is_app_installed()) {
    http_response_code(503);
    exit('Not installed');
}

$rawBody = file_get_contents('php://input') ?: '';

if (!TwitchApi::verifyWebhookSignature($rawBody)) {
    http_response_code(403);
    exit('Invalid signature');
}

$msgType = $_SERVER['HTTP_TWITCH_EVENTSUB_MESSAGE_TYPE'] ?? '';
$msgId   = $_SERVER['HTTP_TWITCH_EVENTSUB_MESSAGE_ID'] ?? '';
$payload = json_decode($rawBody, true);

if (!is_array($payload)) {
    http_response_code(400);
    exit('Invalid JSON');
}

if ($msgType === 'webhook_callback_verification') {
    header('Content-Type: text/plain; charset=utf-8');
    http_response_code(200);
    echo (string) ($payload['challenge'] ?? '');
    exit;
}

if ($msgType === 'revocation') {
    http_response_code(204);
    exit;
}

if ($msgType === 'notification') {
    $subType = (string) ($payload['subscription']['type'] ?? '');
    $ev = is_array($payload['event'] ?? null) ? $payload['event'] : [];

    switch ($subType) {
        case 'stream.online':
            Settings::setMany([
                'twitch_stream_state'      => 'online',
                'twitch_stream_checked_at' => (string) time(),
            ]);
            break;

        case 'stream.offline':
            Settings::setMany([
                'twitch_stream_state'      => 'offline',
                'twitch_stream_checked_at' => (string) time(),
            ]);
            break;

        case 'channel.raid':
            EventRepository::recordEvent(
                'raid',
                (string) ($ev['from_broadcaster_user_name'] ?? 'Unbekannt'),
                (int) ($ev['viewers'] ?? 0),
                'Raid',
                $msgId
            );
            break;

        case 'channel.cheer':
            $user = !empty($ev['is_anonymous']) ? 'Anonym' : (string) ($ev['user_name'] ?? 'Unbekannt');
            EventRepository::recordEvent(
                'bits',
                $user,
                (int) ($ev['bits'] ?? 0),
                (string) ($ev['message'] ?? ''),
                $msgId
            );
            break;

        case 'channel.follow':
            EventRepository::recordEvent(
                'follow',
                (string) ($ev['user_name'] ?? 'Unbekannt'),
                1,
                'Neuer Follower',
                $msgId
            );
            break;

        case 'channel.subscribe':
            $tier = self_format_tier((string) ($ev['tier'] ?? '1000'));
            $isGift = !empty($ev['is_gift']) ? ' (Geschenk)' : '';
            EventRepository::recordEvent(
                'sub',
                (string) ($ev['user_name'] ?? 'Unbekannt'),
                1,
                $tier . $isGift,
                $msgId
            );
            break;

        case 'channel.subscription.gift':
            $user = !empty($ev['is_anonymous']) ? 'Anonym' : (string) ($ev['user_name'] ?? 'Unbekannt');
            $total = max(1, (int) ($ev['total'] ?? 1));
            $tier = self_format_tier((string) ($ev['tier'] ?? '1000'));
            EventRepository::recordEvent(
                'sub',
                $user,
                $total,
                $total . 'x Gift-Sub (' . $tier . ')',
                $msgId
            );
            break;

        case 'channel.subscription.message':
            $months = (int) ($ev['cumulative_months'] ?? 1);
            $tier = self_format_tier((string) ($ev['tier'] ?? '1000'));
            EventRepository::recordEvent(
                'sub',
                (string) ($ev['user_name'] ?? 'Unbekannt'),
                1,
                'Resub ' . $months . ' Mon. (' . $tier . ')',
                $msgId
            );
            break;

        case 'channel.hype_train.begin':
        case 'channel.hype_train.progress':
        case 'channel.hype_train.end':
            $level = max(1, (int) ($ev['level'] ?? 1));
            $phase = match ($subType) {
                'channel.hype_train.begin'    => 'Gestartet',
                'channel.hype_train.progress' => 'Fortschritt',
                'channel.hype_train.end'      => 'Beendet',
                default                       => 'Hype Train',
            };
            $htType = (string) ($ev['type'] ?? '');
            if ($htType === 'golden_kappa') {
                $phase .= ' · Golden Kappa';
            } elseif ($htType === 'treasure') {
                $phase .= ' · Treasure';
            }
            EventRepository::recordEvent(
                'hypetrain',
                'Hype Train',
                $level,
                $phase,
                $msgId
            );
            break;

        case 'channel.shoutout.create':
            EventRepository::recordEvent(
                'shoutout',
                (string) ($ev['to_broadcaster_user_name'] ?? 'Kanal'),
                (int) ($ev['viewer_count'] ?? 0),
                'Shoutout gegeben',
                $msgId
            );
            break;

        case 'channel.shoutout.receive':
            EventRepository::recordEvent(
                'shoutout',
                (string) ($ev['from_broadcaster_user_name'] ?? 'Kanal'),
                (int) ($ev['viewer_count'] ?? 0),
                'Shoutout erhalten',
                $msgId
            );
            break;

        case 'channel.channel_points_custom_reward_redemption.add':
            $rewardTitle = (string) ($ev['reward']['title'] ?? 'Prämie');
            $cost = (int) ($ev['reward']['cost'] ?? 0);
            EventRepository::recordEvent(
                'channelpoints',
                (string) ($ev['user_name'] ?? 'Unbekannt'),
                $cost,
                $rewardTitle,
                $msgId
            );
            break;
    }
}

http_response_code(204);
exit;

function self_format_tier(string $tier): string
{
    return match ($tier) {
        '2000'  => 'Tier 2',
        '3000'  => 'Tier 3',
        default => 'Tier 1',
    };
}
