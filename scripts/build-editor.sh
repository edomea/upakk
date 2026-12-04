#!/bin/sh
# TPS Core, editor: copia Decap CMS (MIT, versione fissata) nella cartella dell'editor del pacchetto di rilascio.
#   sh scripts/build-editor.sh <cartella>   es. release/public/backend/editor/vendor
# Decap non sta nelle dipendenze del sito (67 MB): si installa solo qui, in una cartella temporanea.
set -eu
DECAP=3.19.0
out=${1:?cartella di destinazione}
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
( cd "$tmp" && npm init -y >/dev/null && npm install --no-audit --no-fund --silent --package-lock=false "decap-cms@$DECAP" )
dist="$tmp/node_modules/decap-cms/dist"
test -f "$dist/decap-cms.js"
mkdir -p "$out"
cp "$dist/decap-cms.js" "$out/"
cp "$dist"/*.decap-cms.js "$out/"
cp "$tmp/node_modules/decap-cms/LICENSE" "$out/LICENSE" 2>/dev/null || true
echo "$DECAP" > "$out/VERSION"
echo "Decap CMS $DECAP: $(ls "$out" | wc -l) file in $out"
