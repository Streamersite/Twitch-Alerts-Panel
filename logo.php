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

// Eigenständiges, urheberrechtsfreies Standard-Logo (Live-Signalwellen & Dashboard-Indikator)
header('Content-Type: image/svg+xml; charset=utf-8');
header('Cache-Control: public, max-age=86400');
echo <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64">
  <defs>
    <linearGradient id="bg" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="#38BDF8"/>
      <stop offset="50%" stop-color="#6366F1"/>
      <stop offset="100%" stop-color="#9333EA"/>
    </linearGradient>
  </defs>
  <rect width="64" height="64" rx="16" fill="url(#bg)"/>
  <circle cx="32" cy="34" r="6" fill="#FFFFFF"/>
  <path d="M21 44a15.5 15.5 0 0 1 0-20" fill="none" stroke="#FFFFFF" stroke-width="3.6" stroke-linecap="round"/>
  <path d="M43 24a15.5 15.5 0 0 1 0 20" fill="none" stroke="#FFFFFF" stroke-width="3.6" stroke-linecap="round"/>
  <path d="M14.5 50a24.5 24.5 0 0 1 0-32" fill="none" stroke="#FFFFFF" stroke-opacity="0.72" stroke-width="3.2" stroke-linecap="round"/>
  <path d="M49.5 18a24.5 24.5 0 0 1 0 32" fill="none" stroke="#FFFFFF" stroke-opacity="0.72" stroke-width="3.2" stroke-linecap="round"/>
  <rect x="24" y="47" width="16" height="4" rx="2" fill="#FFFFFF" fill-opacity="0.9"/>
</svg>
SVG;
exit;
