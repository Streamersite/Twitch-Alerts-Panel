# Twitch Stream Dashboard

Ein schlankes, selbst gehostetes Echtzeit-Dashboard für Twitch-Streamer in reinem PHP & MySQL (ohne Composer oder Node.js). Einfach auf einen Webspace oder VPS hochladen, das automatische Setup durchlaufen und direkt losstreamen.

## Features

* **7 feste Live-Panels auf statischer Oberfläche:**
  * **1. Reihe (scrollbar):** Kanalpunkte, Follows, Subs, Bits
  * **2. Reihe (kompakt, max. 5 Einträge):** Hype Train (inkl. automatischem Rekord-Tracking), Raids, Shoutouts
* **Farbliche Hervorhebung:** Der jeweils neueste Eintrag jedes Panels wird direkt farblich hervorgehoben.
* **Echtzeit-Updates (Twitch EventSub + SSE):** Unterstützt u. a. Hype Train v2 sowie automatische Live-Erkennung (`Verbindet`, `Online`, `Offline`).
* **5-Sekunden-Alarme & Lautstärkeregler:** Deutliches optisches Aufleuchten pro Panel plus zuschaltbarer Hinweiston mit einstellbarer Lautstärke.
* **Automatisches Erst-Setup:** Datenbankname, Benutzer, Passwort und Admin-Konto direkt im Browser anlegen – Tabellen entstehen automatisch, danach sperrt sich das Setup.
* **Streambericht-Popup & Feedback:** Direkt über die Navigationsleiste als PDF herunterladen oder per E-Mail versenden (standardmäßig über `notification@streamersite.de` oder optional über einen eigenen SMTP-Server) sowie integrierter Feedback-Dialog.
* **Dark-/Light-Mode & eigenes Logo:** Umschaltbares Farbschema und eigenes Logo für Login, Navigationsleiste und Favicon (inkl. urheberrechtsfreiem Standard-Icon).
* **Saubere URLs ohne `.php`:** Alle Routen laufen per `.htaccess` ohne sichtbare Dateiendungen.

## Voraussetzungen

* **PHP 8.1+** mit `pdo_mysql`, `openssl`, `curl`, `fileinfo`
* **MySQL 8.0+ / MariaDB 10.4+**
* **Apache mit `mod_rewrite`** & **HTTPS (SSL)**

## Installation

1. Alle Dateien (inkl. `.htaccess`) in das Webroot-Verzeichnis (z. B. `httpdocs/`) hochladen.
2. Sicherstellen, dass `config/` und `uploads/` für PHP beschreibbar sind.
3. Domain im Browser öffnen → das Erst-Setup (`/setup`) startet automatisch.
4. Unter **Benutzerkonto → 2. Twitch-Verbindung** Client-ID, Client-Secret und Twitchname speichern und einmalig autorisieren (inkl. integriertem Hilfe-Dialog).

## Lizenz

MIT-Lizenz – siehe [LICENSE](LICENSE).
