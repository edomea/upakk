# Funzioni comuni per i workflow cPanel del TPS (si include con: . scripts/cpanel-lib.sh).
# Richiede CPANEL_HOST, CPANEL_USER, CPANEL_TOKEN. Nessun segreto nei log: host e home vengono mascherati.
CPANEL_HOST=$(printf '%s' "$CPANEL_HOST" | tr -d '[:space:]' | sed -E 's#^[a-zA-Z]+://##; s#[/?].*$##; s#:[0-9]+$##')
echo "::add-mask::$CPANEL_HOST"
CP_BASE="https://$CPANEL_HOST:2083"
CP_AUTH="Authorization: cpanel $CPANEL_USER:$CPANEL_TOKEN"
uapi() {
  local fn="$1"; shift
  local args=(); for a in "$@"; do args+=(--data-urlencode "$a"); done
  local out; out=$(curl -sS --max-time 180 -H "$CP_AUTH" "$CP_BASE/execute/$fn" "${args[@]}") || { echo "::error::$fn: errore di rete" >&2; return 1; }
  if [ "$(jq -r '.status' <<<"$out")" != "1" ]; then echo "::error::$fn: $(jq -c '.errors' <<<"$out")" >&2; return 1; fi
  printf '%s' "$out"
}
api2() {
  local mod="$1" fn="$2"; shift 2
  local args=(--data-urlencode "cpanel_jsonapi_user=$CPANEL_USER" --data-urlencode "cpanel_jsonapi_apiversion=2" --data-urlencode "cpanel_jsonapi_module=$mod" --data-urlencode "cpanel_jsonapi_func=$fn")
  for a in "$@"; do args+=(--data-urlencode "$a"); done
  local out; out=$(curl -sS --max-time 120 -H "$CP_AUTH" "$CP_BASE/json-api/cpanel" "${args[@]}") || { echo "::error::$mod::$fn: errore di rete" >&2; return 1; }
  local err; err=$(jq -r '.cpanelresult.error // empty' <<<"$out")
  local res; res=$(jq -r '.cpanelresult.data[0].result // .cpanelresult.data[0].status // 1' <<<"$out")
  if [ -n "$err" ] || [ "$res" = "0" ]; then echo "::error::$mod::$fn: ${err:-$(jq -r '.cpanelresult.data[0].reason // .cpanelresult.data[0].statusmsg' <<<"$out")}" >&2; return 1; fi
  printf '%s' "$out"
}
chmod_path() { api2 Fileman fileop "op=chmod" "sourcefiles=$1" "metadata=$2" >/dev/null; }
file_exists() { uapi Fileman/list_files "dir=$1" 2>/dev/null | jq -e --arg f "$2" '.data[] | select(.file==$f)' >/dev/null; }
php_quote() { printf "'%s'" "$(printf '%s' "$1" | sed "s/\\\\/\\\\\\\\/g; s/'/\\\\'/g")"; }
cp_home() { uapi Variables/get_user_information | jq -r '.data.home'; }
