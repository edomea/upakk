#!/usr/bin/env node
// Indicizzazione protetta: ogni pagina della build di riferimento (dai Markdown) deve esistere anche nella build dal
// database del TPS Content Editor. Le pagine nuove sono ammesse; quelle cambiate vengono elencate (modifiche dell'editor).
//   node scripts/pages-kept.mjs <build di riferimento> <build dal database>
// Uscita 1 se manca anche una sola pagina senza redirect 301 (un indirizzo indicizzato sparirebbe).
import { readdirSync, statSync, existsSync, readFileSync } from 'node:fs';
import { join, relative } from 'node:path';
const [ref, db] = process.argv.slice(2);
const walk = (d) => readdirSync(d).flatMap((n) => { const p = join(d, n); return statSync(p).isDirectory() ? walk(p) : [p]; });
const pages = (d) => walk(d).filter((f) => f.endsWith('.html')).map((f) => relative(d, f)).sort();
const a = pages(ref), b = new Set(pages(db));
// pagine sparite con un redirect 301 nel .htaccess della build dal database (indirizzo cambiato, tradotto o unito): ammesse
const ht = existsSync(join(db, '.htaccess')) ? readFileSync(join(db, '.htaccess'), 'utf8') : '';
const moved = new Set([...ht.matchAll(/^RewriteRule \^([a-z0-9\/-]+?)\/\?\$ (\/\S*) \[R=301,L\]$/gm)].map((m) => `${m[1]}/index.html`));
const redirected = a.filter((p) => !b.has(p) && moved.has(p));
const missing = a.filter((p) => !b.has(p) && !moved.has(p));
const added = [...b].filter((p) => !a.includes(p));
const changed = a.filter((p) => b.has(p) && readFileSync(join(ref, p), 'utf8') !== readFileSync(join(db, p), 'utf8'));
console.log(`Pagine: ${a.length} di riferimento, ${b.size} dal database · nuove ${added.length} · cambiate ${changed.length} · con redirect 301 ${redirected.length} · mancanti ${missing.length}`);
for (const p of redirected.slice(0, 50)) console.log(`  spostata con 301: ${p}`);
for (const p of added.slice(0, 50)) console.log(`  nuova: ${p}`);
for (const p of changed.slice(0, 50)) console.log(`  cambiata: ${p}`);
for (const p of missing) console.log(`::error::Pagina sparita: ${p}`);
process.exit(missing.length ? 1 : 0);
