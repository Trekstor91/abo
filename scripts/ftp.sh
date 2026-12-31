#!/usr/bin/env bash
# FTP-Zugang prüfen oder den Ordner app/ hochladen. Aufruf: scripts/ftp.sh check | upload
# Umgebungsvariablen: FTP_HOST, FTP_USER, FTP_PASSWORD, FTP_DIR
set -euo pipefail
cd "$(dirname "$0")/.."

for name in FTP_HOST FTP_USER FTP_PASSWORD FTP_DIR; do
  if [ -z "${!name:-}" ]; then
    echo "FEHLER: $name ist nicht gesetzt (GitHub-Secret FTP_APP_${name#FTP_} fehlt?)" >&2
    exit 1
  fi
done

case "${1:-}" in
  check)
    command='cls -1 > /dev/null'
    ;;
  upload)
    if [ -z "$(find app -type f ! -name .gitkeep -print -quit)" ]; then
      echo "FEHLER: app/ enthält keine Dateien zum Hochladen" >&2
      exit 1
    fi
    # Bewusst ohne --delete: Dateien, die nur auf dem Server liegen (Konfiguration, Uploads), bleiben erhalten.
    command='mirror --reverse --no-perms --verbose --exclude-glob .gitkeep app .'
    ;;
  *)
    echo "Aufruf: scripts/ftp.sh check | upload" >&2
    exit 2
    ;;
esac

# Unverschlüsseltes FTP (Vorgabe des Nutzers). Für FTPS: ftp:ssl-force yes statt ftp:ssl-allow no.
# LFTP_PASSWORD hält das Passwort aus der Prozessliste heraus.
LFTP_PASSWORD="$FTP_PASSWORD" lftp -c "
set cmd:fail-exit yes
set ftp:ssl-allow no
set net:max-retries 3
set net:timeout 30
open --env-password -u \"$FTP_USER\" \"ftp://$FTP_HOST\"
cd \"$FTP_DIR\"
$command
"
echo "FTP ${1}: erfolgreich"
