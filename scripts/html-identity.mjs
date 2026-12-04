#!/usr/bin/env node
// Prova "HTML identico": confronta due build del sito (cartelle dist) pagina per pagina.
//   node scripts/html-identity.mjs <dist-riferimento> <dist-nuova>
// Normalizza solo ciò che Astro genera dal percorso dei file sorgente e che non cambia la pagina:
//  - identificatori di stile scoped (data-astro-cid-xxxxxxxx, astro-xxxxxxxx) → rinumerati per ordine di comparsa;
//  - nomi con hash dei file in /_astro/ → sostituiti dall'impronta del loro contenuto normalizzato.
// Tutto il resto (testi, markup, attributi, CSS, JSON-LD, sitemap, robots) deve coincidere byte per byte.
// Uscita 0 = identico; 1 = differenze (elencate con le prime righe diverse).
import { readFileSync, readdirSync, statSync } from 'node:fs';
import { join, relative, extname } from 'node:path';
import { createHash } from 'node:crypto';

const [refDir, newDir] = process.argv.slice(2);
if (!refDir || !newDir) { console.error('uso: html-identity.mjs <dist-riferimento> <dist-nuova>'); process.exit(64); }

const TEXT = new Set(['.html', '.xml', '.txt', '.json', '.css', '.js', '.svg', '.webmanifest', '.php']);
const walk = (d) => readdirSync(d).flatMap((n) => { const p = join(d, n); return statSync(p).isDirectory() ? walk(p) : [p]; });

function normalizeCids(text) {
  const map = new Map();
  const id = (h) => { if (!map.has(h)) map.set(h, `cid${map.size + 1}`); return map.get(h); };
  return text
    .replace(/data-astro-cid-([a-z0-9]+)/g, (_, h) => `data-astro-cid-${id(h)}`)
    .replace(/\bastro-([a-z0-9]{8})\b/g, (_, h) => `astro-${id(h)}`);
}

function load(dir) {
  // tps-redirects.json: elenco dei 301 per la pubblicazione (scripts/redirects-htaccess.mjs), mai pubblicato sul sito
  const files = walk(dir).map((p) => relative(dir, p).split('\\').join('/')).filter((f) => f !== 'tps-redirects.json');
  const assets = new Map(); // nome originale in /_astro/ → impronta del contenuto normalizzato
  for (const f of files.filter((f) => f.startsWith('_astro/'))) {
    const buf = readFileSync(join(dir, f));
    const norm = TEXT.has(extname(f)) ? Buffer.from(normalizeCids(buf.toString('utf8'))) : buf;
    assets.set(f, `_astro/@${createHash('sha256').update(norm).digest('hex').slice(0, 16)}${extname(f)}`);
  }
  const out = new Map();
  for (const f of files) {
    const key = assets.get(f) ?? f;
    const buf = readFileSync(join(dir, f));
    if (!TEXT.has(extname(f))) { out.set(key, createHash('sha256').update(buf).digest('hex')); continue; }
    let t = normalizeCids(buf.toString('utf8'));
    for (const [from, to] of assets) t = t.split(from).join(to);
    out.set(key, t);
  }
  return out;
}

const a = load(refDir), b = load(newDir);
const problems = [];
for (const k of a.keys()) if (!b.has(k)) problems.push(`manca nella nuova build: ${k}`);
for (const k of b.keys()) if (!a.has(k)) problems.push(`in più nella nuova build: ${k}`);
for (const [k, v] of a) {
  if (!b.has(k) || b.get(k) === v) continue;
  const x = String(v), y = String(b.get(k));
  let i = 0; while (i < x.length && x[i] === y[i]) i++;
  problems.push(`diverso: ${k}\n    riferimento: …${x.slice(Math.max(0, i - 60), i + 100).replace(/\n/g, '⏎')}\n    nuova:       …${y.slice(Math.max(0, i - 60), i + 100).replace(/\n/g, '⏎')}`);
}
if (problems.length) {
  console.log(`HTML NON identico: ${problems.length} differenze`);
  for (const p of problems.slice(0, 30)) console.log('  ' + p);
  process.exit(1);
}
console.log(`HTML identico: ${a.size} file confrontati (identificatori di stile e nomi degli asset normalizzati)`);
