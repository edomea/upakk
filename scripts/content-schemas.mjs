#!/usr/bin/env node
// TPS Content Editor — copia gli schemi dei contenuti generati da Astro (.astro/collections/*.schema.json, dopo
// `astro sync` o `astro build`) in backend/content-schemas/, letti dal plugin per validare editor, import ed export.
//   node scripts/content-schemas.mjs          scrive i file
//   node scripts/content-schemas.mjs --check  errore se i file del repository non corrispondono al contratto attuale (CI)
// Un campo nuovo nel contratto cambia lo schema: il controllo obbliga ad aggiornare la copia nello stesso PR.
import { readFileSync, writeFileSync, mkdirSync, existsSync } from 'node:fs';
import { join } from 'node:path';
import { MANAGED } from './content-export-md.mjs';

const SRC = '.astro/collections';
const DEST = 'backend/content-schemas';
// Lingue: sorgente e lingue attive dalla configurazione unica del sito (backend/commerce/locales.json).
const loc = JSON.parse(readFileSync('backend/commerce/locales.json', 'utf8'));
const languages = { source: loc.default, targets: Object.entries(loc.locales).filter(([l, v]) => v.enabled && l !== loc.default).map(([l]) => l).sort() };
const files = {
  // Etichette dei tipi nel pannello del TPS Content Editor (sezioni Post e Pagine).
  // translated_slugs: tipi con indirizzo tradotto per lingua (src/lib/slugs.ts); le ricette tengono il nome proprio.
  // build_redirects: i 301 dei cambi di indirizzo li scrive la build (src/pages/_tps/redirects.json.ts).
  'types.json': JSON.stringify({ types: MANAGED, languages, labels: { blog: 'Racconti', calabria: 'Articoli Calabria', dispensa: 'Dispensa', pages: 'Pagine', ricette: 'Ricette' },
    translated_slugs: ['calabria', 'dispensa'], build_redirects: ['calabria', 'dispensa', 'ricette'] }, null, 2) + '\n',
  '.htaccess': '# Schemi dei contenuti letti dal TPS Content Editor: mai raggiungibili dal web.\nRequire all denied\n'
};
for (const name of [...MANAGED, 'translations']) {
  const p = join(SRC, `${name}.schema.json`);
  if (!existsSync(p)) { console.error(`Schema mancante: ${p} (eseguire prima "npx astro sync")`); process.exit(1); }
  files[`${name}.schema.json`] = JSON.stringify(JSON.parse(readFileSync(p, 'utf8')), null, 2) + '\n';
}
const check = process.argv.includes('--check');
const stale = [];
mkdirSync(DEST, { recursive: true });
for (const [name, text] of Object.entries(files)) {
  const p = join(DEST, name);
  if (check) { if (!existsSync(p) || readFileSync(p, 'utf8') !== text) stale.push(p); }
  else writeFileSync(p, text);
}
if (stale.length) { console.error(`Schemi dei contenuti non aggiornati: ${stale.join(', ')}\nEseguire: npx astro sync && node scripts/content-schemas.mjs`); process.exit(1); }
console.log(check ? 'Schemi dei contenuti aggiornati.' : `Schemi scritti in ${DEST}: ${Object.keys(files).join(', ')}`);
