#!/usr/bin/env bash
# Pubblica file del Lead Hunter nella cartella privata del sito (fuori da public_html) via API cPanel.
# Uso: scripts/leadhunter/cpanel-publish.sh <staging|production> <file>...
# Richiede CPANEL_HOST, CPANEL_USER, CPANEL_TOKEN (environment GitHub "cpanel-upakk"). Mai valori nei log.
set -euo pipefail
ENVIRONMENT="${1:-}"; shift || true
case "$ENVIRONMENT" in staging|production) ;; *) echo "::error::ambiente non valido: $ENVIRONMENT"; exit 2;; esac
[ "$#" -gt 0 ] || { echo "::error::nessun file da pubblicare"; exit 2; }
for v in CPANEL_HOST CPANEL_USER CPANEL_TOKEN; do [ -n "${!v:-}" ] || { echo "::warning::$v mancante: pubblicazione sul server saltata (resta l'artifact)"; exit 0; }; done
CPANEL_HOST=$(printf '%s' "$CPANEL_HOST" | tr -d '[:space:]' | sed -E 's#^[a-zA-Z]+://##; s#[/?].*$##; s#:[0-9]+$##')
echo "::add-mask::$CPANEL_HOST"
BASE="https://$CPANEL_HOST:2083"; AUTH="Authorization: cpanel $CPANEL_USER:$CPANEL_TOKEN"
uapi() {
  local fn="$1"; shift; local args=(); for a in "$@"; do args+=(--data-urlencode "$a"); done
  local out; out=$(curl -sS --max-time 120 -H "$AUTH" "$BASE/execute/$fn" "${args[@]}") || { echo "::error::$fn: errore di rete" >&2; return 1; }
  [ "$(jq -r '.status' <<<"$out")" = "1" ] || { echo "::error::$fn: $(jq -c '.errors' <<<"$out")" >&2; return 1; }
  printf '%s' "$out"
}
api2() {
  local mod="$1" fn="$2"; shift 2
  local args=(--data-urlencode "cpanel_jsonapi_user=$CPANEL_USER" --data-urlencode "cpanel_jsonapi_apiversion=2" --data-urlencode "cpanel_jsonapi_module=$mod" --data-urlencode "cpanel_jsonapi_func=$fn")
  for a in "$@"; do args+=(--data-urlencode "$a"); done
  local out; out=$(curl -sS --max-time 120 -H "$AUTH" "$BASE/json-api/cpanel" "${args[@]}") || { echo "::error::$mod::$fn: errore di rete" >&2; return 1; }
  local err; err=$(jq -r '.cpanelresult.error // empty' <<<"$out"); local res; res=$(jq -r '.cpanelresult.data[0].result // 1' <<<"$out")
  if [ -n "$err" ] || [ "$res" = "0" ]; then echo "::error::$mod::$fn: ${err:-$(jq -r '.cpanelresult.data[0].reason' <<<"$out")}" >&2; return 1; fi
}
file_exists() { uapi Fileman/list_files "dir=$1" 2>/dev/null | jq -e --arg f "$2" '.data[] | select(.file==$f)' >/dev/null; }

home=$(uapi Variables/get_user_information | jq -r '.data.home'); echo "::add-mask::$home"
envdir="$home/upakk-private/$ENVIRONMENT"
file_exists "$home/upakk-private" "$ENVIRONMENT" || { echo "::error::Cartella privata dell'ambiente $ENVIRONMENT assente: esegui prima il setup cPanel"; exit 1; }
file_exists "$envdir" leadhunter || { api2 Fileman mkdir "path=$envdir" "name=leadhunter"; echo "✓ creata cartella leadhunter"; }
api2 Fileman fileop "op=chmod" "sourcefiles=$envdir/leadhunter" "metadata=0700"
for f in "$@"; do
  name=$(basename "$f")
  [[ "$name" =~ ^(radar|results)\.json$ ]] || { echo "::error::file non ammesso: $name"; exit 2; }
  out=$(curl -sS --max-time 120 -H "$AUTH" "$BASE/execute/Fileman/save_file_content" --data-urlencode "dir=$envdir/leadhunter" --data-urlencode "file=$name" --data-urlencode "content@$f") || { echo "::error::upload $name: errore di rete"; exit 1; }
  [ "$(jq -r '.status' <<<"$out")" = "1" ] || { echo "::error::upload $name: $(jq -c '.errors' <<<"$out")"; exit 1; }
  api2 Fileman fileop "op=chmod" "sourcefiles=$envdir/leadhunter/$name" "metadata=0600"
  echo "✓ $name pubblicato in ~/upakk-private/$ENVIRONMENT/leadhunter/"
done
