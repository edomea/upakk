// Redirect 301 del sito (solo build): dagli indirizzi vecchi a quelli attuali. scripts/redirects-htaccess.mjs li scrive nel
// .htaccess e toglie questo file dal sito. Tre fonti:
//  1. indirizzo tradotto (slug della traduzione): /en/calabria/<slug italiano>/ → /en/calabria/<slug inglese>/;
//  2. cambi di indirizzo registrati dall'editor (anche per lingua) e eliminazioni con rimando (export del Core);
//  3. mai verso una pagina inesistente, mai da un indirizzo che è ancora una pagina.
import type { APIRoute } from 'astro';
import { exportRedirects } from '@edomea/tps-theme/lib/content-source';
import { localSlugs, SLUG_KINDS } from '../lib/slugs';
import { recipes, pantry, articles } from '../lib/kitchen';
import { LANGS, href, type Lang, type RouteKey } from '../i18n/config';

const raw = (lang: Lang, key: RouteKey, slug: string) => href(lang, key, '\u0000').replace('\u0000', slug);

export const GET: APIRoute = async () => {
  const ids: Record<string, Set<string>> = {
    ricette: new Set((await recipes()).map((r) => r.id)),
    dispensa: new Set((await pantry()).map((p) => p.id)),
    calabria: new Set((await articles()).map((a) => a.id))
  };
  const live = new Set<string>();
  for (const [kind, key] of Object.entries(SLUG_KINDS)) for (const id of ids[kind]) for (const l of LANGS) live.add(href(l, key, id));
  const out = new Map<string, string>();
  const add = (from: string, to: string) => { if (from !== to && !live.has(from) && !out.has(from)) out.set(from, to); };
  // 1. indirizzi tradotti: il vecchio indirizzo della lingua usava lo slug italiano
  for (const [k, slug] of localSlugs) {
    const [lang, key, id] = k.split('|') as [Lang, RouteKey, string];
    add(raw(lang, key, id), href(lang, key, id));
  }
  // 2. registrati dall'editor
  for (const r of exportRedirects()) {
    const key = SLUG_KINDS[r.type];
    if (!key || !ids[r.type]?.has(r.to)) continue;
    for (const l of (r.lang ? [r.lang as Lang] : LANGS).filter((x) => LANGS.includes(x))) add(raw(l, key, r.from), href(l, key, r.to));
  }
  return new Response(JSON.stringify([...out].map(([from, to]) => ({ from, to })).sort((a, b) => a.from.localeCompare(b.from))), { headers: { 'Content-Type': 'application/json' } });
};
