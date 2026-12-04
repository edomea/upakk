// Redirect 301 dei contenuti nel .htaccess del sito costruito: legge dist/tps-redirects.json (src/pages/tps-redirects.json.ts),
// aggiunge un blocco "TPS redirect (build)" in fondo a dist/.htaccess e toglie il file JSON dal sito. I collegamenti interni
// scritti a mano nei testi verso un indirizzo vecchio puntano direttamente a quello nuovo (niente passaggio dal 301).
//   node scripts/redirects-htaccess.mjs <dist>
import { existsSync, readFileSync, writeFileSync, rmSync, appendFileSync, readdirSync, statSync } from 'node:fs';
import { join } from 'node:path';

const dist = process.argv[2] || 'dist';
const src = join(dist, 'tps-redirects.json');
if (!existsSync(src)) { console.log('redirect 301: nessun elenco'); process.exit(0); }
const list = JSON.parse(readFileSync(src, 'utf8'));
rmSync(src);
const ok = (p) => typeof p === 'string' && /^\/(?:[a-z0-9-]+\/)*$/.test(p);
const lines = list.filter((r) => ok(r.from) && ok(r.to)).map((r) => `RewriteRule ^${r.from.slice(1).replace(/\/$/, '')}/?$ ${r.to} [R=301,L]`);
const block = ['', '# BEGIN TPS redirect (build: indirizzi cambiati, tradotti o uniti; non modificare a mano)', '<IfModule mod_rewrite.c>', 'RewriteEngine On', ...lines, '</IfModule>', '# END TPS redirect (build)', ''].join('\n');
const ht = join(dist, '.htaccess');
if (existsSync(ht)) appendFileSync(ht, block); else writeFileSync(ht, block);
// collegamenti interni verso indirizzi vecchi
const map = new Map(list.filter((r) => ok(r.from) && ok(r.to)).map((r) => [r.from, r.to]));
let fixed = 0;
const walk = (d) => readdirSync(d).flatMap((n) => { const p = join(d, n); return statSync(p).isDirectory() ? walk(p) : [p]; });
if (map.size) for (const f of walk(dist).filter((f) => f.endsWith('.html'))) {
  const html = readFileSync(f, 'utf8');
  const out = html.replace(/href="(\/[a-z0-9\/-]*\/)(#[^"]*)?"/g, (m, p, h = '') => (map.has(p) ? (fixed++, `href="${map.get(p)}${h}"`) : m));
  if (out !== html) writeFileSync(f, out);
}
console.log(`redirect 301 nel .htaccess: ${lines.length} · collegamenti interni aggiornati: ${fixed}`);
