<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Bootstrap.php';

$user = Auth::requireLogin();
$snapshot = EventRepository::getDashboardSnapshot();
$theme = Settings::get('theme_mode', 'dark');
$logoVer = Settings::logoVersion();
$twitchName = Settings::get('twitch_display_name') ?: Settings::get('twitch_username') ?: 'Twitch Dashboard';

$panelDefs = [
    'raid'          => ['title' => 'Raids',       'metricLabel' => 'Viewer',   'icon' => '&#9876;'],
    'bits'          => ['title' => 'Bits',        'metricLabel' => 'Bits',     'icon' => '&#128142;'],
    'follow'        => ['title' => 'Follows',     'metricLabel' => 'Follows',  'icon' => '&#10084;'],
    'sub'           => ['title' => 'Subs',        'metricLabel' => 'Subs',     'icon' => '&#11088;'],
    'hypetrain'     => ['title' => 'Hype Train',  'metricLabel' => 'Stufe',    'icon' => '&#128642;'],
    'shoutout'      => ['title' => 'Shoutouts',   'metricLabel' => 'Shoutouts','icon' => '&#128227;'],
    'channelpoints' => ['title' => 'Kanalpunkte', 'metricLabel' => 'Einlösungen','icon' => '&#127919;'],
];

Layout::renderHead('Panels | ' . $twitchName, $theme, $logoVer);
Layout::renderNavbar('panels', $user);
?>

<main class="dashboard-main">
    <?php if (!TwitchApi::isConfigured()): ?>
        <div class="setup-banner">
            <div>
                <strong>Twitch ist noch nicht verbunden.</strong>
                Trage deine Twitch-Client-ID, Client-Secret und deinen Twitchnamen im Benutzerkonto ein, um Live-Events zu empfangen.
            </div>
            <a href="<?= e(app_url('/settings')) ?>" class="btn btn-primary btn-sm">Jetzt verbinden</a>
        </div>
    <?php endif; ?>

    <section class="panels-grid" id="panelsGrid" aria-label="Live Stream Panels">
        <?php foreach ($panelDefs as $key => $def): ?>
            <?php
            $pData = $snapshot['panels'][$key] ?? ['count' => 0, 'total' => 0, 'max_level' => 0, 'items' => []];
            $headlineValue = match ($key) {
                'raid'      => $pData['count'] . ' (' . $pData['total'] . ' Viewer)',
                'bits'      => number_format((int) $pData['total'], 0, ',', '.'),
                'sub'       => (string) $pData['total'],
                'hypetrain' => 'Stufe ' . (int) $pData['max_level'],
                default     => (string) $pData['count'],
            };
            ?>
            <article class="panel-card panel-<?= e($key) ?>" data-panel="<?= e($key) ?>">
                <header class="panel-header">
                    <div class="panel-title-wrap">
                        <span class="panel-icon" aria-hidden="true"><?= $def['icon'] ?></span>
                        <h2><?= e($def['title']) ?></h2>
                    </div>
                    <span class="panel-counter" data-counter="<?= e($key) ?>"><?= e($headlineValue) ?></span>
                </header>

                <?php if ($key === 'hypetrain'): ?>
                    <div class="hypetrain-record-bar">
                        <span>Bisheriger Rekord:</span>
                        <strong id="hypeTrainRecordValue">Stufe <?= (int) $snapshot['hype_train_record'] ?></strong>
                    </div>
                <?php endif; ?>

                <ul class="panel-list" data-list="<?= e($key) ?>">
                    <?php if (empty($pData['items'])): ?>
                        <li class="panel-empty">Noch keine Einträge in diesem Stream</li>
                    <?php else: ?>
                        <?php foreach ($pData['items'] as $item): ?>
                            <li class="event-item">
                                <div class="event-main">
                                    <strong class="event-user"><?= e($item['username']) ?></strong>
                                    <?php if ($key === 'raid'): ?>
                                        <span class="event-detail"><?= (int) $item['amount'] ?> Viewer</span>
                                    <?php elseif ($key === 'bits'): ?>
                                        <span class="event-detail"><?= (int) $item['amount'] ?> Bits<?= !empty($item['detail']) ? ' · ' . e($item['detail']) : '' ?></span>
                                    <?php elseif ($key === 'hypetrain'): ?>
                                        <span class="event-detail">Stufe <?= (int) $item['amount'] ?></span>
                                    <?php elseif ($key === 'channelpoints'): ?>
                                        <span class="event-detail"><?= e($item['detail'] ?: 'Prämie') ?> (<?= (int) $item['amount'] ?> Pkt.)</span>
                                    <?php elseif (!empty($item['detail'])): ?>
                                        <span class="event-detail"><?= e($item['detail']) ?></span>
                                    <?php endif; ?>
                                </div>
                                <span class="event-time"><?= e($item['time']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </ul>
            </article>
        <?php endforeach; ?>
    </section>
</main>

<script>
window.TSD_INITIAL_STATE = <?= json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
</script>

<?php Layout::renderFooter(['/assets/js/dashboard.js']); ?>
