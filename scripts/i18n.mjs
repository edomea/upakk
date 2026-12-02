#!/usr/bin/env node
// uPakk — traduzioni automatiche dall'italiano a EN/ES/FR/PL.
//
//   node scripts/i18n.mjs check [--strict]   report di testi mancanti o da aggiornare (--strict: exit 1 se ce ne sono)
//   node scripts/i18n.mjs translate          traduce solo ciò che manca o è cambiato (serve ANTHROPIC_API_KEY)
//   node scripts/i18n.mjs stamp              segna come aggiornate le traduzioni attuali (dopo una revisione umana)
//
// Sorgenti italiane: src/i18n/locales/it.json (interfaccia), backend/commerce/catalog.json (testi dei pacchi),
// src/content/blog/*.md e src/content/campagne/*.md (contenuti). Ogni testo tradotto memorizza l'impronta del
// testo italiano da cui deriva: se l'italiano cambia, la traduzione risulta "da aggiornare" e viene rifatta.
import { createHash } from 'node:crypto';
import { readFile, writeFile, readdir, mkdir } from 'node:fs/promises';
import { existsSync } from 'node:fs';
import { join, basename, dirname } from 'node:path';

const ROOT = new URL('..', import.meta.url).pathname;
const LOCALES = JSON.parse(await readFile(join(ROOT, 'backend/commerce/locales.json'), 'utf8'));
// Solo le lingue pubblicate: quelle nascoste (enabled: false) vengono riallineate quando si riattivano.
const TARGETS = Object.keys(LOCALES.locales).filter((l) => l !== LOCALES.default && LOCALES.locales[l].enabled !== false);
const NAMES = { en: 'English', es: 'Spanish (Spain)', fr: 'French', pl: 'Polish' };
const GLOSSARY = {
  en: 'Use "box" for "pacco". Use "InPost locker". Use "aperitivo/aperitivos".',
  es: 'Usa "paquete" para "pacco" y "locker InPost". Tutea al lector (tú).',
  fr: 'Utilise "colis" pour "pacco" et "locker InPost". Tutoie le lecteur (tu).',
  pl: 'Używaj "paczka" dla "pacco" i "Paczkomat InPost" dla "locker InPost". Zwracaj się do czytelnika na "ty".'
};
const CATALOG_FIELDS = ['name', 'short', 'items_label', 'serves', 'contents'];
const MD_FIELDS = { blog: ['title', 'description', 'social'], campagne: ['title', 'summary', 'payoff', 'cover_alt'],
  ricette: ['title', 'description', 'zona', 'stagione', 'ingredienti', 'da_casa', 'passi'],
  dispensa: ['title', 'nome', 'description', 'zona', 'conservazione'], calabria: ['title', 'description'] };
// Frontmatter con liste e oggetti (ricette): letto con js-yaml.
const parseFm = async (raw) => (await import('js-yaml')).load(raw.match(/^---\n([\s\S]*?)\n---/)[1]);
const sha = (s) => createHash('sha256').update(s).digest('hex');
const short = (v) => sha(JSON.stringify(v)).slice(0, 12);
const readJson = async (p) => JSON.parse(await readFile(join(ROOT, p), 'utf8'));
const writeJson = (p, d) => writeFile(join(ROOT, p), JSON.stringify(d, null, 2) + '\n');

// ---------- Interfaccia e catalogo: foglie "percorso → testo" ----------
function leaves(obj, prefix = '') {
  const out = {};
  for (const [k, v] of Object.entries(obj)) {
    if (k === '_meta') continue;
    const p = prefix ? `${prefix}.${k}` : k;
    if (typeof v === 'string' || (Array.isArray(v) && v.every((x) => typeof x === 'string'))) { if (v !== '' && !(Array.isArray(v) && !v.length)) out[p] = v; }
    else if (Array.isArray(v)) v.forEach((x, i) => Object.assign(out, typeof x === 'string' ? { [`${p}.${i}`]: x } : leaves(x, `${p}.${i}`)));
    else if (v && typeof v === 'object') Object.assign(out, leaves(v, p));
  }
  return out;
}
const getPath = (o, p) => p.split('.').reduce((a, k) => (a == null ? undefined : a[k]), o);
function setPath(o, p, v) {
  const ks = p.split('.'); let cur = o;
  ks.slice(0, -1).forEach((k, i) => { if (cur[k] == null) cur[k] = /^\d+$/.test(ks[i + 1]) ? [] : {}; cur = cur[k]; });
  cur[ks.at(-1)] = v;
}
const placeholders = (s) => [...String(s).matchAll(/\{(\w+)\}/g)].map((m) => m[1]).sort().join(',');

async function uiSources() {
  const it = await readJson('src/i18n/locales/it.json');
  const catalog = await readJson('backend/commerce/catalog.json');
  const src = leaves(it);
  for (const p of catalog.packs) for (const f of CATALOG_FIELDS) src[`catalog.${p.id}.${f}`] = p[f];
  return src;
}

async function uiStatus(lang) {
  const src = await uiSources();
  const tr = await readJson(`src/i18n/locales/${lang}.json`);
  const hashes = tr._meta?.source_hashes ?? {};
  const todo = {};
  for (const [p, v] of Object.entries(src)) {
    const cur = getPath(tr, p);
    const bad = cur == null || cur === '' || (Array.isArray(v) && (!Array.isArray(cur) || cur.length !== v.length)) || placeholders(cur) !== placeholders(v);
    if (bad) todo[p] = { text: v, why: 'mancante' };
    else if (hashes[p] && hashes[p] !== short(v)) todo[p] = { text: v, why: 'da aggiornare' };
  }
  return { src, tr, todo };
}

// ---------- Contenuti markdown ----------
function splitMd(raw) {
  const m = raw.match(/^---\n([\s\S]*?)\n---\n?([\s\S]*)$/);
  if (!m) throw new Error('frontmatter mancante');
  const fm = {};
  for (const line of m[1].split('\n')) {
    const r = line.match(/^([a-z_]+):\s?(.*)$/); // solo chiavi di primo livello
    if (!r) continue;
    let v = r[2].trim();
    if (/^".*"$/.test(v)) v = JSON.parse(v); else if (/^'.*'$/.test(v)) v = v.slice(1, -1).replace(/''/g, "'");
    fm[r[1]] = v;
  }
  return { fm, body: m[2].trim() };
}

async function contentStatus() {
  const items = [];
  for (const kind of ['blog', 'campagne', 'ricette', 'dispensa', 'calabria']) {
    const dir = join(ROOT, 'src/content', kind);
    if (!existsSync(dir)) continue;
    for (const f of (await readdir(dir)).filter((f) => f.endsWith('.md'))) {
      const raw = await readFile(join(dir, f), 'utf8');
      const id = basename(f, '.md');
      const hash = sha(raw);
      for (const lang of TARGETS) {
        const out = join(ROOT, 'src/content/translations', kind, lang, f);
        let why = null;
        if (!existsSync(out)) why = 'mancante';
        else if (splitMd(await readFile(out, 'utf8')).fm.source_hash !== hash) why = 'da aggiornare';
        items.push({ kind, id, lang, raw, hash, out, why });
      }
    }
  }
  return items;
}

// ---------- Traduzione via API Anthropic ----------
async function callModel(lang, payload, extra = '') {
  // Modalità di prova senza rete (I18N_FAKE=1): restituisce il testo marcato, per testare il flusso.
  if (process.env.I18N_FAKE === '1') return Object.fromEntries(Object.entries(payload).map(([k, v]) => [k, Array.isArray(v) ? v.map((x) => `[${lang}] ${x}`) : `[${lang}] ${v}`]));
  const key = process.env.ANTHROPIC_API_KEY;
  if (!key) throw new Error('ANTHROPIC_API_KEY non impostata: impossibile tradurre automaticamente.');
  const system = [
    `You translate website copy for uPakk, an Italian food-box shop (Calabrian products shipped to InPost lockers), from Italian into ${NAMES[lang]}.`,
    'Rules: keep the brand "uPakk" and the dialect phrase "u pacc" unchanged; keep place names (Cirò Marina, Calabria translated only if it has a standard exonym), product names like \'nduja, taralli; keep every {placeholder} and every HTML tag/attribute exactly; keep Markdown structure.',
    'Voice: warm, short, concrete sentences; address the reader informally; buttons start with a verb. Never add urgency, scarcity, discounts or promises that are not in the source.',
    'Legal and privacy text: translate faithfully, do not add or remove obligations, keep article numbers.',
    GLOSSARY[lang], extra,
    'Return ONLY valid JSON with exactly the same keys as the input, values translated. No comments, no code fences.'
  ].join('\n');
  const body = { model: process.env.I18N_MODEL || 'claude-sonnet-5-5', max_tokens: 16000, system, messages: [{ role: 'user', content: JSON.stringify(payload) }] };
  for (let attempt = 1; attempt <= 2; attempt++) {
    const r = await fetch('https://api.anthropic.com/v1/messages', {
      method: 'POST', headers: { 'content-type': 'application/json', 'x-api-key': key, 'anthropic-version': '2023-06-01' }, body: JSON.stringify(body)
    });
    if (!r.ok) throw new Error(`API ${r.status}: ${(await r.text()).slice(0, 300)}`);
    const text = (await r.json()).content?.map((c) => c.text ?? '').join('') ?? '';
    try {
      const out = JSON.parse(text.replace(/^```(?:json)?\s*|\s*```$/g, ''));
      const missing = Object.keys(payload).filter((k) => !(k in out));
      if (missing.length) throw new Error('chiavi mancanti: ' + missing.join(', '));
      return out;
    } catch (e) {
      if (attempt === 2) throw new Error(`Risposta non valida (${lang}): ${e.message}`);
    }
  }
}

function validateUi(src, out) {
  for (const [p, v] of Object.entries(src)) {
    const t = out[p];
    if (Array.isArray(v) ? !Array.isArray(t) || t.length !== v.length : typeof t !== 'string' || !t.trim()) throw new Error(`Traduzione non valida per ${p}`);
    if (placeholders(t) !== placeholders(v)) throw new Error(`Segnaposto alterati in ${p}`);
  }
}

// ---------- Comandi ----------
const cmd = process.argv[2] ?? 'check';
let pending = 0;

if (cmd === 'check') {
  for (const lang of TARGETS) {
    const { todo } = await uiStatus(lang);
    const n = Object.keys(todo).length; pending += n;
    console.log(`[${lang}] interfaccia e pacchi: ${n ? `${n} testi (${Object.entries(todo).slice(0, 5).map(([p, x]) => `${p} ${x.why}`).join('; ')}${n > 5 ? '; …' : ''})` : 'aggiornati'}`);
  }
  for (const it of (await contentStatus()).filter((x) => x.why)) { pending++; console.log(`[${it.lang}] ${it.kind}/${it.id}: ${it.why}`); }
  console.log(pending ? `${pending} traduzioni da fare.` : 'Traduzioni complete e aggiornate.');
  if (pending && process.argv.includes('--strict')) process.exit(1);
}

if (cmd === 'stamp') {
  const src = await uiSources();
  for (const lang of TARGETS) {
    const p = `src/i18n/locales/${lang}.json`; const tr = await readJson(p);
    tr._meta = { ...(tr._meta ?? {}), source_hashes: Object.fromEntries(Object.keys(src).filter((k) => getPath(tr, k) != null).map((k) => [k, short(src[k])])) };
    await writeJson(p, tr);
  }
  console.log('Impronte delle sorgenti registrate per', TARGETS.join(', '));
}

if (cmd === 'translate') {
  for (const lang of TARGETS) {
    const { tr, todo } = await uiStatus(lang);
    const keys = Object.keys(todo);
    if (keys.length) {
      const payload = Object.fromEntries(keys.map((k) => [k, todo[k].text]));
      const out = await callModel(lang, payload);
      validateUi(payload, out);
      const hashes = tr._meta?.source_hashes ?? {};
      for (const k of keys) { setPath(tr, k, out[k]); hashes[k] = short(payload[k]); }
      tr._meta = { ...(tr._meta ?? {}), lang, machine: true, reviewed: false, source_hashes: hashes };
      await writeJson(`src/i18n/locales/${lang}.json`, tr);
      console.log(`[${lang}] tradotti ${keys.length} testi dell'interfaccia`);
    }
  }
  for (const it of (await contentStatus()).filter((x) => x.why)) {
    const { body } = splitMd(it.raw);
    const fm = await parseFm(it.raw);
    const fields = Object.fromEntries(MD_FIELDS[it.kind].filter((f) => fm[f] != null && fm[f] !== '').map((f) => [f,
      f === 'ingredienti' ? fm[f].map(({ nome, qta }) => ({ nome, qta })) : fm[f]]));
    const out = await callModel(it.lang, { ...fields, body }, 'The "body" value is Markdown. Arrays and objects keep the same length and keys; translate quantities and units naturally (e.g. "cucchiaio" = tablespoon) without changing amounts. Internal links like /ricette/... or /dispensa/... stay unchanged.');
    const keep = (f, v) => (typeof fields[f] === 'string' ? String(v).trim() : v);
    const meta = { kind: it.kind, lang: it.lang, source: it.id, source_hash: it.hash, machine: true, reviewed: false,
      ...Object.fromEntries(Object.keys(fields).map((f) => [f, keep(f, out[f])])) };
    await mkdir(dirname(it.out), { recursive: true });
    await writeFile(it.out, `---\n${Object.entries(meta).map(([k, v]) => `${k}: ${JSON.stringify(v)}`).join('\n')}\n---\n\n${String(out.body).trim()}\n`);
    console.log(`[${it.lang}] tradotto ${it.kind}/${it.id}`);
  }
}
