// Registro dei nomi da collegare allo shop nei testi del sito (correlazioni sito ↔ shop, docs/shop-correlazioni.md).
// Letto dopo la build da @edomea/tps-theme/commerce/shop-links.mjs (motore comune dei siti TPS); sul sito vetrina è vuoto (shop spento, nessun collegamento).
import type { APIRoute } from 'astro';
import { vetrina } from '../site';
import { LANGS } from '../i18n/config';
import { registry, shopHrefForKey } from '../lib/correlations';

export const GET: APIRoute = async () => {
  if (vetrina) return new Response(JSON.stringify({ on: false }), { headers: { 'Content-Type': 'application/json' } });
  const reg = await registry();
  // Ordine stabile: il file non deve cambiare con l'ordine delle traduzioni (Markdown o database dei contenuti).
  const terms = [...new Map(reg.terms.map((t) => [`${t.key}|${t.term}`, t])).values()].sort((a, b) => a.key.localeCompare(b.key) || a.term.localeCompare(b.term));
  const keys = [...new Set(terms.map((t) => t.key))];
  const hrefs = Object.fromEntries(LANGS.map((l) => [l, Object.fromEntries(keys.map((k) => [k, shopHrefForKey(k, l)]).filter(([, h]) => h))]));
  return new Response(JSON.stringify({ on: true, terms, hrefs }), { headers: { 'Content-Type': 'application/json' } });
};
