<?php
declare(strict_types=1);
require __DIR__ . '/inc/boot.php';

const REMIND_DAYS = [0 => 'gar nicht', 7 => '7 Tage vorher', 14 => '14 Tage vorher', 30 => '30 Tage vorher'];

$user = require_user();
$errors = [];
if (is_post()) {
    $action = post('action');
    if ($action === 'logout') {
        $_SESSION = [];
        session_regenerate_id(true);
        redirect('index.php');
    }
    if ($action === 'remind') {
        $days = post('remind_days');
        if (ctype_digit($days) && isset(REMIND_DAYS[(int) $days])) {
            query('UPDATE users SET remind_days = ? WHERE id = ?', [(int) $days, $user['id']]);
            flash('Deine Erinnerung ist gespeichert.');
            redirect('konto.php');
        }
        $errors['remind'] = 'Wähle einen Eintrag aus.';
    }
    if ($action === 'password' || $action === 'delete') {
        if (rate_limited("konto {$user['id']}", 10)) {
            $errors[$action] = 'Zu viele Versuche. Warte eine Stunde.';
        } elseif (!password_verify(post('current'), $user['password_hash'])) {
            $errors[$action] = 'Dein aktuelles Passwort stimmt nicht.';
        } elseif ($action === 'delete') {
            query('DELETE FROM users WHERE id = ?', [$user['id']]); // Abos und Links löscht die Datenbank mit
            $_SESSION = [];
            session_regenerate_id(true);
            flash('Dein Konto und alle Abos sind gelöscht.');
            redirect('login.php');
        } else {
            $errors['password'] = password_error(post('password'), post('repeat'));
            if ($errors['password'] === null) {
                $user['password_hash'] = password_hash(post('password'), PASSWORD_DEFAULT);
                query('UPDATE users SET password_hash = ? WHERE id = ?', [$user['password_hash'], $user['id']]);
                login($user);
                flash('Dein Passwort ist gespeichert. Andere Geräte sind abgemeldet.');
                redirect('konto.php');
            }
        }
    }
}
page_start('Konto', 'konto.php');
?>
<div class="narrow">
<h1>Konto</h1>
<p class="lead"><?= h($user['email']) ?></p>
<form method="post"><?= csrf_field() ?><button class="button outline" name="action" value="logout">Abmelden</button></form>

<section>
<h2>Erinnerung</h2>
<p>Vor Kündigungsfristen und eingetragenen Preiserhöhungen schicken wir dir eine E-Mail. Bei Probeabos kommt sie frühestens 3 Tage vorher.</p>
<?= error_box($errors['remind'] ?? null) ?>
<form method="post" class="form">
  <?= csrf_field() ?>
  <label>Erinnere mich <select name="remind_days"><?= options(REMIND_DAYS, $user['remind_days']) ?></select></label>
  <p class="actions"><button class="button" name="action" value="remind">Erinnerung speichern</button></p>
</form>
</section>

<section>
<h2>Passwort ändern</h2>
<?= error_box($errors['password'] ?? null) ?>
<form method="post" class="form">
  <?= csrf_field() ?>
  <label>Aktuelles Passwort <input type="password" name="current" autocomplete="current-password" required></label>
  <label>Neues Passwort, mindestens 10 Zeichen <input type="password" name="password" autocomplete="new-password" minlength="10" required></label>
  <label>Neues Passwort wiederholen <input type="password" name="repeat" autocomplete="new-password" minlength="10" required></label>
  <p class="actions"><button class="button" name="action" value="password">Passwort speichern</button></p>
</form>
</section>

<details class="danger"<?= isset($errors['delete']) ? ' open' : '' ?>>
  <summary>Konto löschen</summary>
  <p>Dein Konto und alle eingetragenen Abos werden sofort und endgültig gelöscht.</p>
  <?= error_box($errors['delete'] ?? null) ?>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <label>Aktuelles Passwort <input type="password" name="current" autocomplete="current-password" required></label>
    <p class="actions"><button class="button outline" name="action" value="delete">Konto löschen</button></p>
  </form>
</details>
</div>
<?php page_end();
