<?php
declare(strict_types=1);
require __DIR__ . '/inc/boot.php';

$user = require_user();
$today = today();
$abos = array_filter(user_abos($user['id']), static fn ($a) => is_active($a, $today));

$groups = ['category' => [], 'payment_method' => [], 'person' => []];
foreach ($abos as $abo) {
    // Probeabos kosten noch nichts, ihre ersten Zahlungen stehen aber schon in der Jahresansicht
    foreach (in_trial($abo, $today) ? [] : array_keys($groups) as $field) {
        $groups[$field][$abo[$field]] = ($groups[$field][$abo[$field]] ?? 0) + monthly_cents($abo, $today);
    }
}
$monthly = array_sum($groups['category']);
$rises = array_filter($abos, static fn ($a) => price_rises($a, $today->modify('-1 year'), $today->modify('+1 year')));
usort($rises, static fn ($a, $b) => $b['new_price_from'] <=> $a['new_price_from']);

/** @param array<string, int> $sums */
function bars(array $sums, array $labels): void
{
    arsort($sums);
    $max = max($sums);
    echo '<dl class="bars">';
    foreach ($sums as $key => $cents) {
        printf('<div><dt>%s</dt><dd>%s</dd><svg aria-hidden="true"><rect width="%.1f%%" height="100%%" rx="4"/></svg></div>',
            h($labels[$key]), euro($cents), $cents / $max * 100);
    }
    echo '</dl>';
}

page_start('Kosten', 'kosten.php');
?>
<h1>Kosten</h1>
<?php if (!$abos): ?>
<p class="lead">Sobald du ein Abo eingetragen hast, siehst du hier, wofür du wie viel ausgibst.</p>
<p><a class="button" href="abo.php">Abo hinzufügen</a></p>
<?php else: ?>
<p class="lead"><?= euro($monthly) ?> im Monat, wenn alle Zahlungen gleichmäßig verteilt wären.</p>
<?php if ($monthly): ?>
<div class="columns even">
  <section><h2>Nach Kategorie, im Monat</h2><?php bars($groups['category'], CATEGORIES) ?></section>
  <section><h2>Nach Bezahlart, im Monat</h2><?php bars($groups['payment_method'], PAYMENT_METHODS) ?></section>
<?php if (array_keys($groups['person']) !== ['']): ?>
  <section><h2>Nach Person, im Monat</h2><?php bars($groups['person'], ['' => 'Ohne Angabe'] + array_combine(array_keys($groups['person']), array_keys($groups['person']))) ?></section>
<?php endif ?>
</div>
<?php endif ?>
<?php if ($rises): ?>
<section class="rises">
  <h2>Preiserhöhungen</h2>
  <ul>
<?php foreach ($rises as $abo):
    $from = new DateTimeImmutable($abo['new_price_from']); ?>
    <li><span class="what"><a href="abo.php?id=<?= $abo['id'] ?>"><?= h($abo['name']) ?></a><small><?= $from > $today ? 'Ab ' : 'Seit ', date_de($from), ': ', euro($abo['new_price_cents']), ' statt ', euro($abo['price_cents']) ?></small></span>
      <span class="cost"><strong>+ <?= euro(yearly_increase($abo)) ?></strong><small>im Jahr</small></span></li>
<?php endforeach ?>
  </ul>
</section>
<?php endif ?>
<section>
  <h2>Was in den nächsten 12 Monaten wirklich abgebucht wird</h2>
  <p>Beträge in ganzen Euro, beginnend mit dem laufenden Monat.</p>
  <?= year_chart(payments_per_month($abos, $today)) ?>
</section>
<?php endif;
page_end();
