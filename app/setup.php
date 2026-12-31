<?php
// Einmalige Einrichtung beim ersten Aufruf: prüft Datenbank und Postfach, legt Tabellen und erstes Konto an
// und schreibt config.php. Sobald config.php existiert, ist diese Seite gesperrt.
declare(strict_types=1);
require __DIR__ . '/inc/boot.php';
require __DIR__ . '/inc/mail.php';

if (installed()) {
    redirect('index.php');
}

$v = ['base_url' => base_url(), 'db_host' => 'localhost', 'db_name' => '', 'db_user' => '',
    'smtp_host' => '', 'smtp_port' => '587', 'smtp_user' => '', 'smtp_from' => '', 'email' => ''];
$errors = [];

if (is_post()) {
    foreach (array_keys($v) as $key) {
        $v[$key] = trim(post($key));
    }
    $v['base_url'] = rtrim($v['base_url'], '/');
    $v['email'] = mb_strtolower($v['email']);
    if (!filter_var($v['base_url'], FILTER_VALIDATE_URL) || !preg_match('#^https?://#', $v['base_url'])) {
        $errors['base_url'] = 'Gib die vollständige Adresse ein, zum Beispiel https://beispiel.de/abos.';
    }
    foreach (['db_host', 'smtp_host'] as $key) {
        if (!preg_match('/^[a-z0-9.-]+$/iD', $v[$key])) {
            $errors[$key] = 'Gib nur den Servernamen ein, ohne http:// und ohne Port.';
        }
    }
    if (!preg_match('/^[^;\s]+$/D', $v['db_name'])) {
        $errors['db_name'] = 'Gib den Namen der Datenbank ein.';
    }
    foreach (['db_user' => 'Gib den Benutzer der Datenbank ein.', 'smtp_user' => 'Gib den Benutzer des Postfachs ein.'] as $key => $message) {
        if ($v[$key] === '') {
            $errors[$key] = $message;
        }
    }
    // Der lokale Testserver läuft auf einem freien Port
    if (!in_array($v['smtp_port'], ['587', '465'], true) && $v['smtp_host'] !== '127.0.0.1') {
        $errors['smtp_port'] = 'Wähle einen Eintrag aus.';
    }
    foreach (['smtp_from', 'email'] as $key) {
        if (!filter_var($v[$key], FILTER_VALIDATE_EMAIL) || strlen($v[$key]) > 190) {
            $errors[$key] = 'Gib eine gültige E-Mail-Adresse ein.';
        }
    }
    if ($error = password_error(post('password'), post('repeat'))) {
        $errors['password'] = $error;
    }

    $file = config_file();
    if (!$errors && !is_writable(dirname($file))) {
        $errors['form'] = 'PHP darf im Ordner der App keine Dateien anlegen. Erlaube Schreibzugriff auf den Ordner und versuche es noch einmal.';
    }
    $config = [
        'base_url' => $v['base_url'],
        'db' => ['host' => $v['db_host'], 'name' => $v['db_name'], 'user' => $v['db_user'], 'password' => post('db_password')],
        'smtp' => ['host' => $v['smtp_host'], 'port' => (int) $v['smtp_port'], 'user' => $v['smtp_user'],
            'password' => post('smtp_password'), 'from' => $v['smtp_from']],
        'cron_key' => bin2hex(random_bytes(24)),
    ];
    if (!$errors) {
        try {
            $pdo = connect($config['db']);
            foreach (preg_split('/;\R/', file_get_contents(__DIR__ . '/inc/schema.sql'), -1, PREG_SPLIT_NO_EMPTY) as $sql) {
                if (trim($sql) !== '') {
                    $pdo->exec($sql);
                }
            }
        } catch (PDOException $e) {
            $errors['db_host'] = 'Die Datenbank meldet: ' . $e->getMessage();
        }
    }
    if (!$errors) {
        try {
            send_mail($v['email'], APP_NAME . ' ist eingerichtet',
                "Der E-Mail-Versand funktioniert. Du erreichst " . APP_NAME . " hier:\n\n{$v['base_url']}\n", $config['smtp']);
        } catch (PHPMailer\PHPMailer\Exception $e) {
            $errors['smtp_host'] = 'Die Test-E-Mail konnte nicht gesendet werden: ' . $e->getMessage();
        }
    }
    if (!$errors) {
        $hash = password_hash(post('password'), PASSWORD_DEFAULT);
        $pdo->prepare('INSERT INTO users (email, password_hash, created_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)')
            ->execute([$v['email'], $hash, now()]);
        // Erst vollständig schreiben, dann umbenennen: config.php ist nie halb fertig
        $temp = "$file." . bin2hex(random_bytes(8)) . '.php';
        file_put_contents($temp, "<?php\n// Von setup.php angelegt. Gehört nie ins Repository.\nreturn " . var_export($config, true) . ";\n");
        chmod($temp, 0640);
        rename($temp, $file);
        clearstatcache();
        login(query('SELECT * FROM users WHERE email = ?', [$v['email']])->fetch());
        page_start('Fertig');
        ?>
<section class="narrow">
<h1>Alles eingerichtet</h1>
<p>Du bist angemeldet, und eine Test-E-Mail ist unterwegs an <?= h($v['email']) ?>.</p>
<h2>Noch ein Schritt für die Erinnerungen</h2>
<p>Lege bei deinem Hoster einen Cronjob an, der diese Adresse einmal am Tag aufruft:</p>
<p class="code"><?= h($v['base_url'] . '/cron.php?key=' . $config['cron_key']) ?></p>
<p>Behalte die Adresse für dich. Sie wird hier nur einmal gezeigt; der Schlüssel steht auch in der Datei config.php auf dem Server.</p>
<p class="actions"><a class="button" href="index.php">Zur Übersicht</a></p>
</section>
        <?php
        page_end();
        exit;
    }
}

$field = static function (string $name, string $label, string $attributes = '', string $hint = '') use (&$errors, &$v): void {
    $value = isset($v[$name]) ? ' value="' . h($v[$name]) . '"' : '';
    echo '<label>', $label, $hint ? "<small>$hint</small>" : '', '<input name="', $name, '" ', $attributes, $value, invalid($errors, $name), '>',
        field_error($errors, $name), '</label>';
};
page_start('Einrichtung');
?>
<section class="narrow">
<h1>Meine Abos einrichten</h1>
<p>Diese Seite erscheint nur einmal. Die Zugangsdaten für Datenbank und Postfach findest du im Kundenbereich deines Hosters.</p>
<?= error_box($errors['form'] ?? ($errors ? 'Noch nicht eingerichtet. Prüfe die markierten Felder und gib die Passwörter noch einmal ein.' : null)) ?>
<form method="post" class="form" novalidate>
  <?= csrf_field() ?>
  <?php $field('base_url', 'Adresse der App', 'type="url" required') ?>
  <fieldset>
    <legend>Datenbank</legend>
    <?php $field('db_host', 'Server', 'required autocomplete="off"') ?>
    <?php $field('db_name', 'Name der Datenbank', 'required autocomplete="off"') ?>
    <?php $field('db_user', 'Benutzer', 'required autocomplete="off"') ?>
    <?php $field('db_password', 'Passwort', 'type="password" autocomplete="off"') ?>
  </fieldset>
  <fieldset>
    <legend>E-Mail-Postfach</legend>
    <?php $field('smtp_host', 'Postausgangsserver (SMTP)', 'required autocomplete="off"') ?>
    <label>Verschlüsselung und Port
      <select name="smtp_port"><?= options(['587' => 'STARTTLS, Port 587', '465' => 'SSL/TLS, Port 465'], $v['smtp_port']) ?></select><?= field_error($errors, 'smtp_port') ?></label>
    <?php $field('smtp_user', 'Benutzer', 'required autocomplete="off"', 'Meist die E-Mail-Adresse des Postfachs') ?>
    <?php $field('smtp_password', 'Passwort', 'type="password" autocomplete="off"') ?>
    <?php $field('smtp_from', 'Absenderadresse', 'type="email" required autocomplete="off"') ?>
  </fieldset>
  <fieldset>
    <legend>Dein Konto</legend>
    <?php $field('email', 'E-Mail-Adresse', 'type="email" required autocomplete="username"') ?>
    <?php $field('password', 'Passwort, mindestens 10 Zeichen', 'type="password" required autocomplete="new-password"') ?>
    <?php $field('repeat', 'Passwort wiederholen', 'type="password" required autocomplete="new-password"') ?>
  </fieldset>
  <p class="actions"><button class="button">Einrichten</button></p>
</form>
</section>
<?php page_end();
