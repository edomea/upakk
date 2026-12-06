import type { APIRoute } from 'astro';
import '../lib/slugs';
import { getCollection } from 'astro:content';
import { sitemapXml } from '@edomea/tps-theme/lib/seo';
import { packs, vetrina } from '../site';
import { recipes, pantry, articles, langsOf, SECTIONS } from '../lib/kitchen';
import { LANGS, type RouteKey } from '../i18n/config';
import { productsOnSale, boxesOnSale } from '../lib/shop-catalog';
import { familiesOnSale } from '../lib/correlations';

// Sitemap multilingua con alternate hreflang (solo in produzione): pagine di uPakk, generazione nel tema TPS.
export const GET: APIRoute = async ({ site }) => {
  const posts = await getCollection('blog', ({ data }) => !data.draft);
  const camps = await getCollection('campagne', ({ data }) => data.status === 'pubblicata' && !data.example);
  const arts = await articles();
  const sections = SECTIONS.filter((k) => arts.some((a) => a.data.sezione === k)).map((k) => ['section', k] as [RouteKey, string]);
  const multi: [RouteKey, string?][] = [['home'], ['recipes'], ['pantry'], ['calabria'], ...sections, ['newsletter'], ['project'], ...(posts.length ? [['blog']] as [RouteKey][] : []), ['privacy'],
    ...posts.map((p) => ['post', p.id] as [RouteKey, string]),
    ...(vetrina ? [] : [['shop'], ['packs'], ['how'], ['pickup'], ...packs.map((p) => ['pack', p.id]), ...camps.map((c) => ['campaign', c.id]),
      // Shop: prodotti, box Int' u Pakk e ingredienti con varianti (correlazioni sito ↔ shop)
      ...productsOnSale().map((p) => ['shopProduct', p.id]), ...boxesOnSale().map((b) => ['shopBox', b.id]), ...(await familiesOnSale()).map((f) => ['shopFamily', f])] as [RouteKey, string?][])];
  // Ricette e schede: solo le lingue in cui esistono davvero (italiano + traduzioni).
  const content: [RouteKey, string, typeof LANGS][] = [
    ...(await Promise.all((await recipes()).map(async (r) => ['recipe', r.id, await langsOf('ricette', r.id)] as [RouteKey, string, typeof LANGS]))),
    ...(await Promise.all((await pantry()).map(async (p) => ['ingredient', p.id, await langsOf('dispensa', p.id)] as [RouteKey, string, typeof LANGS]))),
    ...(await Promise.all(arts.map(async (a) => ['article', a.id, await langsOf('calabria', a.id)] as [RouteKey, string, typeof LANGS])))];
  // Pagine libere del TPS Content Editor (non bozze, non escluse dalla ricerca), nelle lingue in cui esistono.
  const trs = await getCollection('translations', ({ data }) => data.kind === 'pages');
  for (const pg of await getCollection('pages', ({ data }) => !data.draft && !data.noindex))
    content.push(['page', pg.id, LANGS.filter((l) => l === 'it' || trs.some((t) => t.data.source === pg.id && t.data.lang === l))]);
  return sitemapXml(site, multi, content);
};
