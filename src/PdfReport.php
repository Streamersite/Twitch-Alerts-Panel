<?php
declare(strict_types=1);

/**
 * Abhängigkeitsfreier PDF-Generator (PDF 1.4, A4, WinAnsiEncoding für deutsche Umlaute).
 * Erzeugt einen übersichtlichen Stream-Bericht für alle 7 Panels + Event-Verlauf.
 */
final class PdfReport
{
    private array $pages = [];
    private string $currentStream = '';
    private float $y = 800.0;

    public static function generate(string $channelName, array $snapshot, array $events): string
    {
        $pdf = new self();
        $pdf->newPage();

        $since = $snapshot['last_reset_at'] ?? date('Y-m-d H:i:s');
        $generated = date('d.m.Y H:i');
        $record = (int) ($snapshot['hype_train_record'] ?? 0);

        // Header-Banner
        $pdf->drawRect(40, 748, 515, 62, [0.43, 0.25, 0.85]);
        $pdf->drawText(56, 785, 'TWITCH STREAM-BERICHT', 18, true, [1, 1, 1]);
        $pdf->drawText(56, 764, 'Kanal: ' . ($channelName ?: 'Mein Kanal') . '   |   Erstellt: ' . $generated, 10, false, [0.92, 0.90, 1]);
        $pdf->y = 724;

        $pdf->drawText(40, $pdf->y, 'Zeitraum seit letztem Reset: ' . date('d.m.Y H:i', strtotime($since)), 9.5, false, [0.35, 0.35, 0.40]);
        $pdf->y -= 24;

        // Übersicht der 7 Panels
        $pdf->drawText(40, $pdf->y, 'Zusammenfassung der 7 Panels', 13, true, [0.12, 0.12, 0.18]);
        $pdf->y -= 10;
        $pdf->drawLine(40, $pdf->y, 555, $pdf->y, [0.82, 0.82, 0.88]);
        $pdf->y -= 18;

        $p = $snapshot['panels'] ?? [];
        $summaryRows = [
            ['Raids',         (string) ($p['raid']['count'] ?? 0) . ' Raids',          (string) ($p['raid']['total'] ?? 0) . ' Viewer gesamt'],
            ['Bits',          (string) ($p['bits']['count'] ?? 0) . ' Cheers',         (string) ($p['bits']['total'] ?? 0) . ' Bits gesamt'],
            ['Follows',       (string) ($p['follow']['count'] ?? 0) . ' neue Follows', '-'],
            ['Subs',          (string) ($p['sub']['count'] ?? 0) . ' Events',          (string) ($p['sub']['total'] ?? 0) . ' Subs gesamt'],
            ['Hype Train',    'Max. Stufe im Stream: ' . (int) ($p['hypetrain']['max_level'] ?? 0), 'Bisheriger Rekord: Stufe ' . $record],
            ['Shoutouts',     (string) ($p['shoutout']['count'] ?? 0) . ' Shoutouts',  '-'],
            ['Kanalpunkte',   (string) ($p['channelpoints']['count'] ?? 0) . ' Einlösungen', (string) ($p['channelpoints']['total'] ?? 0) . ' Punkte'],
        ];

        $pdf->drawRect(40, $pdf->y - 6, 515, 22, [0.94, 0.94, 0.97]);
        $pdf->drawText(50, $pdf->y + 1, 'Panel', 10, true, [0.2, 0.2, 0.28]);
        $pdf->drawText(190, $pdf->y + 1, 'Anzahl / Status', 10, true, [0.2, 0.2, 0.28]);
        $pdf->drawText(365, $pdf->y + 1, 'Details / Gesamtwert', 10, true, [0.2, 0.2, 0.28]);
        $pdf->y -= 24;

        foreach ($summaryRows as $idx => $row) {
            if ($idx % 2 === 1) {
                $pdf->drawRect(40, $pdf->y - 6, 515, 20, [0.98, 0.98, 0.99]);
            }
            $pdf->drawText(50, $pdf->y, $row[0], 10, true, [0.15, 0.15, 0.22]);
            $pdf->drawText(190, $pdf->y, $row[1], 10, false, [0.2, 0.2, 0.25]);
            $pdf->drawText(365, $pdf->y, $row[2], 10, false, [0.2, 0.2, 0.25]);
            $pdf->y -= 20;
        }

        $pdf->y -= 18;
        $pdf->drawText(40, $pdf->y, 'Chronologischer Event-Verlauf (' . count($events) . ' Einträge)', 13, true, [0.12, 0.12, 0.18]);
        $pdf->y -= 10;
        $pdf->drawLine(40, $pdf->y, 555, $pdf->y, [0.82, 0.82, 0.88]);
        $pdf->y -= 18;

        if (empty($events)) {
            $pdf->drawText(40, $pdf->y, 'In diesem Stream-Zeitraum wurden noch keine echten Events aufgezeichnet.', 10, false, [0.45, 0.45, 0.50]);
        } else {
            $labels = [
                'raid'          => 'Raid',
                'bits'          => 'Bits',
                'follow'        => 'Follow',
                'sub'           => 'Sub',
                'hypetrain'     => 'Hype Train',
                'shoutout'      => 'Shoutout',
                'channelpoints' => 'Kanalpunkte',
            ];

            $pdf->drawEventTableHeader();
            foreach ($events as $ev) {
                if ($pdf->y < 60) {
                    $pdf->newPage();
                    $pdf->y = 785;
                    $pdf->drawEventTableHeader();
                }
                $time = date('H:i', strtotime((string) $ev['created_at']));
                $type = $labels[$ev['event_type']] ?? $ev['event_type'];
                $user = mb_strimwidth((string) $ev['username'], 0, 24, '...');
                $info = mb_strimwidth(self::formatEventDetail($ev), 0, 42, '...');

                $pdf->drawText(46, $pdf->y, $time, 9, false, [0.35, 0.35, 0.4]);
                $pdf->drawText(95, $pdf->y, $type, 9, true, [0.2, 0.2, 0.28]);
                $pdf->drawText(180, $pdf->y, $user, 9, false, [0.15, 0.15, 0.2]);
                $pdf->drawText(330, $pdf->y, $info, 9, false, [0.3, 0.3, 0.36]);
                $pdf->y -= 16;
            }
        }

        return $pdf->output();
    }

    private static function formatEventDetail(array $ev): string
    {
        $amt = (int) ($ev['amount'] ?? 0);
        $detail = trim((string) ($ev['detail'] ?? ''));
        return match ($ev['event_type']) {
            'raid'          => $amt . ' Viewer' . ($detail ? ' - ' . $detail : ''),
            'bits'          => $amt . ' Bits' . ($detail ? ' - ' . $detail : ''),
            'hypetrain'     => 'Stufe ' . $amt . ($detail ? ' (' . $detail . ')' : ''),
            'channelpoints' => ($detail ?: 'Prämie') . ' (' . $amt . ' Pkt.)',
            default         => $detail !== '' ? $detail : ($amt > 1 ? (string) $amt : 'Standard'),
        };
    }

    private function drawEventTableHeader(): void
    {
        $this->drawRect(40, $this->y - 5, 515, 19, [0.94, 0.94, 0.97]);
        $this->drawText(46, $this->y, 'Zeit', 9, true, [0.2, 0.2, 0.28]);
        $this->drawText(95, $this->y, 'Typ', 9, true, [0.2, 0.2, 0.28]);
        $this->drawText(180, $this->y, 'Benutzer', 9, true, [0.2, 0.2, 0.28]);
        $this->drawText(330, $this->y, 'Details', 9, true, [0.2, 0.2, 0.28]);
        $this->y -= 20;
    }

    private function newPage(): void
    {
        if ($this->currentStream !== '') {
            $this->pages[] = $this->currentStream;
        }
        $this->currentStream = '';
        $this->y = 800.0;
    }

    private function drawRect(float $x, float $y, float $w, float $h, array $rgb): void
    {
        $this->currentStream .= sprintf(
            "%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f\n",
            $rgb[0], $rgb[1], $rgb[2], $x, $y, $w, $h
        );
    }

    private function drawLine(float $x1, float $y1, float $x2, float $y2, array $rgb): void
    {
        $this->currentStream .= sprintf(
            "%.3F %.3F %.3F RG 0.8 w %.2F %.2F m %.2F %.2F l S\n",
            $rgb[0], $rgb[1], $rgb[2], $x1, $y1, $x2, $y2
        );
    }

    private function drawText(float $x, float $y, string $text, float $size, bool $bold, array $rgb): void
    {
        $font = $bold ? '/F2' : '/F1';
        $encoded = $this->encodePdfText($text);
        $this->currentStream .= sprintf(
            "BT %.3F %.3F %.3F rg %s %.1F Tf %.2F %.2F Td (%s) Tj ET\n",
            $rgb[0], $rgb[1], $rgb[2], $font, $size, $x, $y, $encoded
        );
    }

    private function encodePdfText(string $text): string
    {
        $win1252 = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        if ($win1252 === false) {
            $win1252 = preg_replace('/[^\x20-\x7E]/', '', $text) ?? '';
        }
        return str_replace(['\\', '(', ')'], ['\\\\', '\(', '\)'], $win1252);
    }

    private function output(): string
    {
        if ($this->currentStream !== '') {
            $this->pages[] = $this->currentStream;
            $this->currentStream = '';
        }

        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        $pageRefs = [];
        $objId = 5;
        $totalPages = count($this->pages);

        foreach ($this->pages as $idx => $stream) {
            $footer = sprintf(
                "BT 0.5 0.5 0.55 rg /F1 8 Tf 40 26 Td (%s) Tj ET\n",
                $this->encodePdfText('Twitch Stream Dashboard  |  Seite ' . ($idx + 1) . ' von ' . $totalPages)
            );
            $fullStream = $stream . $footer;
            $contentId = $objId++;
            $pageId = $objId++;

            $objects[$contentId] = "<< /Length " . strlen($fullStream) . " >>\nstream\n" . $fullStream . "endstream";
            $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents {$contentId} 0 R >>";
            $pageRefs[] = "{$pageId} 0 R";
        }

        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $pageRefs) . '] /Count ' . count($pageRefs) . ' >>';

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        ksort($objects);
        foreach ($objects as $id => $content) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$content}\nendobj\n";
        }

        $xrefPos = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF";
        return $pdf;
    }
}
