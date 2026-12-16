<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Bootstrap.php';

$customPath = '';
if (is_app_installed()) {
    $file = Settings::get('custom_logo_file');
    if ($file !== '') {
        $candidate = UPLOADS_DIR . '/' . basename($file);
        if (is_file($candidate)) {
            $customPath = $candidate;
        }
    }
}

if ($customPath !== '') {
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) ($finfo->file($customPath) ?: 'image/png');
    header('Content-Type: ' . $mime);
    header('Cache-Control: public, max-age=86400');
    header('Content-Length: ' . filesize($customPath));
    readfile($customPath);
    exit;
}

// Schlichtes Standard-SVG-Logo (funktioniert als Logo und Favicon)
header('Content-Type: image/svg+xml; charset=utf-8');
header('Cache-Control: public, max-age=86400');
echo <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64">
  <defs>
    <linearGradient id="g" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="#9146FF"/>
      <stop offset="100%" stop-color="#5B21B6"/>
    </linearGradient>
  </defs>
  <rect width="64" height="64" rx="16" fill="url(#g)"/>
  <path d="M18 16h28v22l-8 8h-8l-6 6v-6h-6V16zm5 5v18h6v5l5-5h6l5-5V21H23zm9 4h4v10h-4V25zm8 0h4v10h-4V25z" fill="#FFFFFF"/>
</svg>
SVG;
exit;
