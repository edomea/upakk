// Motore comune TPS (commerce): riconoscimento dei nomi di prodotti e ingredienti nei testi, per le correlazioni sito ↔ shop.
// Riconoscimento dei prodotti e degli ingredienti nominati nei testi del sito (correlazioni sito ↔ shop).
// Funzioni pure, usate dal registro delle correlazioni (build Astro) e dai collegamenti nel testo (dopo la build).
// Test: scripts/test-correlations.mjs.

/** Testo confrontabile: minuscole, apostrofi tipografici uniformati, spazi compressi. */
export function normalize(s) {
  return String(s ?? '')
    .normalize('NFC')
    .replace(/[‘’ʼ`´]/g, "'")
    .replace(/\s+/g, ' ')
    .toLocaleLowerCase('it');
}

/**
 * Varianti di scrittura di un nome: con e senza apostrofo iniziale ("'nduja" / "nduja").
 * I termini troppo corti o generici non vengono usati (rischio di collegamenti sbagliati).
 */
export function termVariants(name) {
  const n = normalize(name).trim().replace(/[.,;:!?]+$/, '');
  if (n.length < 4) return [];
  const out = new Set([n]);
  if (n.startsWith("'")) out.add(n.slice(1));
  return [...out].filter((t) => t.replace(/[^\p{L}]/gu, '').length >= 4);
}

const esc = (s) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

/** Come normalize, ma carattere per carattere: stessa lunghezza dell'originale (gli indici restano validi sul testo vero). */
function normalizeKeep(s) {
  let out = '';
  for (const ch of String(s ?? '')) {
    const q = /[\u2018\u2019\u02BC\u0060\u00B4]/.test(ch) ? "'" : ch.toLocaleLowerCase('it');
    out += q.length === ch.length ? q : ch;
  }
  return out;
}

/**
 * Costruisce un riconoscitore. terms: [{ term, key }]. Restituisce le occorrenze senza sovrapposizioni,
 * preferendo il termine più lungo ("'nduja affumicata" vince su "'nduja").
 * Gli indici start/end valgono sul testo originale (gli spazi multipli sono ammessi tra le parole di un nome).
 */
export function createMatcher(terms) {
  const list = [...new Map(terms.filter((t) => t.term).map((t) => [normalize(t.term), t.key])).entries()]
    .sort((a, b) => b[0].length - a[0].length);
  if (!list.length) return { find: () => [], keys: () => new Set() };
  const byTerm = new Map(list);
  const re = new RegExp(`(?<![\\p{L}\\p{N}'])(${list.map(([t]) => esc(t).replace(/ /g, '\\s+')).join('|')})(?![\\p{L}\\p{N}])`, 'gu');
  const find = (text) => {
    const n = normalizeKeep(text);
    const out = [];
    for (const m of n.matchAll(re)) {
      const term = m[0].replace(/\s+/g, ' ');
      out.push({ start: m.index, end: m.index + m[0].length, term, key: byTerm.get(term) });
    }
    return out;
  };
  return { find, keys: (text) => new Set(find(text).map((m) => m.key)) };
}

/**
 * Riferimenti espliciti nei Markdown: link alle schede della dispensa e alle ricette, in qualunque lingua.
 * segments: { dispensa: ['dispensa','pantry',…], ricette: ['ricette','recipes',…] }; slugToId: mappa slug tradotto → id italiano.
 */
export function extractRefs(body, segments, slugToId = new Map()) {
  const out = { dispensa: new Set(), ricette: new Set() };
  for (const [kind, segs] of Object.entries(segments)) {
    const re = new RegExp(`\\]\\(\\s*(?:https?://[^/)\\s]+)?/(?:[a-z]{2}/)?(?:${segs.map(esc).join('|')})/([a-z0-9-]+)/?(?:#[^)\\s]*)?\\s*\\)`, 'g');
    for (const m of String(body ?? '').matchAll(re)) out[kind].add(slugToId.get(`${kind}|${m[1]}`) ?? m[1]);
  }
  return out;
}

/** Testo semplice da un Markdown (per la ricerca dei nomi): senza URL dei link, senza codice, senza immagini. */
export function plainFromMarkdown(md) {
  return String(md ?? '')
    .replace(/```[\s\S]*?```/g, ' ')
    .replace(/`[^`]*`/g, ' ')
    .replace(/!\[[^\]]*\]\([^)]*\)/g, ' ')
    .replace(/\[([^\]]*)\]\([^)]*\)/g, '$1')
    .replace(/<[^>]+>/g, ' ')
    .replace(/[*_#>]/g, ' ');
}
