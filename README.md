# Twitch Stream Dashboard

Ein schlankes, selbst gehostetes Echtzeit-Dashboard für Twitch-Streamer – komplett ohne Composer, Node.js oder externe Abhängigkeiten. Einfach auf einen PHP-Webspace oder VPS hochladen, das automatische Setup durchlaufen und loslegen.

## Features

* **7 feste Live-Panels:** Raids, Bits, Follows, Subs, Hype Train (inkl. automatischem Rekord-Tracking), Shoutouts und Kanalpunkte.
* **Echtzeit-Updates ohne Seiten-Reload:** Twitch EventSub Webhooks in Kombination mit Server-Sent Events (SSE).
* **Feste 15-Sekunden-Alarme:** Deutliches optisches Aufleuchten pro Panel plus optional zuschaltbarer Standard-Hinweiston (Web Audio API).
* **Automatisches Erst-Setup:** Beim ersten Aufruf werden Datenbankverbindung, Tabellenstruktur und der erste Benutzer direkt im Browser eingerichtet – danach sperrt sich das Setup dauerhaft.
* **Streambericht als PDF:** Je nach Einstellung direkter PDF-Download oder automatischer E-Mail-Versand per SMTP (auch mit Gmail, GMX, Web.de) bzw. Server-Standard (`PHP mail()`).
* **Dark- & Light-Mode:** Umschaltbar direkt in der Navigationsleiste.
* **Eigenes Logo & Favicon:** Hochladen, Ersetzen und Löschen im Benutzerkonto – automatisch aktiv auf Login-Seite, in der Navigationsleiste und als Browser-Favicon.
* **Saubere URLs ohne Dateiendungen:** Alle Routen laufen dank `.htaccess` ohne sichtbares `.php` (`/`, `/login`, `/settings`, `/setup`, `/webhook`, `/report`).
* **Sicherheit ab Werk:** AES-256-GCM-Verschlüsselung für SMTP-Passwörter & Twitch-Secrets, CSRF-Schutz, HMAC-SHA256-Signaturprüfung für Twitch EventSub und geschützte interne Ordner.

## Voraussetzungen

* **PHP 8.1 oder höher** (getestet bis PHP 8.5) mit Erweiterungen `pdo_mysql`, `openssl`, `curl`, `fileinfo`
* **MySQL 8.0+ oder MariaDB 10.4+**
* **Apache Webserver mit `mod_rewrite`** (Standard auf Plesk & klassischem Webhosting)
* **HTTPS (SSL-Zertifikat)** – von Twitch zwingend für EventSub-Webhooks erforderlich

## Installation (Schnellstart)

1. Repository herunterladen (oder klonen) und alle Dateien inkl. der versteckten `.htaccess`-Dateien in das Webroot-Verzeichnis deines Servers (z. B. `httpdocs/`) hochladen.
2. Sicherstellen, dass die Ordner `config/` und `uploads/` für PHP beschreibbar sind.
3. Deine Domain im Browser aufrufen – du wirst automatisch zu `/setup` weitergeleitet.
4. Datenbank-Zugangsdaten und deinen ersten Benutzer (Benutzername, E-Mail-Adresse, Passwort) eintragen und speichern.
5. Du landest direkt im Dashboard. Öffne oben **Benutzerkonto**, um deine Twitch-Verbindung einzurichten (inkl. integrierter Schritt-für-Schritt-Hilfe).

> **Hinweis zu Nginx / Plesk:** Falls du Plesk mit Nginx-Proxy nutzt, ist Apache mit `.htaccess` standardmäßig aktiv. Bei reinem Nginx ohne Apache müssen die Rewrite-Regeln aus der `.htaccess` in die Nginx-Konfiguration übernommen werden.

## Twitch EventSub einrichten

Im Dashboard unter **Benutzerkonto → 2. Twitch-Verbindung** findest du einen eigenen **Hilfe-Button**, der jeden Schritt erklärt:

1. App in der [Twitch Developer Console](https://dev.twitch.tv/console/apps) anlegen.
2. Die angezeigte OAuth-URL (`https://deine-domain.de/twitch-auth`) eintragen.
3. Client-ID, Client-Secret und deinen Twitchnamen im Dashboard speichern.
4. Einmalig auf **„Mit Twitch autorisieren & EventSub aktivieren“** klicken – alle Webhooks für die 7 Panels werden automatisch registriert.

## Projektstruktur

```text
twitch-stream-dashboard/
├── .gitignore
├── .htaccess                  # Versteckt .php-Endungen & sperrt interne Ordner
├── LICENSE                    # MIT-Lizenz
├── README.md
├── index.php                  # Route: / (7 Live-Panels)
├── login.php                  # Route: /login
├── logout.php                 # Route: /logout
├── setup.php                  # Route: /setup (Einmaliges Erst-Setup)
├── settings.php               # Route: /settings (Benutzerkonto)
├── webhook.php                # Route: /webhook (Twitch EventSub)
├── report.php                 # Route: /report (PDF-Download)
├── logo.php                   # Routen: /logo & /favicon
├── twitch_auth.php            # Route: /twitch-auth (Twitch OAuth)
├── api/
│   ├── sse.php                # Route: /api/sse
│   └── action.php             # Route: /api/action
├── assets/
│   ├── css/style.css
│   └── js/
│       ├── app.js
│       ├── dashboard.js
│       └── settings.js
├── config/
│   ├── .htaccess
│   └── config.example.php
├── database/
│   ├── .htaccess
│   └── schema.sql
├── src/
│   ├── .htaccess
│   ├── Auth.php
│   ├── Bootstrap.php
│   ├── Crypto.php
│   ├── Database.php
│   ├── EventRepository.php
│   ├── Layout.php
│   ├── PdfReport.php
│   ├── Settings.php
│   ├── SmtpMailer.php
│   └── TwitchApi.php
└── uploads/
    ├── .htaccess
    └── .gitkeep
```

## Lizenz

Dieses Projekt steht unter der **MIT-Lizenz** – siehe [LICENSE](LICENSE).
