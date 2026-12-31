<?php
declare(strict_types=1);
require __DIR__ . '/inc/boot.php';

$user = require_user();
$today = today();
$first = $today->modify('first day of this month');
$wanted = $_GET['monat'] ?? '';
if (is_string($wanted) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/D', $wanted)) {
    $first = new DateTimeImmutable("$wanted-01");
}
$last = $first->modify('last day of this month');

$days = [];
$sum = 0;
foreach (user_abos($user['id']) as $abo) {
    foreach (payments($abo, $first, $last) as $date) {
        $days[(int) $date->format('j')]['payments'][] = ['cents' => price_on($abo, $date)] + $abo;
        $sum += price_on($abo, $date);
    }
    // Es wird immer die nächste einhaltbare Frist gezeigt
    $next = next_deadline($abo, max($first, $today));
    if ($next && $next['deadline'] <= $last && $last >= $today) {
        $days[(int) $next['deadline']->format('j')]['deadlines'][] = $abo;
    }
}
ksort($days);
$title = MONTHS[(int) $first->format('n')] . ' ' . $first->format('Y');

page_start("Kalender $title", 'kalender.php');
?>
<div class="head">
  <h1><?= $title ?></h1>
  <nav class="sort" aria-label="Monat wechseln">
    <a href="?monat=<?= $first->modify('-1 month')->format('Y-m') ?>">Zurück</a>
    <a href="kalender.php">Heute</a>
    <a href="?monat=<?= $first->modify('+1 month')->format('Y-m') ?>">Weiter</a>
  </nav>
</div>
<p class="lead"><?= $sum ? euro($sum) . ' werden in diesem Monat abgebucht.' : 'In diesem Monat wird nichts abgebucht.' ?></p>
<div class="columns even">
<table class="month">
  <caption class="hidden">Zahltage im <?= $title ?></caption>
  <thead><tr><?php foreach (['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'] as $name): ?><th scope="col"><abbr title="<?= $name ?>"><?= substr($name, 0, 2) ?></abbr></th><?php endforeach ?></tr></thead>
  <tbody><tr>
<?php
$offset = (int) $first->format('N') - 1;
echo str_repeat('<td></td>', $offset);
for ($d = 1, $count = (int) $last->format('j'); $d <= $count; $d++) {
    if ($d > 1 && ($d + $offset) % 7 === 1) {
        echo "</tr>\n<tr>";
    }
    $isToday = $first->format('Y-m-') . sprintf('%02d', $d) === $today->format('Y-m-d');
    $class = trim((isset($days[$d]['payments']) ? 'pay ' : '') . (isset($days[$d]['deadlines']) ? 'deadline ' : '') . ($isToday ? 'today' : ''));
    $cell = isset($days[$d]) ? "<a href=\"#tag-$d\">$d</a>" : "<span>$d</span>";
    echo "<td" . ($class ? " class=\"$class\"" : '') . ($isToday ? ' aria-current="date"' : '') . ">$cell</td>";
}
echo str_repeat('<td></td>', (7 - ($offset + $count) % 7) % 7);
?>
  </tr></tbody>
</table>
<section>
<?php if (!$days): ?>
  <p>Keine Zahlungen und keine Kündigungsfristen.</p>
<?php endif ?>
<?php foreach ($days as $d => $day): ?>
  <div class="day" id="tag-<?= $d ?>">
    <h2><?= day_de($first->modify('+' . ($d - 1) . ' days')) ?></h2>
    <ul>
<?php foreach ($day['payments'] ?? [] as $abo): ?>
      <li><a href="abo.php?id=<?= $abo['id'] ?>"><?= h($abo['name']) ?></a><small><?= $abo['person'] !== '' ? 'für ' . h($abo['person']) . ', ' : '', PAYMENT_METHODS[$abo['payment_method']] ?></small><span class="num"><?= euro($abo['cents']) ?></span></li>
<?php endforeach ?>
<?php foreach ($day['deadlines'] ?? [] as $abo): ?>
      <li class="deadline"><a href="abo.php?id=<?= $abo['id'] ?>"><?= h($abo['name']) ?></a><small>Letzter Tag zum Kündigen</small></li>
<?php endforeach ?>
    </ul>
  </div>
<?php endforeach ?>
</section>
</div>
<?php page_end();
