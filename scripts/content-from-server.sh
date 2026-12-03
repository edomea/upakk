#!/usr/bin/env bash
# TPS Content Editor — contenuti del sito dal database di produzione, per la build.
#   scripts/content-from-server.sh <file di uscita>
# 1. export dei Markdown del commit (ponte: nuovi contenuti e aggiornamenti di quelli mai modificati nell'editor)
#    caricato nella cartella privata di produzione;
# 2. backend/tools/content-run.php sync eseguito sul server (cPanel, scripts/cpanel-run-once.sh);
# 3. download di <privato>/content-export.json, controllo di formato e checksum.
# Uscita: 0 = export scritto; 3 = plugin non pronto o non installato (si pubblica dai Markdown, con avviso); 1 = errore.
# Richiede CPANEL_HOST, CPANEL_USER, CPANEL_TOKEN (ambiente cpanel-upakk). Nessun indirizzo pubblico, nessun token in più.
set -euo pipefail
out="$1"
CPANEL_HOST=$(printf '%s' "$CPANEL_HOST" | tr -d '[:space:]' | sed -E 's#^[a-zA-Z]+://##; s#[/?].*$##; s#:[0-9]+$##')
echo "::add-mask::$CPANEL_HOST"
BASE="https://$CPANEL_HOST:2083"; AUTH="Authorization: cpanel $CPANEL_USER:$CPANEL_TOKEN"
uapi() { local fn="$1"; shift; local args=(); for a in "$@"; do args+=(--data-urlencode "$a"); done
  curl -sS --max-time 120 -H "$AUTH" "$BASE/execute/$fn" "${args[@]}"; }
home=$(uapi Variables/get_user_information | jq -r '.data.home'); echo "::add-mask::$home"
[ -n "$home" ] && [ "$home" != null ] || { echo "::error::home dell'account non disponibile"; exit 1; }
priv="$home/upakk-private/production"

node scripts/content-export-md.mjs --out /tmp/content-sync.json >/dev/null
r=$(curl -sS --max-time 120 -H "$AUTH" "$BASE/execute/Fileman/save_file_content" --data-urlencode "dir=$priv" --data-urlencode "file=content-sync.json" --data-urlencode "content@/tmp/content-sync.json")
[ "$(jq -r '.status' <<<"$r")" = 1 ] || { echo "::error::caricamento dei Markdown non riuscito: $(jq -c '.errors' <<<"$r")"; exit 1; }

rc=0; bash scripts/cpanel-run-once.sh "${CONTENT_DOCROOT:-www.upakk.com}/backend/tools/content-run.php" "upakk-private/production/content.log" sync || rc=$?
case $rc in
  0) ;;
  3|4) uapi Fileman/delete_files "files=$priv/content-sync.json" >/dev/null 2>&1 || true
       echo "::warning::TPS Content Editor non pronto sul server (plugin spento, database da aggiornare o primo rilascio): pubblico dai Markdown."; exit 3;;
  *) echo "::error::Contenuti dal database non disponibili: pubblicazione annullata."; exit 1;;
esac

uapi Fileman/get_file_content "dir=$priv" "file=content-export.json" | jq -er '.data.content' > "$out"
node -e '
const fs = require("fs"); const { createHash } = require("crypto");
const e = JSON.parse(fs.readFileSync(process.argv[1], "utf8"));
const canonical = (v) => Array.isArray(v) ? `[${v.map(canonical).join(",")}]` : v && typeof v === "object" ? `{${Object.keys(v).sort().map((k) => `${JSON.stringify(k)}:${canonical(v[k])}`).join(",")}}` : JSON.stringify(v);
if (e.format !== "tps-content-export" || e.version !== 1) throw new Error("formato non valido");
if (createHash("sha256").update(canonical(e.collections)).digest("hex") !== e.checksum) throw new Error("checksum non valido");
console.log("Contenuti dal database: " + JSON.stringify(Object.fromEntries(Object.entries(e.collections).map(([k, v]) => [k, v.length]))) + " · checksum " + e.checksum.slice(0, 12));
' "$out"
