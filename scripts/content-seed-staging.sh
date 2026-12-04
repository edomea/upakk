#!/usr/bin/env bash
# Contenuti del Core — copia i contenuti di produzione nel database dello staging, per l'editor di prova.
#   scripts/content-seed-staging.sh <content-export.json di produzione>
# Carica il file in ~/upakk-private/staging/content-seed.json ed esegue sul server
# staging.upakk.com/backend/tools/content-run.php seed --env=staging (cPanel, scripts/cpanel-run-once.sh).
# Le prove fatte nell'editor dello staging vengono sovrascritte; nessun contenuto viene cancellato.
set -euo pipefail
src="$1"
CPANEL_HOST=$(printf '%s' "$CPANEL_HOST" | tr -d '[:space:]' | sed -E 's#^[a-zA-Z]+://##; s#[/?].*$##; s#:[0-9]+$##')
echo "::add-mask::$CPANEL_HOST"
BASE="https://$CPANEL_HOST:2083"; AUTH="Authorization: cpanel $CPANEL_USER:$CPANEL_TOKEN"
home=$(curl -sS --max-time 120 -H "$AUTH" "$BASE/execute/Variables/get_user_information" | jq -r '.data.home'); echo "::add-mask::$home"
[ -n "$home" ] && [ "$home" != null ] || { echo "::error::home dell'account non disponibile"; exit 1; }
r=$(curl -sS --max-time 120 -H "$AUTH" "$BASE/execute/Fileman/save_file_content" --data-urlencode "dir=$home/upakk-private/staging" --data-urlencode "file=content-seed.json" --data-urlencode "content@$src")
[ "$(jq -r '.status' <<<"$r")" = 1 ] || { echo "::error::caricamento dei contenuti non riuscito: $(jq -c '.errors' <<<"$r")"; exit 1; }
bash "$(dirname "$0")/cpanel-run-once.sh" "staging.upakk.com/backend/tools/content-run.php" "upakk-private/staging/content.log" seed --env=staging
