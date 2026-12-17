<?php
declare(strict_types=1);

require_once __DIR__ . '/src/Bootstrap.php';

// Setup dauerhaft sperren, sobald bereits ein Benutzer existiert
if (is_app_installed()) {
    redirect_to('/');
}

start_app_session();

$errors = [];
$form = [
    'db_host'  => '127.0.0.1',
    'db_port'  => '3306',
    'db_name'  => '',
    'db_user'  => '',
    'username' => '',
    'email'    => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Ungültiges Sicherheits-Token. Bitte lade die Seite neu.';
    } else {
        $form['db_host']  = trim((string) ($_POST['db_host'] ?? '127.0.0.1'));
        $form['db_port']  = trim((string) ($_POST['db_port'] ?? '3306'));
        $form['db_name']  = trim((string) ($_POST['db_name'] ?? ''));
        $form['db_user']  = trim((string) ($_POST['db_user'] ?? ''));
        $dbPass           = (string) ($_POST['db_pass'] ?? '');
        $form['username'] = trim((string) ($_POST['username'] ?? ''));
        $form['email']    = trim((string) ($_POST['email'] ?? ''));
        $password         = (string) ($_POST['password'] ?? '');
        $passwordConfirm  = (string) ($_POST['password_confirm'] ?? '');

        if ($form['db_host'] === '' || $form['db_name'] === '' || $form['db_user'] === '') {
            $errors[] = 'Bitte fülle alle Datenbank-Pflichtfelder aus.';
        }
        if (mb_strlen($form['username']) < 3) {
            $errors[] = 'Der Benutzername muss mindestens 3 Zeichen lang sein.';
        }
        if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Bitte gib eine gültige E-Mail-Adresse ein.';
        }
        if (mb_strlen($password) < 8) {
            $errors[] = 'Das Passwort muss mindestens 8 Zeichen lang sein.';
        } elseif ($password !== $passwordConfirm) {
            $errors[] = 'Die beiden Passwörter stimmen nicht überein.';
        }

        if (!is_writable(dirname(CONFIG_FILE))) {
            $errors[] = 'Der Ordner config/ ist nicht beschreibbar. Bitte setze Schreibrechte (CHMOD 755/775).';
        }

        if (empty($errors)) {
            try {
                $port = max(1, (int) $form['db_port']);
                $pdo = Database::createPdo($form['db_host'], $port, $form['db_name'], $form['db_user'], $dbPass);

                // Schema automatisch anlegen (SQL-Kommentarzeilen vorher sauber entfernen)
                $schemaPath = APP_ROOT . '/database/schema.sql';
                $sql = file_get_contents($schemaPath);
                if ($sql === false) {
                    throw new RuntimeException('database/schema.sql konnte nicht gelesen werden.');
                }
                $sqlClean = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
                $statements = array_filter(
                    array_map('trim', explode(';', $sqlClean)),
                    static fn(string $s): bool => $s !== ''
                );
                foreach ($statements as $stmtSql) {
                    $pdo->exec($stmtSql);
                }

                // Sicherheitshalber prüfen, ob bereits Benutzer existieren
                $existingCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
                if ($existingCount > 0) {
                    throw new RuntimeException('In dieser Datenbank existiert bereits ein Benutzerkonto.');
                }

                // Sicheren App-Key erzeugen & config/config.php schreiben
                $appKey = bin2hex(random_bytes(32));
                $configExport = "<?php\n"
                    . "declare(strict_types=1);\n\n"
                    . "return " . var_export([
                        'db' => [
                            'host'    => $form['db_host'],
                            'port'    => $port,
                            'name'    => $form['db_name'],
                            'user'    => $form['db_user'],
                            'pass'    => $dbPass,
                            'charset' => 'utf8mb4',
                        ],
                        'app_key'  => $appKey,
                        'timezone' => 'Europe/Berlin',
                    ], true) . ";\n";

                if (file_put_contents(CONFIG_FILE, $configExport, LOCK_EX) === false) {
                    throw new RuntimeException('config/config.php konnte nicht gespeichert werden.');
                }
                @chmod(CONFIG_FILE, 0640);

                // Ersten Benutzer anlegen
                $insUser = $pdo->prepare(
                    'INSERT INTO users (username, email, password_hash) VALUES (:u, :e, :p)'
                );
                $insUser->execute([
                    ':u' => $form['username'],
                    ':e' => $form['email'],
                    ':p' => password_hash($password, PASSWORD_DEFAULT),
                ]);
                $newUserId = (int) $pdo->lastInsertId();

                // Standard-Einstellungen initialisieren
                $defaults = [
                    'theme_mode'            => 'dark',
                    'sound_enabled'         => '1',
                    'hype_train_record'     => '0',
                    'report_mode'           => 'download',
                    'mail_method'           => 'smtp',
                    'smtp_port'             => '587',
                    'smtp_encryption'       => 'tls',
                    'last_reset_at'         => date('Y-m-d H:i:s'),
                    'reset_counter'         => '0',
                    'twitch_webhook_secret' => bin2hex(random_bytes(24)),
                    'logo_updated_at'       => (string) time(),
                ];
                $insSetting = $pdo->prepare(
                    'INSERT INTO settings (setting_key, setting_value)
                     VALUES (:k, :v)
                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
                );
                foreach ($defaults as $k => $v) {
                    $insSetting->execute([':k' => $k, ':v' => $v]);
                }

                // Direkt einloggen & ins Dashboard leiten
                Auth::loginById($newUserId);
                redirect_to('/');
            } catch (Throwable $e) {
                $errors[] = 'Setup fehlgeschlagen: ' . $e->getMessage();
            }
        }
    }
}

Layout::renderHead('Erst-Setup | Twitch Stream Dashboard', 'dark', '1');
?>
<main class="auth-wrapper">
    <div class="auth-card auth-card-wide">
        <div class="auth-header">
            <img src="<?= e(app_url('/logo')) ?>" alt="Dashboard Logo" class="auth-logo">
            <h1>Erst-Einrichtung</h1>
            <p class="text-muted">Verbinde deine Datenbank und lege deinen ersten Benutzer an, um das Dashboard zu starten.</p>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <ul>
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= e(app_url('/setup')) ?>" class="stack-form" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <fieldset class="form-section">
                <legend>1. Datenbank-Verbindung (MySQL / MariaDB)</legend>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label for="db_host">Datenbank-Host</label>
                        <input type="text" id="db_host" name="db_host" value="<?= e($form['db_host']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="db_port">Port</label>
                        <input type="number" id="db_port" name="db_port" value="<?= e($form['db_port']) ?>" required>
                    </div>
                </div>
                <div class="form-group">
                    <label for="db_name">Datenbankname</label>
                    <input type="text" id="db_name" name="db_name" value="<?= e($form['db_name']) ?>" placeholder="z. B. twitch_dashboard" required>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label for="db_user">Datenbank-Benutzer</label>
                        <input type="text" id="db_user" name="db_user" value="<?= e($form['db_user']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="db_pass">Datenbank-Passwort</label>
                        <input type="password" id="db_pass" name="db_pass" autocomplete="new-password">
                    </div>
                </div>
            </fieldset>

            <fieldset class="form-section">
                <legend>2. Ersten Benutzer anlegen</legend>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label for="username">Benutzername</label>
                        <input type="text" id="username" name="username" value="<?= e($form['username']) ?>" minlength="3" required>
                    </div>
                    <div class="form-group">
                        <label for="email">E-Mail-Adresse (für Stream-Berichte)</label>
                        <input type="email" id="email" name="email" value="<?= e($form['email']) ?>" required>
                    </div>
                </div>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label for="password">Passwort (mind. 8 Zeichen)</label>
                        <input type="password" id="password" name="password" minlength="8" autocomplete="new-password" required>
                    </div>
                    <div class="form-group">
                        <label for="password_confirm">Passwort bestätigen</label>
                        <input type="password" id="password_confirm" name="password_confirm" minlength="8" autocomplete="new-password" required>
                    </div>
                </div>
            </fieldset>

            <button type="submit" class="btn btn-primary btn-block">Setup abschließen &amp; Dashboard öffnen</button>
        </form>
    </div>
</main>
<?php Layout::renderFooter(); ?>
