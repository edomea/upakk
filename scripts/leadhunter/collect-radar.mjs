#!/usr/bin/env node
// Lead Hunter — collettore del radar trend. Solo API ufficiali e feed pubblici, solo dati aggregati per tema.
// Uso: node scripts/leadhunter/collect-radar.mjs --out out/radar.json [--previous prev/radar.json] [--today 2026-11-30]
// Variabili opzionali: YOUTUBE_API_KEY, IG_USER_ID + META_ACCESS_TOKEN, LH_YOUTUBE_BUDGET (unità, default 8000).
// Nessuna fonte è obbligatoria: quelle non configurate risultano "not_configured" e il radar usa le altre.
import { readFile, writeFile, mkdir } from 'node:fs/promises';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
// LH_MODULE_DIR: solo per i test (configurazione di prova in tests/fixtures/leadhunter-module).
const MODULE = process.env.LH_MODULE_DIR || join(ROOT, 'backend', 'leadhunter');
const UA = 'uPakk-LeadHunter/0.1 (+https://github.com/edomea/upakk)';
const GRAPH = 'https://graph.facebook.com/v25.0';

const args = Object.fromEntries(process.argv.slice(2).reduce((acc, a, i, all) => (a.startsWith('--') ? [...acc, [a.slice(2), all[i + 1]]] : acc), []));
const json = async (p) => JSON.parse(await readFile(p, 'utf8'));
const day = (d) => d.toISOString().slice(0, 10);
const compact = (s) => s.replaceAll('-', '');

/** Settimana chiusa più recente (lunedì–domenica) e quella prima. */
export function periods(today) {
  const t = new Date(`${today}T00:00:00Z`);
  const dow = (t.getUTCDay() + 6) % 7; // 0 = lunedì
  const curTo = new Date(t); curTo.setUTCDate(t.getUTCDate() - dow - 1);
  const curFrom = new Date(curTo); curFrom.setUTCDate(curTo.getUTCDate() - 6);
  const prevTo = new Date(curFrom); prevTo.setUTCDate(curFrom.getUTCDate() - 1);
  const prevFrom = new Date(prevTo); prevFrom.setUTCDate(prevTo.getUTCDate() - 6);
  return { cur: { from: day(curFrom), to: day(curTo) }, prev: { from: day(prevFrom), to: day(prevTo) } };
}

async function get(url, { headers = {}, type = 'json', tries = 3 } = {}) {
  for (let i = 1; ; i++) {
    const res = await fetch(url, { headers: { 'User-Agent': UA, ...headers }, signal: AbortSignal.timeout(30000) });
    if (res.ok) return type === 'json' ? res.json() : res.text();
    if (res.status === 404) { const e = new Error('404'); e.status = 404; throw e; }
    if (i >= tries || ![429, 500, 502, 503, 504].includes(res.status)) {
      const e = new Error(`HTTP ${res.status}`); e.status = res.status; throw e;
    }
    await new Promise((r) => setTimeout(r, 1500 * i));
  }
}

const redact = (msg) => String(msg).replace(/(key|access_token)=[^&\s]+/g, '$1=***');

// ── Wikipedia: visite settimanali alle voci, per lingua ────────────────────────────────────────────
async function wikipedia(topics, langs, p) {
  const signals = []; const missing = [];
  for (const t of topics.filter((x) => x.it_wiki)) {
    const q = new URL('https://it.wikipedia.org/w/api.php');
    Object.entries({ action: 'query', format: 'json', formatversion: '2', redirects: '1', prop: 'langlinks', lllimit: '500', titles: t.it_wiki }).forEach(([k, v]) => q.searchParams.set(k, v));
    const page = (await get(q)).query?.pages?.[0];
    if (!page || page.missing) { missing.push(`${t.id}: voce it "${t.it_wiki}" non trovata`); continue; }
    const titles = Object.fromEntries((page.langlinks ?? []).map((l) => [l.lang, l.title]));
    for (const lang of langs) {
      const title = titles[lang];
      if (!title) continue;
      const url = `https://wikimedia.org/api/rest_v1/metrics/pageviews/per-article/${lang}.wikipedia/all-access/user/${encodeURIComponent(title.replaceAll(' ', '_'))}/daily/${compact(p.prev.from)}/${compact(p.cur.to)}`;
      let items = [];
      try { items = (await get(url)).items ?? []; } catch (e) { if (e.status !== 404) throw e; }
      const sum = (from, to) => items.filter((i) => i.timestamp.slice(0, 8) >= compact(from) && i.timestamp.slice(0, 8) <= compact(to)).reduce((a, i) => a + i.views, 0);
      signals.push({ source: 'wikipedia', lang, market: null, topic: t.id, current: sum(p.cur.from, p.cur.to), previous: sum(p.prev.from, p.prev.to) });
    }
  }
  return { signals, status: missing.length ? 'partial' : 'ok', note: missing.join('; ').slice(0, 200) };
}

// ── YouTube Data API: video nuovi per settimana, per paese e lingua ─────────────────────────────────
// Una ricerca copre due settimane (order=date) e si divide per data: 100 unità per pagina, budget limitato.
async function youtube(key, markets, topics, p, budget) {
  const signals = []; const notes = []; let used = 0;
  const after = `${p.prev.from}T00:00:00Z`; const before = `${p.cur.to}T23:59:59Z`;
  outer: for (const m of markets) {
    for (const lang of m.languages) {
      for (const t of topics) {
        const q = t.queries?.[lang];
        if (!q) continue;
        const dates = []; let token = ''; let saturated = false;
        for (let pageNo = 0; pageNo < 2; pageNo++) {
          if (used + 100 > budget) { notes.push(`budget di ${budget} unità raggiunto`); break outer; }
          const u = new URL('https://www.googleapis.com/youtube/v3/search');
          Object.entries({ part: 'snippet', type: 'video', order: 'date', maxResults: '50', q, regionCode: m.youtube_region ?? m.code, relevanceLanguage: lang, publishedAfter: after, publishedBefore: before, key }).forEach(([k, v]) => u.searchParams.set(k, v));
          if (token) u.searchParams.set('pageToken', token);
          const r = await get(u); used += 100;
          for (const it of r.items ?? []) dates.push(it.snippet?.publishedAt?.slice(0, 10));
          token = r.nextPageToken ?? '';
          saturated = Boolean(token) && dates.length && dates[dates.length - 1] >= p.prev.from;
          if (!token || !saturated) break;
        }
        if (saturated) { notes.push(`${m.code}/${lang}/${t.id}: oltre 100 video, escluso`); continue; }
        const count = (w) => dates.filter((d) => d && d >= w.from && d <= w.to).length;
        signals.push({ source: 'youtube', market: m.code, lang, topic: t.id, current: count(p.cur), previous: count(p.prev) });
      }
    }
  }
  return { signals, status: notes.length ? 'partial' : 'ok', note: `${used} unità usate. ${notes.slice(0, 3).join('; ')}`.trim().slice(0, 200) };
}

// ── Google Trends «Di tendenza ora»: feed RSS pubblico per paese; teniamo solo le voci di cucina ──
const FOOD = ['receta', 'recette', 'przepis', 'recept', 'rezept', 'cucina', 'cuisine', 'cocina', 'kuchnia', 'keuken', 'küche', 'pasta', 'pizza', 'italien', 'italian', 'włosk', 'italia', 'nduja', 'calabr', 'aperitiv', 'tiramis', 'panettone', 'mozzarella', 'parmigiano', 'lasa'];
export function parseTrendsRss(xml) {
  const items = [];
  for (const m of xml.matchAll(/<item>([\s\S]*?)<\/item>/g)) {
    const pick = (tag) => (m[1].match(new RegExp(`<${tag}>(?:<!\\[CDATA\\[)?([\\s\\S]*?)(?:\\]\\]>)?</${tag}>`)) ?? [])[1]?.trim() ?? '';
    const title = pick('title').replace(/&amp;/g, '&').replace(/&quot;/g, '"').replace(/&#39;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>');
    const date = Date.parse(pick('pubDate'));
    if (title) items.push({ title, date: Number.isNaN(date) ? null : new Date(date).toISOString().slice(0, 10) });
  }
  return items;
}
export function matchTopic(term, topics) {
  const t = term.toLowerCase();
  if (t.length < 4) return null;
  for (const topic of topics) {
    const words = [topic.label, ...Object.values(topic.queries ?? {})].map((w) => w.toLowerCase());
    if (words.some((w) => t.includes(w) || (w.length > 5 && w.includes(t)))) return topic.id;
  }
  return null;
}
async function trendsRss(markets, topics) {
  const mentions = []; const failed = [];
  for (const m of markets) {
    try {
      const xml = await get(`https://trends.google.com/trending/rss?geo=${encodeURIComponent(m.trends_geo ?? m.code)}`, { type: 'text' });
      for (const it of parseTrendsRss(xml)) {
        const topic = matchTopic(it.title, topics);
        if (topic || FOOD.some((w) => it.title.toLowerCase().includes(w))) mentions.push({ source: 'google_trends_rss', market: m.code, term: it.title.slice(0, 120), topic, date: it.date });
      }
    } catch (e) { failed.push(`${m.code}: ${e.message}`); }
  }
  const status = failed.length === markets.length ? 'error' : failed.length ? 'partial' : 'ok';
  return { mentions, status, note: failed.join('; ').slice(0, 200) };
}

// ── Instagram: ricerca hashtag (API ufficiale, account Business, max 30 hashtag unici ogni 7 giorni) ─
// recent_media restituisce solo le ultime 24 ore: confrontiamo con il valore della rilevazione precedente.
async function instagram(userId, token, topics, previousRaw) {
  const raw = {}; const signals = []; const notes = [];
  const tags = [...new Map(topics.flatMap((t) => (t.hashtags ?? []).map((h) => [h.toLowerCase(), t.id]))).entries()].slice(0, 25);
  for (const [tag, topic] of tags) {
    try {
      const s = await get(`${GRAPH}/ig_hashtag_search?user_id=${userId}&q=${encodeURIComponent(tag)}&access_token=${token}`);
      const id = s.data?.[0]?.id; if (!id) { notes.push(`#${tag} non trovato`); continue; }
      let count = 0; let url = `${GRAPH}/${id}/recent_media?user_id=${userId}&fields=timestamp&limit=50&access_token=${token}`;
      for (let i = 0; i < 4 && url; i++) { const r = await get(url); count += (r.data ?? []).length; url = r.paging?.next ?? ''; }
      raw[tag] = count;
      if (typeof previousRaw?.[tag] === 'number') signals.push({ source: 'instagram_hashtags', market: null, lang: null, topic, current: count, previous: previousRaw[tag] });
    } catch (e) { notes.push(`#${tag}: ${redact(e.message)}`); }
  }
  const first = !previousRaw ? 'prima rilevazione: il confronto parte dalla prossima settimana. ' : '';
  return { raw, signals, status: notes.length ? 'partial' : 'ok', note: (first + notes.slice(0, 3).join('; ')).slice(0, 200) };
}

async function guarded(name, fn, sources) {
  try { return await fn(); } catch (e) { sources[name] = { status: 'error', note: redact(e.message).slice(0, 200) }; return null; }
}

export async function collect({ today, previous = null, env = process.env }) {
  const markets = (await json(join(MODULE, 'markets.json'))).markets;
  const topics = (await json(join(MODULE, 'topics.json'))).topics;
  const manual = (await json(join(MODULE, 'manual-signals.json'))).signals ?? [];
  const p = periods(today);
  const langs = [...new Set(markets.flatMap((m) => m.languages))];
  const sources = {}; const signals = []; const mentions = []; const raw = {};

  const wk = await guarded('wikipedia', () => wikipedia(topics, langs, p), sources);
  if (wk) { signals.push(...wk.signals); sources.wikipedia = { status: wk.status, note: wk.note }; }

  if (env.YOUTUBE_API_KEY) {
    const yt = await guarded('youtube', () => youtube(env.YOUTUBE_API_KEY, markets, topics, p, Number(env.LH_YOUTUBE_BUDGET || 8000)), sources);
    if (yt) { signals.push(...yt.signals); sources.youtube = { status: yt.status, note: yt.note }; }
  } else sources.youtube = { status: 'not_configured', note: 'manca il secret YOUTUBE_API_KEY' };

  const tr = await guarded('google_trends_rss', () => trendsRss(markets, topics), sources);
  if (tr) { mentions.push(...tr.mentions); sources.google_trends_rss = { status: tr.status, note: tr.note }; }

  sources.google_trends_api = { status: 'pending_access', note: 'API in alpha su invito: richiedere l\'accesso a Google' };

  if (env.IG_USER_ID && env.META_ACCESS_TOKEN) {
    const ig = await guarded('instagram_hashtags', () => instagram(env.IG_USER_ID, env.META_ACCESS_TOKEN, topics, previous?.raw?.instagram), sources);
    if (ig) { signals.push(...ig.signals); raw.instagram = ig.raw; sources.instagram_hashtags = { status: ig.status, note: ig.note }; }
  } else sources.instagram_hashtags = { status: 'not_configured', note: 'servono account Instagram Business e app Meta approvata' };

  const since = new Date(`${today}T00:00:00Z`); since.setUTCDate(since.getUTCDate() - 14);
  const recent = manual.filter((s) => s.date >= day(since));
  mentions.push(...recent.map((s) => ({ source: 'tiktok_manual', market: s.market, term: s.term, topic: s.topic ?? null, date: s.date })));
  sources.tiktok_manual = recent.length ? { status: 'ok', note: `${recent.length} voci negli ultimi 14 giorni` } : { status: 'not_configured', note: 'nessuna voce recente in manual-signals.json' };

  return { schema: 'upakk.leadhunter.radar/1', generated_at: new Date().toISOString(), period: p.cur, previous_period: p.prev, sources, signals, mentions, raw };
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  const out = args.out ?? 'out/radar.json';
  let previous = null;
  if (args.previous) { try { previous = await json(args.previous); } catch { console.log('Nessuna rilevazione precedente utilizzabile'); } }
  const snap = await collect({ today: args.today ?? day(new Date()), previous });
  await mkdir(dirname(out), { recursive: true });
  await writeFile(out, JSON.stringify(snap, null, 1) + '\n');
  for (const [k, v] of Object.entries(snap.sources)) console.log(`${k.padEnd(20)} ${v.status.padEnd(15)} ${v.note}`);
  console.log(`${snap.signals.length} segnali, ${snap.mentions.length} menzioni → ${out}`);
  if (!snap.signals.length && !snap.mentions.length) { console.error('::error::Nessun dato raccolto da nessuna fonte'); process.exit(1); }
}
