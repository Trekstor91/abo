<?php
// Seitengerüst und wiederverwendete Bausteine der Oberfläche.
declare(strict_types=1);

const MONTHS = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

function h(string|int|null $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function asset(string $file): string
{
    return "assets/$file?v=" . filemtime(dirname(__DIR__) . "/assets/$file");
}

function page_start(string $title, string $active = ''): void
{
    $user = current_user();
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    $base = h(base_url());
    $nav = ['index.php' => 'Übersicht', 'kalender.php' => 'Kalender', 'kosten.php' => 'Kosten', 'konto.php' => 'Konto'];
    ?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= h($title === APP_NAME ? $title : "$title – " . APP_NAME) ?></title>
<meta name="description" content="Alle Abos, Kosten und Kündigungsfristen an einem Ort.">
<meta name="theme-color" content="#ffffff">
<meta property="og:title" content="<?= h(APP_NAME) ?>">
<meta property="og:description" content="Alle Abos, Kosten und Kündigungsfristen an einem Ort.">
<meta property="og:type" content="website">
<meta property="og:url" content="<?= $base ?>/">
<meta property="og:image" content="<?= $base ?>/assets/og-image.png">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="assets/favicon.ico" sizes="any">
<link rel="icon" href="assets/icon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="assets/apple-touch-icon.png">
<link rel="manifest" href="manifest.webmanifest">
<link rel="preload" href="assets/hanken-grotesk.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= asset('app.css') ?>">
<script src="<?= asset('app.js') ?>" defer></script>
</head>
<body>
<a class="skip" href="#inhalt">Zum Inhalt springen</a>
<header class="top">
  <a class="brand" href="index.php"><img src="assets/icon.svg" alt="" width="28" height="28"><?= h(APP_NAME) ?></a>
<?php if ($user): ?>
  <nav class="nav" aria-label="Hauptnavigation">
<?php foreach ($nav as $file => $label): ?>
    <a href="<?= $file ?>"<?= $active === $file ? ' aria-current="page"' : '' ?>><?= $label ?></a>
<?php endforeach ?>
  </nav>
  <a class="button" href="abo.php">Abo hinzufügen</a>
<?php elseif (installed()): ?>
  <a class="button quiet" href="login.php">Anmelden</a>
<?php endif ?>
</header>
<main id="inhalt">
<?php if ($flash !== null): ?>
<p class="flash" role="status"><?= h($flash) ?></p>
<?php endif;
}

function page_end(): void
{
    ?>
</main>
<?php if (installed()): ?>
<footer class="foot"><a href="impressum.php">Impressum</a><a href="datenschutz.php">Datenschutz</a></footer>
<?php endif ?>
</body>
</html>
<?php
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function error_box(?string $error): string
{
    return $error === null ? '' : '<p class="error" role="alert">' . h($error) . '</p>';
}

/** Fehlertext unter einem Feld; das Feld verweist mit aria-describedby="fehler-<name>" darauf. */
function field_error(array $errors, string $name): string
{
    return isset($errors[$name]) ? '<span class="field-error" id="fehler-' . $name . '">' . h($errors[$name]) . '</span>' : '';
}

function invalid(array $errors, string $name): string
{
    return isset($errors[$name]) ? ' aria-invalid="true" aria-describedby="fehler-' . $name . '"' : '';
}

function options(array $options, string|int $selected): string
{
    $html = '';
    foreach ($options as $value => $label) {
        $html .= '<option value="' . h($value) . '"' . ((string) $value === (string) $selected ? ' selected' : '') . '>' . h($label) . '</option>';
    }
    return $html;
}

function date_de(DateTimeImmutable $date): string
{
    return $date->format('d.m.Y');
}

/** Tag und Monat, z. B. "3. März" */
function day_de(DateTimeImmutable $date): string
{
    return $date->format('j') . ".\u{00A0}" . MONTHS[(int) $date->format('n')];
}

/** Senkrechter Balken; Höhe in Prozent als SVG-Attribut, weil die CSP style-Attribute verbietet. */
function column(float $percent): string
{
    $height = $percent > 0 ? max(6, $percent) : 0;
    return sprintf('<svg class="column" aria-hidden="true"><rect y="%.1f%%" width="100%%" height="%.1f%%" rx="3"/></svg>', 100 - $height, $height);
}

/**
 * Säulen für 12 Monate mit Beträgen in ganzen Euro.
 *
 * @param array<string, int> $months Monat (Y-m) => Cent
 */
function year_chart(array $months): string
{
    $max = max([1, ...array_values($months)]);
    $html = '<ol class="year">';
    foreach ($months as $key => $cents) {
        $name = MONTHS[(int) substr($key, 5)];
        $title = "$name " . substr($key, 0, 4);
        $html .= "<li title=\"$title: " . euro($cents) . '"><span class="value">' . number_format($cents / 100, 0, ',', '.') . '</span>'
            . column($cents / $max * 100) . "<abbr title=\"$title\">" . mb_substr($name, 0, 3) . '</abbr></li>';
    }
    return $html . '</ol>';
}
