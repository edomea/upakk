#!/usr/bin/env bash
# Rimuove dal cron di cPanel tutte le righe il cui comando contiene <testo> e verifica che non ci siano più.
#   scripts/cpanel-cron-remove.sh "<testo>"
# Richiede CPANEL_HOST, CPANEL_USER, CPANEL_TOKEN. Stampa quante righe ha rimosso; esce con 1 se ne restano.
set -euo pipefail
needle="$1"
CPANEL_HOST=$(printf '%s' "$CPANEL_HOST" | tr -d '[:space:]' | sed -E 's#^[a-zA-Z]+://##; s#[/?].*$##; s#:[0-9]+$##')
echo "::add-mask::$CPANEL_HOST"
AUTH="Authorization: cpanel $CPANEL_USER:$CPANEL_TOKEN"
cron() { local fn="$1"; shift; local args=(--data-urlencode "cpanel_jsonapi_user=$CPANEL_USER" --data-urlencode cpanel_jsonapi_apiversion=2 --data-urlencode cpanel_jsonapi_module=Cron --data-urlencode "cpanel_jsonapi_func=$fn")
  for a in "$@"; do args+=(--data-urlencode "$a"); done; curl -sS --max-time 120 -H "$AUTH" "https://$CPANEL_HOST:2083/json-api/cpanel" "${args[@]}"; }
matches() { cron listcron | jq -c --arg n "$needle" '[.cpanelresult.data[]? | select((.command // "") | contains($n)) | {linekey, count: (.count // .line)}]'; }
removed=0
for round in 1 2 3 4 5; do
  m=$(matches); n=$(jq 'length' <<<"$m"); [ "$n" -eq 0 ] && break
  # una riga per giro: dopo ogni rimozione i numeri di riga cambiano
  k=$(jq -r '.[0].linekey // empty' <<<"$m"); c=$(jq -r '.[0].count // empty' <<<"$m")
  before=$n
  [ -n "$k" ] && cron remove_line "linekey=$k" >/dev/null || true
  n=$(jq 'length' <<<"$(matches)")
  if [ "$n" -ge "$before" ] && [ -n "$c" ]; then cron remove_line "line=$c" >/dev/null || true; n=$(jq 'length' <<<"$(matches)"); fi
  [ "$n" -lt "$before" ] && removed=$((removed + before - n))
done
left=$(jq 'length' <<<"$(matches)")
echo "Righe cron rimosse: $removed · rimaste: $left"
[ "$left" -eq 0 ]
