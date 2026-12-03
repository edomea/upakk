#!/usr/bin/env node
// TPS Content Editor — converte i contenuti Markdown nel formato di scambio "tps-content-export" (versione 1).
//   node scripts/content-export-md.mjs [--out content-export.json]
// Lo stesso formato è prodotto dall'export del plugin (backend) ed è letto dal loader del tema
// (@edomea/tps-theme/lib/content-source) quando TPS_CONTENT_SOURCE=export. Serve a:
//  - importare i contenuti di oggi nel database del plugin (import idempotente);
//  - provare che una build dall'export produce pagine identiche a quella dai Markdown (scripts/html-identity.mjs).
// Regole: id calcolato come il loader glob di Astro (segmenti del percorso con github-slugger), corpo = testo dopo il
// frontmatter senza spazi iniziali/finali (come Astro), date a mezzanotte UTC scritte come AAAA-MM-GG, il resto invariato.
// Ordine deterministico (per id); checksum SHA-256 della forma canonica (chiavi ordinate) di "collections".
// Ogni contenuto (non le traduzioni) porta source_hash = SHA-256 del file Markdown originale, la stessa impronta che le
// traduzioni hanno in data.source_hash (scripts/i18n.mjs): così il database sa quali traduzioni sono aggiornate.
import { readFileSync, writeFileSync, readdirSync, statSync, existsSync } from 'node:fs';
import { join, relative, sep, extname } from 'node:path';
import { createHash } from 'node:crypto';
import { parseFrontmatter } from '@astrojs/markdown-remark';
import { slug as githubSlug } from 'github-slugger';

/** Collezioni gestite dal TPS Content Editor (le campagne restano Markdown nel progetto e-commerce). */
export const MANAGED = ['blog', 'calabria', 'dispensa', 'pages', 'ricette'];
/** Tipi di traduzione gestiti: le traduzioni delle campagne restano Markdown. */
export const MANAGED_TRANSLATIONS = MANAGED;
export const FORMAT = 'tps-content-export';
export const FORMAT_VERSION = 1;

const walk = (d) => readdirSync(d).sort().flatMap((n) => { const p = join(d, n); return statSync(p).isDirectory() ? walk(p) : [p]; });

/** Id di Astro (glob loader, generateIdDefault): slug di ogni segment del percorso, "/index" finale rimosso. */
export function astroId(rel, data) {
  if (typeof data.slug === 'string' && data.slug) return data.slug;
  const noExt = rel.slice(0, rel.length - extname(rel).length);
  return noExt.split('/').map((s) => githubSlug(s)).join('/').replace(/\/index$/, '');
}

/** Valori YAML → JSON: le date di solo giorno restano AAAA-MM-GG, le altre in ISO; il resto invariato. */
export function plain(v) {
  if (v instanceof Date) {
    const iso = v.toISOString();
    return iso.endsWith('T00:00:00.000Z') ? iso.slice(0, 10) : iso;
  }
  if (Array.isArray(v)) return v.map(plain);
  if (v && typeof v === 'object') return Object.fromEntries(Object.entries(v).map(([k, x]) => [k, plain(x)]));
  return v;
}

/** Forma canonica: chiavi degli oggetti ordinate, liste nell'ordine dato (uguale a quella del plugin PHP). */
export function canonical(v) {
  if (Array.isArray(v)) return `[${v.map(canonical).join(',')}]`;
  if (v && typeof v === 'object') return `{${Object.keys(v).sort().map((k) => `${JSON.stringify(k)}:${canonical(v[k])}`).join(',')}}`;
  return JSON.stringify(v);
}

export function readCollection(root, name, filter = () => true, withSourceHash = false) {
  const base = join(root, 'src/content', name);
  if (!existsSync(base)) return [];
  return walk(base).filter((f) => f.endsWith('.md')).map((f) => {
    const rel = relative(base, f).split(sep).join('/');
    const raw = readFileSync(f, 'utf8');
    const parsed = parseFrontmatter(raw, { frontmatter: 'empty-with-spaces' });
    const data = plain(parsed.frontmatter);
    const entry = { id: astroId(rel, data), data, body: parsed.content.trim() };
    if (withSourceHash) entry.source_hash = createHash('sha256').update(raw).digest('hex');
    return entry;
  }).filter(filter).sort((a, b) => (a.id < b.id ? -1 : a.id > b.id ? 1 : 0));
}

export function exportFromMarkdown(root = process.cwd()) {
  const collections = {};
  for (const name of MANAGED) collections[name] = readCollection(root, name, () => true, true);
  collections.translations = readCollection(root, 'translations', (e) => MANAGED_TRANSLATIONS.includes(e.data.kind));
  const checksum = createHash('sha256').update(canonical(collections)).digest('hex');
  return { format: FORMAT, version: FORMAT_VERSION, source: 'markdown', collections, checksum };
}

if (import.meta.url === `file://${process.argv[1]}`) {
  const i = process.argv.indexOf('--out');
  const out = i > 0 ? process.argv[i + 1] : 'content-export.json';
  const exp = exportFromMarkdown();
  writeFileSync(out, JSON.stringify(exp, null, 1) + '\n');
  const n = Object.fromEntries(Object.entries(exp.collections).map(([k, v]) => [k, v.length]));
  console.log(`Export scritto in ${out}: ${JSON.stringify(n)} · checksum ${exp.checksum.slice(0, 12)}`);
}
