// Registro dei nomi da collegare allo shop nei testi del sito (correlazioni sito ↔ shop, docs/shop-correlazioni.md).
// Letto dopo la build da integrations/shop-links.mjs; sul sito vetrina è vuoto (shop spento, nessun collegamento).
import type { APIRoute } from 'astro';
import { vetrina } from '../site';
import { LANGS } from '../i18n/config';
import { registry, shopHrefForKey } from '../lib/correlations';

export const GET: APIRoute = async () => {
  if (vetrina) return new Response(JSON.stringify({ on: false }), { headers: { 'Content-Type': 'application/json' } });
  const reg = await registry();
  const keys = [...new Set(reg.terms.map((t) => t.key))];
  const hrefs = Object.fromEntries(LANGS.map((l) => [l, Object.fromEntries(keys.map((k) => [k, shopHrefForKey(k, l)]).filter(([, h]) => h))]));
  return new Response(JSON.stringify({ on: true, terms: reg.terms, hrefs }), { headers: { 'Content-Type': 'application/json' } });
};
