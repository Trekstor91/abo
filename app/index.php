<?php
declare(strict_types=1);
require __DIR__ . '/inc/boot.php';

$today = today();
$user = current_user();

if (!$user) {
    // Beispieldaten: Tag ab heute => Cent
    $example = [];
    foreach ([2 => 1299, 5 => 3499, 9 => 999, 14 => 8990, 15 => 499, 21 => 2990, 27 => 1799] as $day => $cents) {
        $example[$today->modify("+$day days")->format('Y-m-d')] = $cents;
    }
    page_start(APP_NAME);
    ?>
<section class="hero">
  <h1>Sieh auf einen Blick, was deine Abos im Monat kosten.</h1>
  <p>Trag deine Abos ein. Wir rechnen jede Zahlung auf den Monat um und erinnern dich, bevor eine Kündigungsfrist abläuft.</p>
  <p class="actions"><a class="button light" href="registrieren.php">Konto anlegen</a><a href="login.php">Ich habe schon ein Konto</a></p>
  <?= month_band($example, $today) ?>
  <p class="caption">Beispiel: Abbuchungen der nächsten 30 Tage</p>
</section>
<section class="points">
  <div><h2>Umgerechnet auf den Monat</h2><p>99 € im Jahr sind 8,25 € im Monat. So lassen sich alle Abos vergleichen.</p></div>
  <div><h2>Rechtzeitig kündigen</h2><p>Laufzeit und Frist eintragen genügt. Du siehst das letzte Kündigungsdatum und bekommst vorher eine E-Mail.</p></div>
  <div><h2>Wissen, was abgeht</h2><p>Der Kalender zeigt, an welchem Tag welcher Betrag abgebucht wird.</p></div>
</section>
    <?php
    page_end();
    exit;
}

$all = user_abos($user['id']);
$abos = array_values(array_filter($all, static fn ($a) => is_active($a, $today)));
$ended = array_values(array_filter($all, static fn ($a) => !is_active($a, $today)));

$paid = array_filter($abos, static fn ($a) => !in_trial($a, $today));
$trials = array_filter($abos, static fn ($a) => in_trial($a, $today));
$sum = static fn (callable $cents, array $list): int => array_sum(array_map(static fn ($a) => $cents($a, $today), $list));
$monthly = $sum(monthly_cents(...), $paid);
$yearly = $sum(yearly_cents(...), $paid);

$perDay = [];
$upcoming = [];
$decisions = [];
foreach ($abos as $i => $abo) {
    foreach (payments($abo, $today, $today->modify('+29 days')) as $date) {
        $key = $date->format('Y-m-d');
        $perDay[$key] = ($perDay[$key] ?? 0) + price_on($abo, $date);
        $upcoming[] = ['date' => $date, 'abo' => $abo];
    }
    $abos[$i]['next'] = $next = next_deadline($abo, $today);
    if ($next && $next['deadline'] <= $today->modify('+30 days')) {
        $decisions[] = ['date' => $next['deadline'], 'abo' => $abo, 'text' => 'Bis ' . day_de($next['deadline']) . ' kündigen ('
            . in_days($next['deadline'], $today) . '), ' . deadline_consequence($abo, $next['end']) . '.'];
    }
    if (price_rises($abo, $today->modify('+1 day'), $today->modify('+30 days'))) {
        $from = new DateTimeImmutable($abo['new_price_from']);
        $decisions[] = ['date' => $from, 'abo' => $abo, 'text' => 'Wird am ' . day_de($from) . ' teurer: ' . euro($abo['new_price_cents'])
            . ' statt ' . euro($abo['price_cents']) . ', das sind ' . euro(yearly_increase($abo)) . ' mehr im Jahr.'];
    }
}
usort($upcoming, static fn ($a, $b) => $a['date'] <=> $b['date']);
usort($decisions, static fn ($a, $b) => $a['date'] <=> $b['date']);

$sorts = ['kosten' => 'Kosten', 'name' => 'Name', 'frist' => 'Kündigungsfrist'];
$sort = is_string($_GET['sort'] ?? null) && isset($sorts[$_GET['sort']]) ? $_GET['sort'] : 'kosten';
if ($sort === 'kosten') {
    usort($abos, static fn ($a, $b) => monthly_cents($b, $today) <=> monthly_cents($a, $today));
} elseif ($sort === 'frist') {
    $far = new DateTimeImmutable('9999-01-01');
    usort($abos, static fn ($a, $b) => ($a['next']['deadline'] ?? $far) <=> ($b['next']['deadline'] ?? $far));
}

page_start('Übersicht', 'index.php');

if (!$all): ?>
<section class="hero">
  <h1>Trag dein erstes Abo ein.</h1>
  <p>Name, Preis und nächste Zahlung reichen. Danach siehst du hier deine Kosten im Monat und die nächsten Abbuchungen.</p>
  <p class="actions"><a class="button light" href="abo.php">Abo hinzufügen</a></p>
  <?= month_band([], $today) ?>
</section>
<?php page_end();
    exit;
endif ?>

<section class="hero">
  <h1>Deine Abos kosten <span class="amount"><?= euro($monthly) ?></span> im Monat.</h1>
  <p>Das sind <?= euro($yearly) ?> im Jahr für <?= count($paid) === 1 ? 'ein Abo' : count($paid) . ' Abos' ?>.<?= $trials ? ' Behältst du deine Probeabos, kommen ' . euro($sum(monthly_cents(...), $trials)) . ' im Monat dazu.' : '' ?></p>
  <?= month_band($perDay, $today) ?>
  <p class="caption"><?= $upcoming ? 'In den nächsten 30 Tagen werden ' . euro(array_sum($perDay)) . ' abgebucht.' : 'In den nächsten 30 Tagen wird nichts abgebucht.' ?></p>
</section>

<?php if ($decisions): ?>
<section>
  <h2>Bald entscheiden</h2>
  <ul class="decide">
<?php foreach ($decisions as $d): ?>
    <li><a href="abo.php?id=<?= $d['abo']['id'] ?>"><strong><?= h($d['abo']['name']) ?></strong>
      <span><?= $d['text'] ?></span></a></li>
<?php endforeach ?>
  </ul>
</section>
<?php endif ?>

<div class="columns">
<section>
  <div class="head">
    <h2>Alle Abos</h2>
    <nav class="sort" aria-label="Sortierung">
<?php foreach ($sorts as $key => $label): ?>
      <a href="?sort=<?= $key ?>"<?= $key === $sort ? ' aria-current="true"' : '' ?>><?= $label ?></a>
<?php endforeach ?>
    </nav>
  </div>
<?php if ($abos): ?>
  <ul class="rows">
<?php foreach ($abos as $abo):
    $end = final_end($abo); ?>
    <li><a href="abo.php?id=<?= $abo['id'] ?>">
      <span class="what"><strong><?= h($abo['name']) ?></strong>
        <small><?php
          if ($end) {
              echo 'Endet am ', date_de($end);
          } elseif ($abo['contract'] === 'trial') {
              echo in_trial($abo, $today) ? 'Probezeit bis ' : 'Probezeit endete am ', date_de(new DateTimeImmutable($abo['term_end']));
          } elseif ($abo['next']) {
              echo 'Kündbar bis ', date_de($abo['next']['deadline']);
          } else {
              echo 'Jederzeit kündbar';
          } ?></small></span>
      <span class="cost"><strong><?= euro(in_trial($abo, $today) ? 0 : monthly_cents($abo, $today)) ?></strong>
        <small><?= in_trial($abo, $today) ? 'danach ' : '', $abo['billing_interval'] === 'm1' && !in_trial($abo, $today) ? '' : euro(price_on($abo, $today)) . ' ', INTERVALS[$abo['billing_interval']] ?></small></span>
    </a></li>
<?php endforeach ?>
  </ul>
<?php else: ?>
  <p>Zurzeit läuft kein Abo.</p>
<?php endif ?>
</section>

<section>
  <h2>Nächste Abbuchungen</h2>
<?php if ($upcoming): ?>
  <ul class="next">
<?php foreach (array_slice($upcoming, 0, 6) as $p): ?>
    <li><time datetime="<?= $p['date']->format('Y-m-d') ?>"><?= day_de($p['date']) ?></time><span><?= h($p['abo']['name']) ?></span><span class="num"><?= euro(price_on($p['abo'], $p['date'])) ?></span></li>
<?php endforeach ?>
  </ul>
  <p><a href="kalender.php">Zum Kalender</a></p>
<?php else: ?>
  <p>In den nächsten 30 Tagen steht nichts an.</p>
<?php endif ?>
</section>
</div>

<?php if ($ended): ?>
<details class="ended">
  <summary>Beendete Abos (<?= count($ended) ?>)</summary>
  <ul class="rows">
<?php foreach ($ended as $abo): ?>
    <li><a href="abo.php?id=<?= $abo['id'] ?>"><span class="what"><strong><?= h($abo['name']) ?></strong><small>Beendet am <?= date_de(final_end($abo)) ?></small></span></a></li>
<?php endforeach ?>
  </ul>
</details>
<?php endif;
page_end();
