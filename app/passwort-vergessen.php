<?php
declare(strict_types=1);
require __DIR__ . '/inc/boot.php';
require __DIR__ . '/inc/mail.php';

$error = null;
$sent = false;
if (is_post()) {
    $error = request_link(post('email'), register: false);
    $sent = $error === null;
}
page_start('Passwort vergessen');
?>
<section class="narrow">
<?php if ($sent): ?>
<h1>Sieh in dein Postfach</h1>
<p>Wir haben eine E-Mail an <strong><?= h(post('email')) ?></strong> geschickt. Der Link darin gilt 2 Stunden. Nichts angekommen? Sieh auch im Spam-Ordner nach.</p>
<?php else: ?>
<h1>Passwort vergessen</h1>
<p>Du bekommst einen Link, mit dem du ein neues Passwort festlegst.</p>
<?= error_box($error) ?>
<form method="post" class="form">
  <?= csrf_field() ?>
  <label>E-Mail-Adresse <input type="email" name="email" autocomplete="email" required maxlength="190" value="<?= h(post('email')) ?>"></label>
  <p class="actions"><button class="button">Link anfordern</button></p>
</form>
<p><a href="login.php">Zurück zum Anmelden</a></p>
<?php endif ?>
</section>
<?php page_end();
