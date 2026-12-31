<?php
// Prüft version.json und CHANGELOG.md bzw. gibt den Changelog-Text der aktuellen Version aus.
// Aufruf: php scripts/release-info.php check | notes
declare(strict_types=1);

const VERSION = '(?:0|[1-9]\d*)(?:\.(?:0|[1-9]\d*)){3}';

/** @return array<string, list<string>> Überschrift (ohne "## ") => Zeilen des Abschnitts */
function sections(string $changelog): array
{
    $sections = [];
    $current = null;
    foreach (preg_split('/\R/', $changelog) as $line) {
        if (str_starts_with($line, '## ')) {
            $current = substr($line, 3);
            $sections[$current] = [];
        } elseif ($current !== null) {
            $sections[$current][] = $line;
        }
    }
    return $sections;
}

/** @return list<string> gefundene Fehler */
function check(string $version, string $changelog): array
{
    $errors = [];
    if (!preg_match('/^' . VERSION . '$/D', $version)) {
        $errors[] = "version.json: \"$version\" hat nicht das Format X.X.X.X";
    }
    $titles = array_map('strval', array_keys(sections($changelog)));
    if (array_shift($titles) !== 'Unveröffentlicht') {
        $errors[] = 'CHANGELOG.md: "## Unveröffentlicht" muss der oberste Abschnitt sein';
    }
    foreach ($titles as $title) {
        if (!preg_match('/^' . VERSION . ' – \d{2}\.\d{2}\.\d{4}$/Du', $title)) {
            $errors[] = "CHANGELOG.md: Überschrift \"$title\" hat nicht das Format \"X.X.X.X – TT.MM.JJJJ\"";
        }
    }
    if ($titles && !str_starts_with($titles[0], "$version ")) {
        $errors[] = "CHANGELOG.md: neuester Abschnitt \"$titles[0]\" passt nicht zu version.json ($version)";
    }
    foreach (preg_split('/\R/', $changelog) as $i => $line) {
        if (str_starts_with($line, '- ') && !preg_match('/^- (Neu|Geändert|Korrigiert) \((Mobil|Web|Server|Alle)\): \S/u', $line)) {
            $errors[] = 'CHANGELOG.md Zeile ' . ($i + 1) . ": Präfix oder Bereich ungültig: $line";
        }
    }
    return $errors;
}

/** Changelog-Text der Version oder null, wenn es keinen Abschnitt mit Einträgen gibt. */
function notes(string $version, string $changelog): ?string
{
    foreach (sections($changelog) as $title => $lines) {
        if (str_starts_with((string) $title, "$version ")) {
            return trim(implode("\n", $lines)) ?: null;
        }
    }
    return null;
}

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    $root = dirname(__DIR__);
    $json = json_decode((string) file_get_contents("$root/version.json"), true);
    $version = is_string($json['version'] ?? null) ? $json['version'] : '';
    $changelog = (string) file_get_contents("$root/CHANGELOG.md");
    switch ($argv[1] ?? '') {
        case 'check':
            $errors = check($version, $changelog);
            foreach ($errors as $error) {
                fwrite(STDERR, "FEHLER: $error\n");
            }
            exit($errors ? 1 : 0);
        case 'notes':
            $notes = notes($version, $changelog);
            if ($notes === null) {
                fwrite(STDERR, "Kein Changelog-Abschnitt mit Einträgen für $version\n");
                exit(1);
            }
            echo $notes, "\n";
            exit(0);
        default:
            fwrite(STDERR, "Aufruf: php scripts/release-info.php check | notes\n");
            exit(2);
    }
}
