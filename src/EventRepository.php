<?php
declare(strict_types=1);

final class EventRepository
{
    // Exakte Reihenfolge:
    // Reihe 1: Kanalpunkte, Follows, Subs, Bits
    // Reihe 2: Hypetrain, Raids, Shoutouts
    public const PANEL_TYPES = [
        'channelpoints',
        'follow',
        'sub',
        'bits',
        'hypetrain',
        'raid',
        'shoutout',
    ];

    // Scrollbare Panels (zeigen mehr Einträge per Scrollleiste)
    public const SCROLLABLE_PANELS = [
        'channelpoints',
        'follow',
        'sub',
        'bits',
    ];

    public static function recordEvent(
        string $type,
        string $username,
        int $amount = 1,
        ?string $detail = null,
        ?string $twitchMessageId = null,
        bool $isTest = false
    ): ?array {
        if (!in_array($type, self::PANEL_TYPES, true)) {
            return null;
        }

        $pdo = Database::getConnection();

        if ($twitchMessageId !== null && $twitchMessageId !== '') {
            $dup = $pdo->prepare('SELECT id FROM events WHERE twitch_message_id = :mid LIMIT 1');
            $dup->execute([':mid' => $twitchMessageId]);
            if ($dup->fetchColumn()) {
                return null;
            }
        }

        $stmt = $pdo->prepare(
            'INSERT INTO events (event_type, username, amount, detail, twitch_message_id, is_test)
             VALUES (:t, :u, :a, :d, :m, :test)'
        );
        $stmt->execute([
            ':t'    => $type,
            ':u'    => mb_substr(trim($username), 0, 120),
            ':a'    => max(0, $amount),
            ':d'    => $detail !== null ? mb_substr(trim($detail), 0, 255) : null,
            ':m'    => $twitchMessageId ?: null,
            ':test' => $isTest ? 1 : 0,
        ]);

        $id = (int) $pdo->lastInsertId();

        if ($type === 'hypetrain' && !$isTest) {
            $currentRecord = (int) Settings::get('hype_train_record', '0');
            if ($amount > $currentRecord) {
                Settings::set('hype_train_record', (string) $amount);
            }
        }

        $row = $pdo->prepare('SELECT * FROM events WHERE id = :id');
        $row->execute([':id' => $id]);
        return $row->fetch() ?: null;
    }

    public static function getLastResetAt(): string
    {
        return Settings::get('last_reset_at', '1970-01-01 00:00:00');
    }

    public static function resetStream(): string
    {
        $now = date('Y-m-d H:i:s');
        Settings::set('last_reset_at', $now);
        Settings::set('reset_counter', (string) (((int) Settings::get('reset_counter', '0')) + 1));
        return $now;
    }

    public static function getDashboardSnapshot(): array
    {
        $pdo = Database::getConnection();
        $since = self::getLastResetAt();

        $panels = [];
        foreach (self::PANEL_TYPES as $type) {
            $panels[$type] = [
                'count'     => 0,
                'total'     => 0,
                'max_level' => 0,
                'items'     => [],
            ];
        }

        $stmt = $pdo->prepare(
            'SELECT id, event_type, username, amount, detail, is_test, created_at
             FROM events
             WHERE created_at >= :since AND is_test = 0
             ORDER BY id DESC
             LIMIT 500'
        );
        $stmt->execute([':since' => $since]);
        $rows = $stmt->fetchAll();

        foreach ($rows as $row) {
            $t = $row['event_type'];
            if (!isset($panels[$t])) {
                continue;
            }
            $amt = (int) $row['amount'];
            $panels[$t]['count']++;
            $panels[$t]['total'] += $amt;
            if ($t === 'hypetrain' && $amt > $panels[$t]['max_level']) {
                $panels[$t]['max_level'] = $amt;
            }

            // Max. 5 Einträge für Hypetrain, Raids & Shoutouts; bis zu 50 scrollbare für Bits, Follows, Subs, Kanalpunkte
            $maxVisible = in_array($t, self::SCROLLABLE_PANELS, true) ? 50 : 5;
            if (count($panels[$t]['items']) < $maxVisible) {
                $panels[$t]['items'][] = [
                    'id'         => (int) $row['id'],
                    'event_type' => $t,
                    'username'   => $row['username'],
                    'amount'     => $amt,
                    'detail'     => $row['detail'],
                    'is_test'    => false,
                    'time'       => date('H:i', strtotime((string) $row['created_at'])),
                    'created_at' => $row['created_at'],
                ];
            }
        }

        $lastId = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM events')->fetchColumn();

        return [
            'last_id'           => $lastId,
            'last_reset_at'     => $since,
            'reset_counter'     => (int) Settings::get('reset_counter', '0'),
            'hype_train_record' => (int) Settings::get('hype_train_record', '0'),
            'panels'            => $panels,
        ];
    }

    public static function getEventsAfterId(int $lastId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT id, event_type, username, amount, detail, is_test, created_at
             FROM events
             WHERE id > :last_id
             ORDER BY id ASC
             LIMIT 50'
        );
        $stmt->execute([':last_id' => $lastId]);
        $rows = $stmt->fetchAll();

        return array_map(static function (array $row): array {
            return [
                'id'         => (int) $row['id'],
                'event_type' => $row['event_type'],
                'username'   => $row['username'],
                'amount'     => (int) $row['amount'],
                'detail'     => $row['detail'],
                'is_test'    => (int) $row['is_test'] === 1,
                'time'       => date('H:i', strtotime((string) $row['created_at'])),
                'created_at' => $row['created_at'],
            ];
        }, $rows);
    }

    public static function getReportEvents(): array
    {
        $pdo = Database::getConnection();
        $since = self::getLastResetAt();
        $stmt = $pdo->prepare(
            'SELECT id, event_type, username, amount, detail, created_at
             FROM events
             WHERE created_at >= :since AND is_test = 0
             ORDER BY created_at ASC'
        );
        $stmt->execute([':since' => $since]);
        return $stmt->fetchAll();
    }

    public static function createRandomTestAlarm(): array
    {
        $samples = [
            ['type' => 'channelpoints', 'user' => 'KaffeeTrinker',   'amount' => 500, 'detail' => 'Trinkpause! (Test)'],
            ['type' => 'follow',        'user' => 'NeuerFollower99', 'amount' => 1, 'detail' => 'Test-Follow'],
            ['type' => 'sub',           'user' => 'TreuerViewer',    'amount' => 1, 'detail' => 'Tier 1 Abo (Test)'],
            ['type' => 'bits',          'user' => 'PixelCheerer',    'amount' => [100, 250, 500, 1000][random_int(0, 3)], 'detail' => 'Test-Cheers'],
            ['type' => 'hypetrain',     'user' => 'Community',       'amount' => random_int(2, 6), 'detail' => 'Test Hype Train'],
            ['type' => 'raid',          'user' => 'TestRaiderTV',    'amount' => random_int(12, 180), 'detail' => 'Test-Raid'],
            ['type' => 'shoutout',      'user' => 'StreamerFreund',  'amount' => random_int(15, 95), 'detail' => 'Test-Shoutout'],
        ];
        $pick = $samples[random_int(0, count($samples) - 1)];
        $row = self::recordEvent($pick['type'], $pick['user'], $pick['amount'], $pick['detail'], null, true);
        return $row ?? [];
    }
}
