<?php
declare(strict_types=1);

require __DIR__ . '/../scripts/release-info.php';

function expect(bool $ok, string $what): void
{
    if (!$ok) {
        fwrite(STDERR, "FEHLGESCHLAGEN: $what\n");
        exit(1);
    }
}

$start = "# Changelog\n\n## Unveröffentlicht\n";
$released = "$start\n- Neu (Web): A\n\n## 0.2.0.0 – 05.01.2027\n\n- Korrigiert (Mobil): B\n\n## 0.1.0.0 – 01.01.2027\n\n- Neu (Alle): C\n";

expect(check('0.1.0.0', $start) === [], 'Startzustand ist gültig');
expect(check('0.2.0.0', $released) === [], 'Zustand nach Release ist gültig');
expect(count(check('0.1.0', $start)) === 1, 'dreistellige Version wird abgelehnt');
expect(count(check('0.3.0.0', $released)) === 1, 'Version ohne passenden Abschnitt wird abgelehnt');
expect(count(check('0.1.0.0', "# Changelog\n")) === 1, 'fehlendes "Unveröffentlicht" wird abgelehnt');
expect(count(check('0.1.0.0', "$start- Neu (Windows): X\n")) === 1, 'unbekannter Bereich wird abgelehnt');
expect(count(check('0.1.0.0', "$start- Entfernt (Web): X\n")) === 1, 'unbekanntes Präfix wird abgelehnt');
expect(count(check('0.1.0.0', "$start\n## 0.1.0.0 - 1.1.2027\n")) === 1, 'falsches Datumsformat wird abgelehnt');
expect(notes('0.2.0.0', $released) === '- Korrigiert (Mobil): B', 'nur der Text der Version wird ausgegeben');
expect(notes('0.1.0.0', $start) === null, 'ohne Abschnitt kein Text');
