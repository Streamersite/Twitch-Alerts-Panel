<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Bootstrap.php';

if (is_app_installed()) {
    Auth::logout();
    redirect_to('/login');
}
redirect_to('/setup');
