<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Bootstrap.php';

$user = Auth::requireLogin();
$channel = Settings::get('twitch_display_name') ?: Settings::get('twitch_username') ?: $user['username'];
$snapshot = EventRepository::getDashboardSnapshot();
$events = EventRepository::getReportEvents();
$pdf = PdfReport::generate($channel, $snapshot, $events);

$filename = 'stream-bericht-' . date('Y-m-d_Hi') . '.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: no-store');
echo $pdf;
exit;
