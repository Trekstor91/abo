<?php
declare(strict_types=1);

require __DIR__ . '/../scripts/release-info.php';

require __DIR__ . '/lib.php';

$start = "# Changelog\n\n## Unveröffentlicht\n";
$released = "$start\n- Neu (Web): A\n\n## 0.2.0.0 – 05.01.2027\n\n- Korrigiert (Mobil): B\n\n## 0.1.0.0 – 01.01.2027\n\n- Neu (Alle): C\n";

same([], check('0.1.0.0', $start), 'Startzustand ist gültig');
same([], check('0.2.0.0', $released), 'Zustand nach Release ist gültig');
same(1, count(check('0.1.0', $start)), 'dreistellige Version wird abgelehnt');
same(1, count(check('0.3.0.0', $released)), 'Version ohne passenden Abschnitt wird abgelehnt');
same(1, count(check('0.1.0.0', "# Changelog\n")), 'fehlendes "Unveröffentlicht" wird abgelehnt');
same(1, count(check('0.1.0.0', "$start- Neu (Windows): X\n")), 'unbekannter Bereich wird abgelehnt');
same(1, count(check('0.1.0.0', "$start- Entfernt (Web): X\n")), 'unbekanntes Präfix wird abgelehnt');
same(1, count(check('0.1.0.0', "$start\n## 0.1.0.0 - 1.1.2027\n")), 'falsches Datumsformat wird abgelehnt');
same('- Korrigiert (Mobil): B', notes('0.2.0.0', $released), 'nur der Text der Version wird ausgegeben');
same(null, notes('0.1.0.0', $start), 'ohne Abschnitt kein Text');
