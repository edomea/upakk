#!/bin/sh
# Modelli delle pagine per il TPS Core (fase 2 dell'editor, docs/tps/EDITOR-FASE2.md).
# Sposta dist/_tps/modelli (build con TPS_MODELS=1) nel backend del pacchetto, mai nella parte pubblica, e scrive
# l'elenco delle pagine costruite da Astro (paths.txt: il Core non sovrascrive mai una pagina che non è di un contenuto).
# Senza modelli (progetto non ancora passato al Core) non fa nulla.
#   sh scripts/content-models.sh <dist> <backend del pacchetto>
set -eu
dist=$1; backend=$2
if [ -d "$dist/_tps/modelli" ]; then
  test -f "$dist/_tps/modelli/index.json"
  rm -rf "$backend/content-models"
  mkdir -p "$backend"
  mv "$dist/_tps/modelli" "$backend/content-models"
  (cd "$dist" && find . -name index.html ! -path './_tps/*' | sed 's#^\.##; s#index\.html$##' | LC_ALL=C sort) > "$backend/content-models/paths.txt"
  printf '# Modelli delle pagine del TPS Core: letti dal Core, mai raggiungibili dal web.\nRequire all denied\n' > "$backend/content-models/.htaccess"
  echo "Modelli del Core: $(find "$backend/content-models" -name index.html | wc -l) file, $(wc -l < "$backend/content-models/paths.txt") pagine del sito"
fi
rm -rf "$dist/_tps"
test ! -e "$dist/_tps"
