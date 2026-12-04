// Indirizzi tradotti di articoli Calabria, dispensa e ricette: il campo "slug" della traduzione sostituisce lo slug italiano
// negli indirizzi di quella lingua (href, hreflang, sitemap, pagine). Importato dal dispatcher [...path] prima di ogni href.
// Elenco dei 301 da scrivere nel .htaccess: src/pages/_tps/redirects.json.ts → scripts/redirects-htaccess.mjs.
import { getCollection } from 'astro:content';
import { setLocalSlugs, type RouteKey } from '../i18n/config';

export const SLUG_KINDS: Record<string, RouteKey> = { ricette: 'recipe', dispensa: 'ingredient', calabria: 'article' };

const map = new Map<string, string>();
for (const t of await getCollection('translations')) {
  const key = SLUG_KINDS[t.data.kind];
  const slug = (t.data as { slug?: string }).slug;
  if (key && slug && slug !== t.data.source) map.set(`${t.data.lang}|${key}|${t.data.source}`, slug);
}
setLocalSlugs(map);
export const localSlugs: ReadonlyMap<string, string> = map;
