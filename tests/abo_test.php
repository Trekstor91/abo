<?php
declare(strict_types=1);

require __DIR__ . '/../app/inc/abo.php';
require __DIR__ . '/lib.php';

date_default_timezone_set('Europe/Berlin');

function d(string $date): DateTimeImmutable
{
    return new DateTimeImmutable($date);
}

function abo(array $changes = []): array
{
    return $changes + ['price_cents' => 1000, 'new_price_cents' => null, 'new_price_from' => null, 'billing_interval' => 'm1', 'first_payment' => '2026-01-31', 'contract' => 'open',
        'term_end' => null, 'renew_months' => 0, 'notice_count' => 0, 'notice_unit' => 'month'];
}

function dates(array $dates): string
{
    return implode(' ', array_map(static fn ($date) => $date->format('Y-m-d'), $dates));
}

function deadline(array $abo, string $today): ?string
{
    $next = next_deadline($abo, d($today));
    return $next ? $next['deadline']->format('Y-m-d') . ' / ' . $next['end']->format('Y-m-d') : null;
}

// Beträge
foreach (['12,99' => 1299, '12.99' => 1299, '12,9' => 1290, '12' => 1200, '1.234,50' => 123450, '1.234' => 123400, ' 5,00 € ' => 500,
    '99.999,99' => 9999999, '100000' => null, '0' => null, '-5' => null, '1,234' => null, '' => null, 'abc' => null, '1.23.4' => null] as $in => $out) {
    same($out, parse_price((string) $in), "Betrag \"$in\"");
}
same("1.234,50\u{00A0}€", euro(123450), 'Betrag anzeigen');

// Umrechnung
same(825, monthly_cents(abo(['price_cents' => 9900, 'billing_interval' => 'm12']), d('2026-01-01')), '99 € im Jahr = 8,25 € im Monat');
same(9900, yearly_cents(abo(['price_cents' => 9900, 'billing_interval' => 'm12']), d('2026-01-01')), 'Jahrespreis bleibt exakt');
same(333, monthly_cents(abo(['billing_interval' => 'm3']), d('2026-01-01')), 'Quartal wird gerundet');
same(1083, monthly_cents(abo(['billing_interval' => 'w4']), d('2026-01-01')), 'alle 4 Wochen = 13 Zahlungen im Jahr');
same(500, yearly_cents(abo(['billing_interval' => 'm24']), d('2026-01-01')), 'alle 2 Jahre');

// Zahlungstermine
same('2026-01-31 2026-02-28 2026-03-31', dates(payments(abo(), d('2026-01-01'), d('2026-03-31'))), 'Monatsende bleibt Monatsende');
same('2026-02-28', dates(payments(abo(), d('2026-02-01'), d('2026-02-28'))), 'Grenzen eingeschlossen');
same('', dates(payments(abo(), d('2025-01-01'), d('2026-01-30'))), 'nichts vor der ersten Zahlung');
same('2028-02-29', dates(payments(abo(['first_payment' => '2024-02-29', 'billing_interval' => 'm12']), d('2028-01-01'), d('2028-12-31'))), 'Schaltjahr');
same('2026-03-25 2026-04-01', dates(payments(abo(['first_payment' => '2026-01-07', 'billing_interval' => 'w1']), d('2026-03-20'), d('2026-04-02'))), 'wöchentlich über die Zeitumstellung');
$cancelled = abo(['first_payment' => '2026-01-15', 'contract' => 'cancelled', 'term_end' => '2026-03-15']);
same('2026-01-15 2026-02-15', dates(payments($cancelled, d('2026-01-01'), d('2026-12-31'))), 'keine Zahlung ab Vertragsende');

// Aktiv oder beendet
same(true, is_active($cancelled, d('2026-03-15')), 'am letzten Tag noch aktiv');
same(false, is_active($cancelled, d('2026-03-16')), 'danach beendet');
same(true, is_active(abo(), d('2099-01-01')), 'ohne Laufzeit immer aktiv');
same(false, is_active(abo(['contract' => 'fixed', 'term_end' => '2026-03-15']), d('2026-03-16')), 'endet automatisch');

// Kündigungsfristen
$fixed = abo(['contract' => 'fixed', 'term_end' => '2026-06-30', 'renew_months' => 12, 'notice_count' => 3]);
same('2026-03-30 / 2026-06-30', deadline($fixed, '2026-01-01'), 'erste Frist');
same('2026-03-30 / 2026-06-30', deadline($fixed, '2026-03-30'), 'am letzten Tag noch möglich');
same('2027-03-30 / 2027-06-30', deadline($fixed, '2026-03-31'), 'Frist verpasst: Verlängerung');
same('2026-06-16 / 2026-06-30', deadline(['notice_count' => 14, 'notice_unit' => 'day'] + $fixed, '2026-01-01'), 'Frist in Tagen');
same('2026-05-19 / 2026-06-30', deadline(['notice_count' => 6, 'notice_unit' => 'week'] + $fixed, '2026-01-01'), 'Frist in Wochen');
same('2026-02-28 / 2026-03-31', deadline(['term_end' => '2026-03-31', 'notice_count' => 1] + $fixed, '2026-01-01'), 'kurzer Monat');
same('2026-04-30 / 2026-07-30', deadline(['renew_months' => 1] + $fixed, '2026-04-01'), 'Frist länger als Verlängerung');
same(null, deadline(['contract' => 'cancelled'] + $fixed, '2026-01-01'), 'gekündigt: keine Frist');
same(null, deadline(['renew_months' => 0] + $fixed, '2026-01-01'), 'ohne Verlängerung: keine Frist');

// Preisänderung
$rise = abo(['new_price_cents' => 1200, 'new_price_from' => '2026-05-01']);
same([1000, 1200], [price_on($rise, d('2026-04-30')), price_on($rise, d('2026-05-01'))], 'neuer Preis ab dem Stichtag');
same(2400, yearly_increase($rise), 'Mehrkosten im Jahr');
same(true, price_rises($rise, d('2026-04-01'), d('2026-05-01')), 'Erhöhung im Zeitraum');
same(false, price_rises($rise, d('2026-05-02'), d('2026-06-01')), 'Erhöhung außerhalb');
same(false, price_rises(['new_price_cents' => 900] + $rise, d('2026-04-01'), d('2026-06-01')), 'Senkung ist keine Erhöhung');
$form = static fn (int $price, ?int $new = null, ?string $from = null) => ['price_cents' => $price, 'new_price_cents' => $new, 'new_price_from' => $from];
$history = $form(1000, 1200, '2026-05-01');
same($history, keep_price_change($rise, $form(1200), d('2026-06-01')), 'vergangene Änderung bleibt beim Speichern erhalten');
same($form(1100), keep_price_change($rise, $form(1100), d('2026-06-01')), 'korrigierter Preis ersetzt sie');
same($form(1200, 1500, '2026-09-01'), keep_price_change($rise, $form(1200, 1500, '2026-09-01'), d('2026-06-01')), 'neue Änderung ersetzt sie');
same($form(1000), keep_price_change($rise, $form(1000), d('2026-04-01')), 'geplante Änderung lässt sich entfernen');

// Jahresübersicht
$year = payments_per_month([$rise, abo(['price_cents' => 5000, 'billing_interval' => 'm12', 'first_payment' => '2026-12-01'])], d('2026-04-20'));
same(['2026-04', '2027-03'], [array_key_first($year), array_key_last($year)], '12 Monate ab dem laufenden');
same([1000, 1200, 6200, 12 * 1200 - 200 + 5000], [$year['2026-04'], $year['2026-05'], $year['2026-12'], array_sum($year)], 'Summen je Monat');

// Probeabo
$trial = abo(['contract' => 'trial', 'first_payment' => '2026-03-15', 'term_end' => '2026-03-14', 'notice_count' => 1, 'notice_unit' => 'day']);
same('2026-03-13 / 2026-03-14', deadline($trial, '2026-03-13'), 'Probezeit: letzter Tag zum Kündigen');
same(null, deadline($trial, '2026-03-14'), 'Probezeit: Frist verpasst, keine weitere');
same([true, false], [in_trial($trial, d('2026-03-14')), in_trial($trial, d('2026-03-15'))], 'Probezeit bis einschließlich Enddatum');
same(true, is_active($trial, d('2027-01-01')), 'läuft nach der Probezeit weiter');
same("sonst kostet es 10,00\u{00A0}€ jeden Monat ab 15.03.2026", deadline_consequence($trial, d('2026-03-14')), 'Folge beim Probeabo');

// Eingaben
$input = ['name' => 'Test', 'price' => '9,99', 'billing_interval' => 'm1', 'first_payment' => '2026-05-01', 'category' => 'streaming',
    'payment_method' => 'paypal', 'contract' => 'open', 'term_end' => 'unsinn', 'renew_months' => 'x', 'note' => ''];
same([], validate_abo($input)[1], 'versteckte Vertragsfelder stören nicht');
same(['term_end', 'renew_months', 'notice_count'], array_keys(validate_abo(['contract' => 'fixed'] + $input)[1]), 'Vertragsfelder werden geprüft');
same(['first_payment'], array_keys(validate_abo(['first_payment' => '2026-02-30'] + $input)[1]), 'ungültiges Datum');
same(['name'], array_keys(validate_abo(['name' => ['x']] + $input)[1]), 'Array statt Text');
same(['category'], array_keys(validate_abo(['category' => 'x'] + $input)[1]), 'unbekannte Kategorie');
same(['new_price_from'], array_keys(validate_abo(['new_price' => '12'] + $input)[1]), 'neuer Preis braucht ein Datum');
same(['new_price'], array_keys(validate_abo(['new_price_from' => '2026-06-01'] + $input)[1]), 'Datum braucht einen neuen Preis');
$trialInput = ['contract' => 'trial', 'term_end' => '2026-05-01', 'trial_notice' => '1'] + $input;
same([], validate_abo($trialInput)[1], 'gültiges Probeabo');
same(['first_payment'], array_keys(validate_abo(['term_end' => '2026-05-02'] + $trialInput)[1]), 'keine Zahlung vor Ende der Probezeit');
