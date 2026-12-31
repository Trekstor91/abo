<?php
declare(strict_types=1);
require __DIR__ . '/inc/boot.php';

$user = require_user();
$today = today();
$abos = array_filter(user_abos($user['id']), static fn ($a) => is_active($a, $today));

$groups = ['category' => [], 'payment_method' => []];
$start = $today->modify('first day of this month');
$months = [];
for ($i = 0; $i < 12; $i++) {
    $months[$start->modify("+$i months")->format('Y-m')] = 0;
}
foreach ($abos as $abo) {
    foreach (array_keys($groups) as $field) {
        $groups[$field][$abo[$field]] = ($groups[$field][$abo[$field]] ?? 0) + monthly_cents($abo);
    }
    foreach (payments($abo, $start, $start->modify('+12 months -1 day')) as $date) {
        $months[$date->format('Y-m')] += $abo['price_cents'];
    }
}
$monthly = array_sum($groups['category']);
$maxMonth = max($months);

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
<div class="columns even">
  <section><h2>Nach Kategorie, im Monat</h2><?php bars($groups['category'], CATEGORIES) ?></section>
  <section><h2>Nach Bezahlart, im Monat</h2><?php bars($groups['payment_method'], PAYMENT_METHODS) ?></section>
</div>
<section>
  <h2>Was in den nächsten 12 Monaten wirklich abgebucht wird</h2>
  <p>Beträge in ganzen Euro, beginnend mit dem laufenden Monat.</p>
  <ol class="year">
<?php foreach ($months as $key => $cents):
    $month = MONTHS[(int) substr($key, 5)]; ?>
    <li title="<?= $month, ' ', substr($key, 0, 4), ': ', euro($cents) ?>"><span class="value"><?= number_format($cents / 100, 0, ',', '.') ?></span><?= column($maxMonth ? $cents / $maxMonth * 100 : 0) ?><abbr title="<?= $month, ' ', substr($key, 0, 4) ?>"><?= mb_substr($month, 0, 3) ?></abbr></li>
<?php endforeach ?>
  </ol>
</section>
<?php endif;
page_end();
