<?php
declare(strict_types=1);

final class TwitchApi
{
    public const REQUIRED_SCOPES = [
        'moderator:read:followers',
        'bits:read',
        'channel:read:subscriptions',
        'channel:read:hype_train',
        'channel:read:redemptions',
        'moderator:read:shoutouts',
    ];

    public static function isConfigured(): bool
    {
        return Settings::get('twitch_client_id') !== ''
            && Settings::get('twitch_client_secret') !== ''
            && Settings::get('twitch_username') !== '';
    }

    public static function isConnected(): bool
    {
        return self::isConfigured()
            && Settings::get('twitch_broadcaster_id') !== ''
            && (Settings::get('twitch_user_token') !== '' || Settings::get('twitch_eventsub_status') === 'active');
    }

    public static function getWebhookSecret(): string
    {
        $secret = Settings::get('twitch_webhook_secret');
        if ($secret === '') {
            $secret = bin2hex(random_bytes(24));
            Settings::set('twitch_webhook_secret', $secret);
        }
        return $secret;
    }

    public static function buildAuthorizeUrl(string $state): string
    {
        $clientId = Settings::get('twitch_client_id');
        $redirectUri = app_full_url('/twitch-auth');
        return 'https://id.twitch.tv/oauth2/authorize?' . http_build_query([
            'response_type' => 'code',
            'client_id'     => $clientId,
            'redirect_uri'  => $redirectUri,
            'scope'         => implode(' ', self::REQUIRED_SCOPES),
            'state'         => $state,
            'force_verify'  => 'true',
        ]);
    }

    public static function exchangeAuthorizationCode(string $code): array
    {
        $res = self::httpRequest('POST', 'https://id.twitch.tv/oauth2/token', [
            'client_id'     => Settings::get('twitch_client_id'),
            'client_secret' => Settings::get('twitch_client_secret'),
            'code'          => $code,
            'grant_type'    => 'authorization_code',
            'redirect_uri'  => app_full_url('/twitch-auth'),
        ], [], true);

        if (!$res['ok'] || empty($res['json']['access_token'])) {
            return ['ok' => false, 'message' => 'OAuth-Token konnte nicht abgerufen werden: ' . ($res['error'] ?: ($res['json']['message'] ?? 'Unbekannter Fehler'))];
        }

        Settings::set('twitch_user_token', (string) $res['json']['access_token']);
        if (!empty($res['json']['refresh_token'])) {
            Settings::set('twitch_refresh_token', (string) $res['json']['refresh_token']);
        }
        return ['ok' => true, 'access_token' => (string) $res['json']['access_token']];
    }

    public static function getAppAccessToken(bool $forceRefresh = false): array
    {
        $clientId = Settings::get('twitch_client_id');
        $clientSecret = Settings::get('twitch_client_secret');
        if ($clientId === '' || $clientSecret === '') {
            return ['ok' => false, 'message' => 'Twitch Client-ID oder Client-Secret fehlt.'];
        }

        if (!$forceRefresh) {
            $cachedToken = Settings::get('twitch_app_token');
            $expiresAt = (int) Settings::get('twitch_app_token_expires', '0');
            if ($cachedToken !== '' && $expiresAt > (time() + 120)) {
                return ['ok' => true, 'access_token' => $cachedToken];
            }
        }

        $res = self::httpRequest('POST', 'https://id.twitch.tv/oauth2/token', [
            'client_id'     => $clientId,
            'client_secret' => $clientSecret,
            'grant_type'    => 'client_credentials',
        ], [], true);

        if (!$res['ok'] || empty($res['json']['access_token'])) {
            $msg = $res['json']['message'] ?? $res['error'] ?? 'HTTP ' . $res['status'];
            return ['ok' => false, 'message' => 'Twitch-Authentifizierung fehlgeschlagen: ' . $msg];
        }

        $token = (string) $res['json']['access_token'];
        $ttl = max(300, (int) ($res['json']['expires_in'] ?? 3600));
        Settings::setMany([
            'twitch_app_token'         => $token,
            'twitch_app_token_expires' => (string) (time() + $ttl),
        ]);

        return ['ok' => true, 'access_token' => $token];
    }

    public static function lookupBroadcaster(string $username, string $appToken): array
    {
        $clientId = Settings::get('twitch_client_id');
        $login = strtolower(trim($username));
        $url = 'https://api.twitch.tv/helix/users?login=' . rawurlencode($login);

        $res = self::httpRequest('GET', $url, null, [
            'Client-Id: ' . $clientId,
            'Authorization: Bearer ' . $appToken,
        ]);

        if (!$res['ok'] || empty($res['json']['data'][0]['id'])) {
            return ['ok' => false, 'message' => 'Twitch-Benutzername "' . $username . '" wurde nicht gefunden.'];
        }

        $u = $res['json']['data'][0];
        Settings::setMany([
            'twitch_broadcaster_id' => (string) $u['id'],
            'twitch_display_name'   => (string) ($u['display_name'] ?? $username),
        ]);

        return [
            'ok'           => true,
            'id'           => (string) $u['id'],
            'display_name' => (string) ($u['display_name'] ?? $username),
        ];
    }

    /**
     * Ermittelt den exakten Verbindungs- & Live-Status für die Navigationsleiste:
     *  - 'connecting' ("Verbindet"): Keine Twitch-Daten hinterlegt oder noch nicht verbunden
     *  - 'online'     ("Online"):    Mit Twitch verbunden UND Stream ist gerade live
     *  - 'offline'    ("Offline"):   Mit Twitch verbunden UND Stream ist offline
     */
    public static function getStreamStatus(bool $forceRefresh = false): array
    {
        if (!self::isConnected()) {
            return ['mode' => 'connecting', 'label' => 'Verbindet'];
        }

        $cachedState = Settings::get('twitch_stream_state');
        $checkedAt   = (int) Settings::get('twitch_stream_checked_at', '0');

        if (!$forceRefresh && in_array($cachedState, ['online', 'offline'], true) && (time() - $checkedAt) < 45) {
            return [
                'mode'  => $cachedState,
                'label' => $cachedState === 'online' ? 'Online' : 'Offline',
            ];
        }

        $tokenRes = self::getAppAccessToken();
        if (!$tokenRes['ok']) {
            return ['mode' => 'connecting', 'label' => 'Verbindet'];
        }

        $broadcasterId = Settings::get('twitch_broadcaster_id');
        $clientId = Settings::get('twitch_client_id');
        $url = 'https://api.twitch.tv/helix/streams?user_id=' . rawurlencode($broadcasterId);

        $res = self::httpRequest('GET', $url, null, [
            'Client-Id: ' . $clientId,
            'Authorization: Bearer ' . $tokenRes['access_token'],
        ]);

        // Bei abgelaufenem Token einmalig frisch holen
        if ($res['status'] === 401) {
            $tokenRes = self::getAppAccessToken(true);
            if ($tokenRes['ok']) {
                $res = self::httpRequest('GET', $url, null, [
                    'Client-Id: ' . $clientId,
                    'Authorization: Bearer ' . $tokenRes['access_token'],
                ]);
            }
        }

        if (!$res['ok']) {
            if (in_array($cachedState, ['online', 'offline'], true)) {
                return [
                    'mode'  => $cachedState,
                    'label' => $cachedState === 'online' ? 'Online' : 'Offline',
                ];
            }
            return ['mode' => 'connecting', 'label' => 'Verbindet'];
        }

        $isLive = !empty($res['json']['data']);
        $state = $isLive ? 'online' : 'offline';
        Settings::setMany([
            'twitch_stream_state'      => $state,
            'twitch_stream_checked_at' => (string) time(),
        ]);

        return [
            'mode'  => $state,
            'label' => $isLive ? 'Online' : 'Offline',
        ];
    }

    /**
     * Registriert alle EventSub-Webhooks für die 7 Panels + Stream Online/Offline.
     * Hype Train nutzt Version 2 (Twitch hat Version 1 abgeschaltet).
     */
    public static function registerEventSubWebhooks(): array
    {
        $tokenRes = self::getAppAccessToken(true);
        if (!$tokenRes['ok']) {
            return $tokenRes;
        }
        $appToken = $tokenRes['access_token'];

        $username = Settings::get('twitch_username');
        $userRes = self::lookupBroadcaster($username, $appToken);
        if (!$userRes['ok']) {
            return $userRes;
        }
        $broadcasterId = $userRes['id'];
        $callbackUrl = app_full_url('/webhook');

        if (!str_starts_with($callbackUrl, 'https://')) {
            return [
                'ok'      => false,
                'message' => 'Twitch EventSub erfordert zwingend HTTPS. Aktuelle Callback-URL: ' . $callbackUrl,
            ];
        }

        $clientId = Settings::get('twitch_client_id');
        $secret = self::getWebhookSecret();

        $subscriptions = [
            ['type' => 'stream.online',                                       'version' => '1', 'condition' => ['broadcaster_user_id' => $broadcasterId]],
            ['type' => 'stream.offline',                                      'version' => '1', 'condition' => ['broadcaster_user_id' => $broadcasterId]],
            ['type' => 'channel.raid',                                        'version' => '1', 'condition' => ['to_broadcaster_user_id' => $broadcasterId]],
            ['type' => 'channel.cheer',                                       'version' => '1', 'condition' => ['broadcaster_user_id' => $broadcasterId]],
            ['type' => 'channel.follow',                                      'version' => '2', 'condition' => ['broadcaster_user_id' => $broadcasterId, 'moderator_user_id' => $broadcasterId]],
            ['type' => 'channel.subscribe',                                   'version' => '1', 'condition' => ['broadcaster_user_id' => $broadcasterId]],
            ['type' => 'channel.subscription.gift',                           'version' => '1', 'condition' => ['broadcaster_user_id' => $broadcasterId]],
            ['type' => 'channel.subscription.message',                        'version' => '1', 'condition' => ['broadcaster_user_id' => $broadcasterId]],
            ['type' => 'channel.hype_train.begin',                            'version' => '2', 'condition' => ['broadcaster_user_id' => $broadcasterId]],
            ['type' => 'channel.hype_train.progress',                         'version' => '2', 'condition' => ['broadcaster_user_id' => $broadcasterId]],
            ['type' => 'channel.hype_train.end',                              'version' => '2', 'condition' => ['broadcaster_user_id' => $broadcasterId]],
            ['type' => 'channel.shoutout.create',                             'version' => '1', 'condition' => ['broadcaster_user_id' => $broadcasterId, 'moderator_user_id' => $broadcasterId]],
            ['type' => 'channel.shoutout.receive',                            'version' => '1', 'condition' => ['broadcaster_user_id' => $broadcasterId, 'moderator_user_id' => $broadcasterId]],
            ['type' => 'channel.channel_points_custom_reward_redemption.add', 'version' => '1', 'condition' => ['broadcaster_user_id' => $broadcasterId]],
        ];

        $created = 0;
        $existing = 0;
        $errors = [];

        foreach ($subscriptions as $sub) {
            $payload = [
                'type'      => $sub['type'],
                'version'   => $sub['version'],
                'condition' => $sub['condition'],
                'transport' => [
                    'method'   => 'webhook',
                    'callback' => $callbackUrl,
                    'secret'   => $secret,
                ],
            ];

            $res = self::httpRequest(
                'POST',
                'https://api.twitch.tv/helix/eventsub/subscriptions',
                $payload,
                [
                    'Client-Id: ' . $clientId,
                    'Authorization: Bearer ' . $appToken,
                    'Content-Type: application/json',
                ],
                false
            );

            if ($res['status'] === 202 || $res['status'] === 200) {
                $created++;
            } elseif ($res['status'] === 409) {
                $existing++;
            } else {
                $errors[] = $sub['type'] . ' (' . ($res['json']['message'] ?? ('HTTP ' . $res['status'])) . ')';
            }
        }

        if (empty($errors)) {
            Settings::set('twitch_eventsub_status', 'active');
            self::getStreamStatus(true);
            return [
                'ok'      => true,
                'message' => sprintf(
                    'Twitch EventSub bereit für %s: %d neu registriert, %d bereits aktiv.',
                    $userRes['display_name'],
                    $created,
                    $existing
                ),
            ];
        }

        return [
            'ok'      => false,
            'message' => sprintf(
                '%d neu, %d aktiv. Fehler bei: %s (Tipp: Zuerst einmal auf "Mit Twitch autorisieren" klicken.)',
                $created,
                $existing,
                implode('; ', array_slice($errors, 0, 3))
            ),
        ];
    }

    public static function verifyWebhookSignature(string $rawBody): bool
    {
        $msgId = $_SERVER['HTTP_TWITCH_EVENTSUB_MESSAGE_ID'] ?? '';
        $timestamp = $_SERVER['HTTP_TWITCH_EVENTSUB_MESSAGE_TIMESTAMP'] ?? '';
        $signature = $_SERVER['HTTP_TWITCH_EVENTSUB_MESSAGE_SIGNATURE'] ?? '';

        if ($msgId === '' || $timestamp === '' || $signature === '') {
            return false;
        }

        $ts = strtotime($timestamp);
        if ($ts === false || abs(time() - $ts) > 600) {
            return false;
        }

        $secret = self::getWebhookSecret();
        $expected = 'sha256=' . hash_hmac('sha256', $msgId . $timestamp . $rawBody, $secret);
        return hash_equals($expected, strtolower($signature));
    }

    private static function httpRequest(
        string $method,
        string $url,
        ?array $body = null,
        array $headers = [],
        bool $asForm = false
    ): array {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'status' => 0, 'json' => [], 'error' => 'PHP cURL-Erweiterung ist nicht aktiviert.'];
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER     => $headers,
        ]);

        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $asForm ? http_build_query($body) : json_encode($body));
        }

        $response = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $json = is_string($response) ? (json_decode($response, true) ?? []) : [];
        return [
            'ok'     => $error === '' && $status >= 200 && $status < 300,
            'status' => $status,
            'json'   => is_array($json) ? $json : [],
            'error'  => $error,
        ];
    }
}
