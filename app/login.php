<?php
declare(strict_types=1);
require __DIR__ . '/inc/boot.php';

if (current_user()) {
    redirect('index.php');
}
$error = null;
$email = '';
if (is_post()) {
    $email = mb_strtolower(trim(post('email')));
    $ip = $_SERVER['REMOTE_ADDR'];
    if (rate_limited("login-ip $ip", 50) || rate_limited("login $ip $email", 10)) {
        $error = 'Zu viele Versuche. Warte eine Stunde oder lege ein neues Passwort fest.';
    } else {
        $user = query('SELECT * FROM users WHERE email = ?', [$email])->fetch();
        // Auch ohne Konto rechnen, damit die Antwortzeit nichts verrät
        $hash = $user['password_hash'] ?? null;
        $valid = password_verify(post('password'), $hash ?? password_hash('x', PASSWORD_DEFAULT));
        if ($hash !== null && $valid) {
            login($user);
            redirect('index.php');
        }
        $error = 'E-Mail-Adresse oder Passwort stimmt nicht.';
    }
}
page_start('Anmelden');
?>
<section class="narrow">
<h1>Anmelden</h1>
<?= error_box($error) ?>
<form method="post" class="form">
  <?= csrf_field() ?>
  <label>E-Mail-Adresse <input type="email" name="email" autocomplete="username" required value="<?= h($email) ?>"></label>
  <label>Passwort <input type="password" name="password" autocomplete="current-password" required></label>
  <p class="actions"><button class="button">Anmelden</button><a href="passwort-vergessen.php">Passwort vergessen</a></p>
</form>
<p>Noch kein Konto? <a href="registrieren.php">Konto anlegen</a></p>
</section>
<?php page_end();
