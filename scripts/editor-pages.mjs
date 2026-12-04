// TPS Core, editor: indice delle pagine pubblicate per l'anteprima vera (backend/content/content-preview.php).
// Cerca nel sito costruito le pagine con data-tps-content="tipo/slug" e scrive, per tipo, slug e lingua (lang di <html>),
// il percorso della pagina. Scritto nel pacchetto di rilascio in backend/content-schemas/pages-index.json.
//   node scripts/editor-pages.mjs <dist> --out <file>
import { readdirSync, readFileSync, statSync, writeFileSync } from 'node:fs';
import { join, relative, sep } from 'node:path';

const dist = process.argv[2];
const out = process.argv[process.argv.indexOf('--out') + 1];
if (!dist || !out || process.argv.indexOf('--out') < 0) { console.error('uso: node scripts/editor-pages.mjs <dist> --out <file>'); process.exit(2); }
const walk = (d) => readdirSync(d).flatMap((n) => { const p = join(d, n); return statSync(p).isDirectory() ? (n === '_tps' || n === 'backend' ? [] : walk(p)) : [p]; });
const pages = {};
let n = 0;
for (const f of walk(dist).filter((f) => f.endsWith(`${sep}index.html`))) {
  const html = readFileSync(f, 'utf8');
  const m = html.match(/data-tps-content="([a-z][a-z0-9_-]*)\/([a-z0-9-]+)"/);
  const l = html.match(/<html[^>]*\slang="([a-z]{2})"/);
  if (!m || !l) continue;
  const path = '/' + relative(dist, f).split(sep).slice(0, -1).join('/') + (relative(dist, f).includes(sep) ? '/' : '');
  ((pages[m[1]] ??= {})[m[2]] ??= {})[l[1]] = path;
  n++;
}
writeFileSync(out, JSON.stringify({ format: 'tps-pages-index', version: 1, pages }));
console.log(`pagine per l'anteprima dell'editor: ${n} (${Object.entries(pages).map(([t, s]) => `${t} ${Object.keys(s).length}`).join(', ')})`);
