# Twitch Stream Dashboard

Ein schlankes, selbst gehostetes Echtzeit-Dashboard für Twitch-Streamer in reinem PHP & MySQL (ohne Composer oder Node.js). Einfach auf einen Webspace oder VPS hochladen, das automatische Setup durchlaufen und direkt losstreamen.

## Features

* **7 feste Live-Panels auf statischer Oberfläche:**
  * **1. Reihe (scrollbar):** Kanalpunkte, Follows, Subs, Bits
  * **2. Reihe (kompakt, max. 5 Einträge):** Hype Train (inkl. automatischem Rekord-Tracking), Raids, Shoutouts
* **5-Sekunden-Alarme & Lautstärkeregler:** Neuester Eintrag blinkt während des 5-Sekunden-Alerts hell auf und gleicht sich danach farblich den übrigen Einträgen an; Hinweiston mit anpassbarer Lautstärke.
* **Echtzeit-Updates (Twitch EventSub v2 + SSE):** Automatische Live-Erkennung (`Verbindet`, `Online`, `Offline`) und 24/7-Event-Erfassung.
* **Automatisches Erst-Setup & Passwort-vergessen-Funktion:** Einfache Einrichtung ohne Host/Port-Abfrage sowie **Passwort vergessen** mit einmaligem Passwort (10 Minuten gültig).
* **Streambericht-Popup & Feedback:** Direkt über die Navigationsleiste als PDF herunterladen oder per E-Mail versenden (über `notification@streamersite.de` oder optional über einen eigenen Mailserver) plus Feedback-Dialog.
* **Dark-/Light-Mode & eigenes Logo:** Umschaltbares Farbschema, eigenes Logo/Favicon und urheberrechtsfreies Standard-Icon.
* **Saubere URLs ohne `.php`:** Alle Routen laufen per `.htaccess` ohne sichtbare Dateiendungen (`/`, `/login`, `/forgot-password`, `/settings`, `/setup`, `/webhook`, `/report`).

## Voraussetzungen

* **PHP 8.1+** mit `pdo_mysql`, `openssl`, `curl`, `fileinfo`
* **MySQL 8.0+ / MariaDB 10.4+**
* **Apache mit `mod_rewrite`** & **HTTPS (SSL)**

## Lizenz

MIT-Lizenz – siehe [LICENSE](LICENSE).
