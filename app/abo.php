<?php
// Abo anlegen, bearbeiten und löschen.
declare(strict_types=1);
require __DIR__ . '/inc/boot.php';

const MAX_ABOS = 500;

$user = require_user();
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$abo = null;
if (isset($_GET['id'])) {
    $abo = query('SELECT * FROM subscriptions WHERE id = ? AND user_id = ?', [$id, $user['id']])->fetch();
    if (!$abo) {
        http_response_code(404);
        page_start('Abo nicht gefunden');
        echo '<section class="narrow"><h1>Dieses Abo gibt es nicht</h1><p><a href="index.php">Zur Übersicht</a></p></section>';
        page_end();
        exit;
    }
}

$errors = [];
if (is_post()) {
    if ($abo && post('action') === 'delete') {
        query('DELETE FROM subscriptions WHERE id = ? AND user_id = ?', [$id, $user['id']]);
        flash("„{$abo['name']}“ ist gelöscht.");
        redirect('index.php');
    }
    [$data, $errors] = validate_abo($_POST);
    if (!$abo && !$errors && query('SELECT COUNT(*) FROM subscriptions WHERE user_id = ?', [$user['id']])->fetchColumn() >= MAX_ABOS) {
        $errors['name'] = 'Mehr als ' . MAX_ABOS . ' Abos sind nicht möglich. Lösche zuerst ein altes.';
    }
    if (!$errors) {
        $data = $abo ? keep_price_change($abo, $data, today()) : $data;
        // Spaltennamen kommen aus validate_abo(), nicht aus der Eingabe
        $set = implode(', ', array_map(static fn ($column) => "$column = ?", array_keys($data)));
        if ($abo) {
            query("UPDATE subscriptions SET $set WHERE id = ? AND user_id = ?", [...array_values($data), $id, $user['id']]);
        } else {
            query("INSERT INTO subscriptions SET $set, user_id = ?", [...array_values($data), $user['id']]);
        }
        flash("„{$data['name']}“ ist gespeichert.");
        redirect('index.php');
    }
}

$defaults = ['name' => '', 'person' => '', 'price' => '', 'new_price' => '', 'new_price_from' => '', 'trial_notice' => '1', 'billing_interval' => 'm1', 'first_payment' => '', 'category' => 'streaming',
    'payment_method' => 'lastschrift', 'contract' => 'open', 'term_end' => '', 'renew_months' => '1',
    'notice_count' => '1', 'notice_unit' => 'month', 'note' => ''];
$v = $defaults;
if ($abo) {
    $price = static fn (int $cents): string => number_format($cents / 100, 2, ',', '');
    $planned = $abo['new_price_from'] !== null && $abo['new_price_from'] > today()->format('Y-m-d');
    $v = [
        'price' => $price(price_on($abo, today())),
        'new_price' => $planned ? $price($abo['new_price_cents']) : '',
        'new_price_from' => $planned ? $abo['new_price_from'] : '',
        'trial_notice' => $abo['contract'] === 'trial' ? (string) $abo['notice_count'] : $defaults['trial_notice'],
    ] + array_map(strval(...), $abo);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($defaults) as $key) {
        $v[$key] = isset($_POST[$key]) ? post($key) : $v[$key];
    }
}

$people = array_unique(array_filter(array_column(user_abos($user['id']), 'person'), static fn ($name) => $name !== ''));

page_start($abo ? $abo['name'] : 'Abo hinzufügen');
?>
<section class="narrow">
<h1><?= $abo ? h($abo['name']) : 'Abo hinzufügen' ?></h1>
<?= $errors ? error_box('Noch nicht gespeichert. Prüfe die markierten Felder.') : '' ?>
<form method="post" class="form" novalidate>
  <?= csrf_field() ?>
  <label>Name
    <input name="name" maxlength="100" required autocomplete="off" value="<?= h($v['name']) ?>"<?= invalid($errors, 'name') ?>><?= field_error($errors, 'name') ?></label>
  <label>Wer? (freiwillig)
    <input name="person" maxlength="50" autocomplete="off" list="personen" placeholder="Zum Beispiel ein Familienmitglied" value="<?= h($v['person']) ?>"<?= invalid($errors, 'person') ?>><?= field_error($errors, 'person') ?></label>
  <datalist id="personen"><?php foreach ($people as $name): ?><option value="<?= h($name) ?>"><?php endforeach ?></datalist>
  <div class="pair">
    <label>Preis in Euro
      <input name="price" inputmode="decimal" required autocomplete="off" placeholder="12,99" value="<?= h($v['price']) ?>"<?= invalid($errors, 'price') ?>><?= field_error($errors, 'price') ?></label>
    <label>Abbuchung
      <select name="billing_interval"><?= options(INTERVALS, $v['billing_interval']) ?></select></label>
  </div>
  <p class="hint" id="umrechnung" aria-live="polite"></p>
  <details class="change"<?= $v['new_price'] . $v['new_price_from'] !== '' ? ' open' : '' ?>>
    <summary>Preisänderung eintragen</summary>
    <div class="pair">
      <label>Neuer Preis in Euro
        <input name="new_price" inputmode="decimal" autocomplete="off" value="<?= h($v['new_price']) ?>"<?= invalid($errors, 'new_price') ?>><?= field_error($errors, 'new_price') ?></label>
      <label>Gilt ab
        <input type="date" name="new_price_from" value="<?= h($v['new_price_from']) ?>"<?= invalid($errors, 'new_price_from') ?>><?= field_error($errors, 'new_price_from') ?></label>
    </div>
  </details>
  <label>Nächste Zahlung am
    <input type="date" name="first_payment" required value="<?= h($v['first_payment']) ?>"<?= invalid($errors, 'first_payment') ?>><?= field_error($errors, 'first_payment') ?></label>
  <div class="pair">
    <label>Kategorie
      <select name="category"><?= options(CATEGORIES, $v['category']) ?></select></label>
    <label>Bezahlt mit
      <select name="payment_method"><?= options(PAYMENT_METHODS, $v['payment_method']) ?></select></label>
  </div>

  <fieldset>
    <legend>Vertrag</legend>
    <div class="choice">
<?php foreach (['open' => 'Jederzeit kündbar', 'fixed' => 'Feste Laufzeit', 'trial' => 'Probeabo', 'cancelled' => 'Schon gekündigt'] as $key => $label): ?>
      <label><input type="radio" name="contract" value="<?= $key ?>"<?= $v['contract'] === $key ? ' checked' : '' ?>><span><?= $label ?></span></label>
<?php endforeach ?>
    </div>
    <div class="term">
      <label><span class="not-trial">Läuft bis</span><span class="trial">Probezeit endet am</span>
        <input type="date" name="term_end" value="<?= h($v['term_end']) ?>"<?= invalid($errors, 'term_end') ?>><?= field_error($errors, 'term_end') ?></label>
    </div>
    <div class="trial">
      <label>So viele Tage vorher musst du kündigen
        <input name="trial_notice" inputmode="numeric" maxlength="2" value="<?= h($v['trial_notice']) ?>"<?= invalid($errors, 'trial_notice') ?>><?= field_error($errors, 'trial_notice') ?></label>
    </div>
    <div class="renewal">
      <label>Verlängert sich
        <select name="renew_months"><?= options(RENEWALS, $v['renew_months']) ?></select></label>
      <div class="pair">
        <label>Kündigungsfrist
          <input name="notice_count" inputmode="numeric" maxlength="2" value="<?= h($v['notice_count']) ?>"<?= invalid($errors, 'notice_count') ?>><?= field_error($errors, 'notice_count') ?></label>
        <label>Einheit
          <select name="notice_unit"><?= options(NOTICE_UNITS, $v['notice_unit']) ?></select></label>
      </div>
    </div>
  </fieldset>

  <label>Notiz (freiwillig)
    <textarea name="note" rows="3" maxlength="500"<?= invalid($errors, 'note') ?>><?= h($v['note']) ?></textarea><?= field_error($errors, 'note') ?></label>
  <p class="actions"><button class="button">Abo speichern</button><a href="index.php">Abbrechen</a></p>
</form>
<?php if ($abo): ?>
<details class="danger">
  <summary>Abo löschen</summary>
  <form method="post">
    <?= csrf_field() ?>
    <p>„<?= h($abo['name']) ?>“ wird endgültig aus deiner Liste entfernt. Den Vertrag beim Anbieter kündigst du damit nicht.</p>
    <button class="button outline" name="action" value="delete">Abo löschen</button>
  </form>
</details>
<?php endif ?>
</section>
<?php page_end();
