<?php
declare(strict_types=1);

/**
 * Beispiel-Konfiguration für das Twitch Stream Dashboard.
 *
 * Diese Datei muss NICHT manuell bearbeitet werden.
 * Beim ersten Aufruf im Browser startet automatisch das Setup (/setup)
 * und erstellt config/config.php samt sicherem Verschlüsselungsschlüssel.
 */

return [
    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'twitch_dashboard',
        'user'    => 'db_user',
        'pass'    => 'db_password',
        'charset' => 'utf8mb4',
    ],
    'app_key'  => 'WIRD_BEIM_SETUP_AUTOMATISCH_GENERIERT',
    'timezone' => 'Europe/Berlin',
];
