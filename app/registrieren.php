<?php
declare(strict_types=1);
require __DIR__ . '/inc/boot.php';
require __DIR__ . '/inc/mail.php';

$error = null;
$sent = false;
if (is_post()) {
    $error = request_link(post('email'), register: true);
    $sent = $error === null;
}
page_start('Konto anlegen');
?>
<section class="narrow">
<?php if ($sent): ?>
<h1>Sieh in dein Postfach</h1>
<p>Wir haben eine E-Mail an <strong><?= h(post('email')) ?></strong> geschickt. Der Link darin gilt 2 Stunden. Nichts angekommen? Sieh auch im Spam-Ordner nach.</p>
<?php else: ?>
<h1>Konto anlegen</h1>
<p>Gib deine E-Mail-Adresse ein. Du bekommst einen Link, mit dem du dein Passwort festlegst.</p>
<?= error_box($error) ?>
<form method="post" class="form">
  <?= csrf_field() ?>
  <label>E-Mail-Adresse <input type="email" name="email" autocomplete="email" required maxlength="190" value="<?= h(post('email')) ?>"></label>
  <p class="actions"><button class="button">Link anfordern</button></p>
</form>
<p>Hinweise zu deinen Daten stehen in der <a href="datenschutz.php">Datenschutzerklärung</a>. Schon registriert? <a href="login.php">Anmelden</a></p>
<?php endif ?>
</section>
<?php page_end();
