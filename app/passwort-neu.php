<?php
// Ziel des Links aus der E-Mail: bestätigt die Adresse und legt das Passwort fest.
declare(strict_types=1);
require __DIR__ . '/inc/boot.php';

$token = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
$user = query('SELECT u.* FROM tokens t JOIN users u ON u.id = t.user_id WHERE t.token_hash = ? AND t.expires_at > ?',
    [hash('sha256', $token), now()])->fetch();
$error = null;
if ($user && is_post()) {
    $error = password_error(post('password'), post('repeat'));
    if ($error === null) {
        $user['password_hash'] = password_hash(post('password'), PASSWORD_DEFAULT);
        query('UPDATE users SET password_hash = ? WHERE id = ?', [$user['password_hash'], $user['id']]);
        query('DELETE FROM tokens WHERE user_id = ?', [$user['id']]);
        login($user);
        flash('Dein Passwort ist gespeichert.');
        redirect('index.php');
    }
}
page_start('Passwort festlegen');
?>
<section class="narrow">
<?php if (!$user): ?>
<h1>Dieser Link gilt nicht mehr</h1>
<p>Er ist älter als 2 Stunden oder wurde schon benutzt. <a href="passwort-vergessen.php">Neuen Link anfordern</a></p>
<?php else: ?>
<h1>Passwort festlegen</h1>
<p>Für <?= h($user['email']) ?>. Mindestens 10 Zeichen.</p>
<?= error_box($error) ?>
<form method="post" class="form">
  <?= csrf_field() ?>
  <input type="hidden" name="username" autocomplete="username" value="<?= h($user['email']) ?>">
  <label>Neues Passwort <input type="password" name="password" autocomplete="new-password" minlength="10" required></label>
  <label>Passwort wiederholen <input type="password" name="repeat" autocomplete="new-password" minlength="10" required></label>
  <p class="actions"><button class="button">Passwort speichern</button></p>
</form>
<?php endif ?>
</section>
<?php page_end();
