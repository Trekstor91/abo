<?php
// Fachlogik ohne Datenbank und Ausgabe: Beträge, Zahlungstermine, Kündigungsfristen.
declare(strict_types=1);

const CATEGORIES = [
    'streaming' => 'Streaming und Musik',
    'software' => 'Software und Cloud',
    'telefon' => 'Handy und Internet',
    'wohnen' => 'Wohnen und Energie',
    'versicherung' => 'Versicherungen',
    'sport' => 'Sport und Gesundheit',
    'medien' => 'Zeitung und Medien',
    'verein' => 'Mitgliedschaften',
    'sonstiges' => 'Sonstiges',
];

const PAYMENT_METHODS = [
    'lastschrift' => 'Lastschrift',
    'karte' => 'Kreditkarte',
    'paypal' => 'PayPal',
    'ueberweisung' => 'Überweisung',
    'appstore' => 'App Store oder Google Play',
    'sonstiges' => 'Sonstige',
];

// Schlüssel: Einheit (w = Wochen, m = Monate) und Anzahl
const INTERVALS = [
    'w1' => 'jede Woche',
    'w4' => 'alle 4 Wochen',
    'm1' => 'jeden Monat',
    'm2' => 'alle 2 Monate',
    'm3' => 'alle 3 Monate',
    'm6' => 'alle 6 Monate',
    'm12' => 'jedes Jahr',
    'm24' => 'alle 2 Jahre',
];

const RENEWALS = [
    0 => 'endet automatisch',
    1 => 'um 1 Monat',
    3 => 'um 3 Monate',
    6 => 'um 6 Monate',
    12 => 'um 1 Jahr',
    24 => 'um 2 Jahre',
];

const NOTICE_UNITS = ['day' => 'Tage', 'week' => 'Wochen', 'month' => 'Monate'];

/** Liest einen Eurobetrag wie "12,99", "12.99" oder "1.234,50" als Cent; null bei ungültiger Eingabe. */
function parse_price(string $input): ?int
{
    $s = preg_replace('/[\s€]|\x{00A0}/u', '', $input) ?? '';
    if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/D', $s)) {
        $s = str_replace('.', '', $s);
    } elseif (!preg_match('/^\d{1,6}([.,]\d{1,2})?$/D', $s)) {
        return null;
    }
    [$euro, $cent] = explode('.', str_replace(',', '.', $s)) + [1 => ''];
    $cents = (int) $euro * 100 + (int) str_pad($cent, 2, '0');
    return $cents > 0 && $cents <= 9999999 ? $cents : null;
}

function euro(int $cents): string
{
    return number_format($cents / 100, 2, ',', '.') . "\u{00A0}€";
}

/** Preis je Abbuchung an einem Tag, mit Preisänderung ab deren Stichtag. */
function price_on(array $abo, DateTimeImmutable $date): int
{
    return $abo['new_price_from'] !== null && $abo['new_price_from'] <= $date->format('Y-m-d')
        ? $abo['new_price_cents'] : $abo['price_cents'];
}

/** Preiserhöhung im Zeitraum (beide Tage eingeschlossen); Senkungen zählen nicht. */
function price_rises(array $abo, DateTimeImmutable $from, DateTimeImmutable $to): bool
{
    return $abo['new_price_from'] !== null && $abo['new_price_cents'] > $abo['price_cents']
        && $abo['new_price_from'] >= $from->format('Y-m-d') && $abo['new_price_from'] <= $to->format('Y-m-d');
}

/** Mehrkosten im Jahr durch die Preisänderung */
function yearly_increase(array $abo): int
{
    $from = new DateTimeImmutable($abo['new_price_from']);
    return yearly_cents($abo, $from) - yearly_cents($abo, $from->modify('-1 day'));
}

/**
 * Das Formular zeigt nach dem Stichtag nur noch den neuen Preis. Bleibt er beim Speichern gleich,
 * wird die vergangene Preisänderung hier wieder eingesetzt, damit der Hinweis darauf erhalten bleibt.
 */
function keep_price_change(array $old, array $data, DateTimeImmutable $today): array
{
    $past = $old['new_price_from'] !== null && $old['new_price_from'] <= $today->format('Y-m-d');
    if ($past && $data['new_price_from'] === null && $data['price_cents'] === $old['new_price_cents']) {
        foreach (['price_cents', 'new_price_cents', 'new_price_from'] as $field) {
            $data[$field] = $old[$field];
        }
    }
    return $data;
}

function yearly_cents(array $abo, DateTimeImmutable $on): int
{
    $perYear = $abo['billing_interval'][0] === 'w' ? 52 : 12;
    return (int) round(price_on($abo, $on) * $perYear / (int) substr($abo['billing_interval'], 1));
}

function monthly_cents(array $abo, DateTimeImmutable $on): int
{
    $perYear = $abo['billing_interval'][0] === 'w' ? 52 : 12;
    return (int) round(price_on($abo, $on) * $perYear / (int) substr($abo['billing_interval'], 1) / 12);
}

/** Monate addieren; fehlt der Tag im Zielmonat, gilt dessen letzter Tag (31.01. + 1 Monat = 28./29.02.). */
function add_months(DateTimeImmutable $date, int $months): DateTimeImmutable
{
    $first = $date->modify('first day of this month')->modify(sprintf('%+d months', $months));
    $day = min((int) $date->format('j'), (int) $first->format('t'));
    return $first->setDate((int) $first->format('Y'), (int) $first->format('n'), $day);
}

/** Endet der Vertrag endgültig (gekündigt oder ohne Verlängerung), das Enddatum, sonst null. */
function final_end(array $abo): ?DateTimeImmutable
{
    $ends = $abo['contract'] === 'cancelled' || ($abo['contract'] === 'fixed' && (int) $abo['renew_months'] === 0);
    return $ends ? new DateTimeImmutable($abo['term_end']) : null;
}

function is_active(array $abo, DateTimeImmutable $today): bool
{
    $end = final_end($abo);
    return $end === null || $end >= $today;
}

/**
 * Abbuchungen je Monat, beginnend mit dem laufenden.
 *
 * @return array<string, int> Monat (Y-m) => Summe
 */
function payments_per_month(array $abos, DateTimeImmutable $today): array
{
    $start = $today->modify('first day of this month');
    $months = [];
    for ($i = 0; $i < 12; $i++) {
        $months[$start->modify("+$i months")->format('Y-m')] = 0;
    }
    foreach ($abos as $abo) {
        foreach (payments($abo, $start, $start->modify('+12 months -1 day')) as $date) {
            $months[$date->format('Y-m')] += price_on($abo, $date);
        }
    }
    return $months;
}

/** Läuft die Probezeit noch? Bis dahin zählt das Abo nicht zu den Kosten. */
function in_trial(array $abo, DateTimeImmutable $today): bool
{
    return $abo['contract'] === 'trial' && new DateTimeImmutable($abo['term_end']) >= $today;
}

/**
 * Zahlungstermine von $from bis $to (beide eingeschlossen). Am Tag des endgültigen Vertragsendes
 * wird nichts mehr abgebucht, das wäre schon die nächste Laufzeit.
 *
 * @return list<DateTimeImmutable>
 */
function payments(array $abo, DateTimeImmutable $from, DateTimeImmutable $to): array
{
    $start = new DateTimeImmutable($abo['first_payment']);
    $end = final_end($abo);
    $weeks = $abo['billing_interval'][0] === 'w';
    $step = (int) substr($abo['billing_interval'], 1);
    $dates = [];
    for ($i = 0;; $i++) {
        $date = $weeks ? $start->modify('+' . $i * $step * 7 . ' days') : add_months($start, $i * $step);
        if ($date > $to || ($end !== null && $date >= $end)) {
            return $dates;
        }
        if ($date >= $from) {
            $dates[] = $date;
        }
    }
}

/**
 * Nächste einhaltbare Kündigungsfrist: vor einer Verlängerung oder vor dem Ende der Probezeit.
 *
 * @return array{deadline: DateTimeImmutable, end: DateTimeImmutable}|null
 */
function next_deadline(array $abo, DateTimeImmutable $today): ?array
{
    $renew = (int) $abo['renew_months'];
    $trial = $abo['contract'] === 'trial';
    if (!$trial && ($abo['contract'] !== 'fixed' || $renew === 0)) {
        return null;
    }
    $termEnd = new DateTimeImmutable($abo['term_end']);
    $count = (int) $abo['notice_count'];
    for ($i = 0;; $i++) {
        $end = add_months($termEnd, $i * $renew);
        $deadline = match ($abo['notice_unit']) {
            'day' => $end->modify("-$count days"),
            'week' => $end->modify("-$count weeks"),
            'month' => add_months($end, -$count),
        };
        if ($deadline >= $today) {
            return ['deadline' => $deadline, 'end' => $end];
        }
        if ($trial) {
            return null; // eine Probezeit wiederholt sich nicht
        }
    }
}

/** Was passiert, wenn man die Frist verstreichen lässt */
function deadline_consequence(array $abo, DateTimeImmutable $end): string
{
    if ($abo['contract'] === 'trial') {
        $first = new DateTimeImmutable($abo['first_payment']);
        return 'sonst kostet es ' . euro(price_on($abo, $first)) . ' ' . INTERVALS[$abo['billing_interval']] . ' ab ' . $first->format('d.m.Y');
    }
    return 'sonst verlängert sich der Vertrag am ' . $end->format('d.m.Y');
}

/** "heute", "morgen" oder "in 5 Tagen" */
function in_days(DateTimeImmutable $date, DateTimeImmutable $today): string
{
    $days = (int) $today->diff($date)->format('%r%a');
    return match ($days) {
        0 => 'heute',
        1 => 'morgen',
        default => "in $days Tagen",
    };
}

function parse_date(string $input): ?string
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $input);
    return $date && $date->format('Y-m-d') === $input && $date->format('Y') >= 2000 && $date->format('Y') <= 2100
        ? $input : null;
}

/**
 * Prüft die Formulareingaben.
 *
 * @return array{0: array<string, mixed>, 1: array<string, string>} Datenbankfelder und Fehler je Feld
 */
function validate_abo(array $in): array
{
    $get = static fn (string $key): string => is_string($in[$key] ?? null) ? trim($in[$key]) : '';
    $errors = [];
    $abo = [
        'name' => $get('name'),
        'person' => $get('person'),
        'category' => $get('category'),
        'payment_method' => $get('payment_method'),
        'price_cents' => parse_price($get('price')),
        'new_price_cents' => null,
        'new_price_from' => null,
        'billing_interval' => $get('billing_interval'),
        'first_payment' => parse_date($get('first_payment')),
        'contract' => $get('contract'),
        'term_end' => null,
        'renew_months' => 0,
        'notice_count' => 0,
        'notice_unit' => 'month',
        'note' => $get('note'),
    ];
    if ($abo['name'] === '' || mb_strlen($abo['name']) > 100) {
        $errors['name'] = 'Gib einen Namen mit höchstens 100 Zeichen ein.';
    }
    if (mb_strlen($abo['person']) > 50) {
        $errors['person'] = 'Der Name darf höchstens 50 Zeichen lang sein.';
    }
    if ($abo['price_cents'] === null) {
        $errors['price'] = 'Gib einen Betrag zwischen 0,01 und 99.999,99 ein, zum Beispiel 12,99.';
    }
    if ($abo['first_payment'] === null) {
        $errors['first_payment'] = 'Wähle ein Datum.';
    }
    if (mb_strlen($abo['note']) > 500) {
        $errors['note'] = 'Die Notiz darf höchstens 500 Zeichen lang sein.';
    }
    $choices = ['category' => CATEGORIES, 'payment_method' => PAYMENT_METHODS, 'billing_interval' => INTERVALS,
        'contract' => ['open' => 1, 'fixed' => 1, 'trial' => 1, 'cancelled' => 1]];
    foreach ($choices as $field => $options) {
        if (!isset($options[$abo[$field]])) {
            $errors[$field] = 'Wähle einen Eintrag aus.';
        }
    }
    if ($get('new_price') !== '' || $get('new_price_from') !== '') {
        $abo['new_price_cents'] = parse_price($get('new_price'));
        $abo['new_price_from'] = parse_date($get('new_price_from'));
        if ($abo['new_price_cents'] === null) {
            $errors['new_price'] = 'Gib den neuen Preis ein, zum Beispiel 14,99.';
        }
        if ($abo['new_price_from'] === null) {
            $errors['new_price_from'] = 'Wähle den Tag, ab dem der neue Preis gilt.';
        }
    }
    if (in_array($abo['contract'], ['fixed', 'trial', 'cancelled'], true)) {
        $abo['term_end'] = parse_date($get('term_end'));
        if ($abo['term_end'] === null) {
            $errors['term_end'] = 'Wähle ein Datum.';
        }
    }
    if ($abo['contract'] === 'trial') {
        if (!preg_match('/^\d{1,2}$/D', $get('trial_notice'))) {
            $errors['trial_notice'] = 'Gib eine Zahl von 0 bis 99 ein.';
        } else {
            $abo['notice_count'] = (int) $get('trial_notice');
            $abo['notice_unit'] = 'day';
        }
        if ($abo['term_end'] !== null && $abo['first_payment'] !== null && $abo['first_payment'] < $abo['term_end']) {
            $errors['first_payment'] = 'Die erste Zahlung kann nicht vor dem Ende der Probezeit liegen.';
        }
    }
    if ($abo['contract'] === 'fixed') {
        $renew = $get('renew_months');
        $count = $get('notice_count');
        if (!ctype_digit($renew) || !isset(RENEWALS[(int) $renew])) {
            $errors['renew_months'] = 'Wähle einen Eintrag aus.';
        } else {
            $abo['renew_months'] = (int) $renew;
        }
        if (!preg_match('/^\d{1,2}$/D', $count) || !isset(NOTICE_UNITS[$get('notice_unit')])) {
            $errors['notice_count'] = 'Gib eine Zahl von 0 bis 99 ein.';
        } else {
            $abo['notice_count'] = (int) $count;
            $abo['notice_unit'] = $get('notice_unit');
        }
    }
    return [$abo, $errors];
}
