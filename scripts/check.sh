#!/usr/bin/env bash
# Alle automatischen Prüfungen; läuft lokal und in GitHub Actions.
set -euo pipefail
cd "$(dirname "$0")/.."

echo "== Version und Changelog"
php scripts/release-info.php check

echo "== PHP-Syntax"
find . -name '*.php' -not -path './.git/*' -not -path '*/vendor/*' -print0 | xargs -0 -r -n1 php -l

echo "== Shell-Syntax"
for f in scripts/*.sh; do bash -n "$f"; done

echo "== Tests"
for t in tests/*_test.php; do
  echo "$t"
  php -d display_errors=stderr "$t"
done

echo "Alle Prüfungen bestanden."
