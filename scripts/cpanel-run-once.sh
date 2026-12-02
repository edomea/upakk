#!/usr/bin/env bash
# Esegue una volta un comando PHP sul server cPanel (cron temporaneo, poi rimosso) e ne riporta l'esito.
#   scripts/cpanel-run-once.sh <script relativo alla home> <log relativo alla home> [argomenti...]
# Lo script PHP deve stampare come ultima riga "ESITO: OK", "ESITO: NON CONFIGURATO" o "ESITO: ERRORE ...".
# Uscita: 0 = OK, 3 = NON CONFIGURATO, 1 = errore o nessun esito entro 6 minuti.
# Richiede CPANEL_HOST, CPANEL_USER, CPANEL_TOKEN. Nessun segreto passa da qui: il comando legge tutto dalla cartella privata.
set -euo pipefail
script="$1"; logrel="$2"; shift 2
CPANEL_HOST=$(printf '%s' "$CPANEL_HOST" | tr -d '[:space:]' | sed -E 's#^[a-zA-Z]+://##; s#[/?].*$##; s#:[0-9]+$##')
echo "::add-mask::$CPANEL_HOST"
BASE="https://$CPANEL_HOST:2083"; AUTH="Authorization: cpanel $CPANEL_USER:$CPANEL_TOKEN"
uapi() { local fn="$1"; shift; local args=(); for a in "$@"; do args+=(--data-urlencode "$a"); done
  curl -sS --max-time 120 -H "$AUTH" "$BASE/execute/$fn" "${args[@]}"; }
api2() { local fn="$1"; shift; local args=(--data-urlencode "cpanel_jsonapi_user=$CPANEL_USER" --data-urlencode cpanel_jsonapi_apiversion=2 --data-urlencode cpanel_jsonapi_module=Cron --data-urlencode "cpanel_jsonapi_func=$fn")
  for a in "$@"; do args+=(--data-urlencode "$a"); done; curl -sS --max-time 120 -H "$AUTH" "$BASE/json-api/cpanel" "${args[@]}"; }
home=$(uapi Variables/get_user_information | jq -r '.data.home'); echo "::add-mask::$home"
[ -n "$home" ] && [ "$home" != null ] || { echo "::error::home dell'account non disponibile"; exit 1; }
dir=$(dirname "$home/$script"); base=$(basename "$script")
uapi Fileman/list_files "dir=$dir" | jq -e --arg f "$base" '.data[]? | select(.file==$f)' >/dev/null || { echo "Script non presente sul server: $script"; exit 4; }
run=$(openssl rand -hex 8); log="$home/$logrel"
quoted=""; for a in "$@"; do quoted+=" $(printf '%q' "$a")"; done
cmd="echo RUN-$run >> $log; /opt/cpanel/ea-php84/root/usr/bin/php $home/$script$quoted >> $log 2>&1"
r=$(api2 add_line "command=$cmd" "minute=*" "hour=*" "day=*" "month=*" "weekday=*")
[ "$(jq -r '.cpanelresult.data[0].status // 0' <<<"$r")" = 1 ] || { echo "::error::Operazione programmata non creata: $(jq -c '.cpanelresult.error // .cpanelresult.data' <<<"$r")"; exit 1; }
cleanup() { bash "$(dirname "$0")/cpanel-cron-remove.sh" "RUN-$run" >/dev/null 2>&1 || echo "::warning::Operazione programmata RUN-$run non rimossa: eseguire 'cPanel - portale' → pulizia-cron"; }
trap cleanup EXIT
out=""
for i in $(seq 1 36); do
  sleep 10
  content=$(uapi Fileman/get_file_content "dir=$(dirname "$log")" "file=$(basename "$log")" | jq -r '.data.content // empty' 2>/dev/null || true)
  out=$(awk -v r="RUN-$run" '$0==r{f=1;buf="";next} f{buf=buf $0 "\n"} END{printf "%s", buf}' <<<"$content")
  if [ -n "$out" ]; then cleanup; fi   # appena partita, toglie la riga: nessuna seconda esecuzione
  grep -q '^ESITO:' <<<"$out" && break
done
cleanup; trap - EXIT
printf '%s\n' "$out"
grep -q '^ESITO: OK' <<<"$out" && exit 0
grep -q '^ESITO: NON CONFIGURATO' <<<"$out" && exit 3
[ -n "$out" ] || echo "::error::Nessun esito entro 6 minuti"
exit 1
