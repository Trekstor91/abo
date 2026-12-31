# Arbeitsregeln

Web-App mit PHP 8.3 (Version des Zielservers), HTML, CSS und MySQL. Keine Desktop- oder iOS-Apps.
Alles, was auf den Webserver gehört, liegt in `app/`; nur dieser Ordner wird hochgeladen.

## 1. Versionierung

- Versionsnummer im Format X.X.X.X im Feld `version` von `version.json`, Start 0.1.0.0.
- Erhöhen: 1. Stelle nur auf ausdrückliche Anweisung; 2. Stelle = neue Funktionen; 3. = kleine Änderungen;
  4. = Korrekturen. Die Nummer wird erst beim Release erhöht.

## 2. Changelog

- `CHANGELOG.md` mit Abschnitt `## Unveröffentlicht` ganz oben.
- Jede Änderung: ein kurzer Eintrag mit Präfix `Neu`, `Geändert` oder `Korrigiert` und Bereich in Klammern,
  z. B. `- Korrigiert (Mobil): …`.

| Bereich | Was |
|---|---|
| Mobil | nur Smartphone-Ansicht/-Funktionen, PWA, Service Worker, Web-Push |
| Web | nur Web-App im Desktop-Browser |
| Server | nur Server-Code |
| Alle | gemeinsame Oberfläche oder Logik |

Maßgeblich ist das geänderte Verhalten, nicht die angefasste Datei. Im Zweifel nachfragen.

## 3. Prüfungen vor jeder Abgabe

1. `scripts/check.sh` – Version und Changelog, PHP-Syntax, Shell-Syntax, alle `tests/*_test.php`.
2. Bei Änderungen an der Oberfläche: `php -S localhost:8000 -t app` starten und die betroffenen Seiten
   mit Playwright in Desktop- und Smartphone-Breite ansehen.

Tests sind einfache PHP-Skripte, die bei einem Fehler mit Exit-Code ≠ 0 enden. Tests gegen MySQL gibt es noch
nicht; mit dem ersten Datenbank-Code ergänzen und dafür die MySQL-Version des Zielservers erfragen.

## 4. Release-Regel

Wenn der Nutzer „Release“ sagt, ohne weitere Rückfrage alles Nötige durchführen:

1. Version aus `## Unveröffentlicht` bestimmen: mindestens ein `Neu` → 2. Stelle +1 (3. und 4. auf 0);
   sonst ein `Geändert` → 3. Stelle +1 (4. auf 0); sonst nur `Korrigiert` → 4. Stelle +1.
   1. Stelle nur auf ausdrückliche Anweisung. Ohne Einträge: nachfragen.
2. `version.json` setzen, `## Unveröffentlicht` in `## X.X.X.X – TT.MM.JJJJ` umbenennen und ein neues leeres
   `## Unveröffentlicht` darüber anlegen.
3. Prüfungen ausführen – schlägt etwas fehl: abbrechen und berichten.
4. Commit „Release X.X.X.X“, Push auf den Arbeitsbranch, Pull Request nach `main` erstellen und mergen.
   Gibt es `main` noch nicht: aus dem Stand vor dem Release-Commit anlegen.
5. Release-Workflow verfolgen und melden: Ergebnis, Release-Link, ggf. fehlende Secrets.

Der Workflow löscht keine Dateien auf dem Server und ändert die Datenbank nicht. Im Release-Bericht deshalb nennen,
was von Hand nötig ist: entfernte Dateien löschen, Änderungen an der Datenbankstruktur einspielen.

## 5. GitHub-Workflows

- `ci.yml`: Prüfungen bei jedem Push außer auf `main`.
- `release.yml`: bei Push auf `main`, wenn der Tag `v<version>` fehlt und der Changelog einen Abschnitt dafür hat:
  Prüfungen, Upload von `app/` per FTP, GitHub-Release mit Changelog-Text.
- `ftp-check.yml`: FTP-Verbindungstest, von Hand zu starten.
- Benötigte Secrets stehen in den Kommentaren der Workflows. Keine Secrets ins Repository – es ist öffentlich.
  Das gilt auch für die Zugangsdaten der Datenbank.

## 6. Skills und Plugins

### Plugin „ponytail“ (Pflicht)

- Arbeitsregel „lazy senior dev“: nur so viel Code schreiben, wie die Aufgabe braucht, dabei nie an Validierung,
  Fehlerbehandlung, Sicherheit oder Barrierefreiheit sparen; erst den Code lesen und den Ablauf nachvollziehen;
  Logik mit Verzweigung, Schleife, Parser, Geldbeträgen oder Sicherheitsbezug bekommt einen kleinen Test.
- Eingetragen in `.claude/settings.json`. Falls es lokal nicht automatisch angeboten wird, zwei getrennte Eingaben:
  `/plugin marketplace add DietrichGebert/ponytail`, dann `/plugin install ponytail@ponytail`.
- Nur aus `DietrichGebert/ponytail` (GitHub) bzw. `@dietrichgebert/ponytail` (npm) installieren.
- Befehle: `/ponytail [lite|full|ultra|off]`, `/ponytail-review`, `/ponytail-audit`, `/ponytail-debt`,
  `/ponytail-gain`, `/ponytail-help`; nur Claude Code: `/ponytail band [on|off]`, `/ponytail band import`.
- Einstellungen: `ledger` (Standard an: schreibt je Aufgabe eine Zeile nach
  `~/.config/ponytail/band/<projekt>.csv`, nur lokal); `webhookUrl` leer lassen – dann verlässt nichts den Rechner.
  Keinen Webhook setzen ohne Rückfrage beim Nutzer.
- Ponytail ergänzt diese Regeln; bei Widerspruch gilt diese CLAUDE.md (z. B. Prüfungen vor Abgabe, Changelog).

### Skill „web-asset-generator“

- `.claude/skills/web-asset-generator/`: Favicons, App-Icons/PWA, Open-Graph-Bilder samt HTML-Meta-Tags.
  Quelle: `alonw0/web-asset-generator` (MIT), Commit `c6d56dc`. Braucht Python mit Pillow.

## 7. Allgemeine Arbeitsregeln

- Nur verifizierte Angaben; fehlende Werte erfragen, nichts erfinden.
- Neue Regeln, die der Nutzer festlegt, mit Datum hier festhalten.

### Festlegungen des Nutzers

- 31.12.2026: Upload per unverschlüsseltem FTP, einziges Ziel ist APP; Zielserver mit PHP 8.3.
