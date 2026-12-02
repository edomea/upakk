import type { APIRoute } from 'astro';
import { getCollection } from 'astro:content';
import { packs, env, vetrina } from '../site';
import { recipes, pantry, articles, langsOf } from '../lib/kitchen';
import { LANGS, DEFAULT_LANG, href, type RouteKey } from '../i18n/config';

// Sitemap multilingua con alternate hreflang (solo in produzione).
export const GET: APIRoute = async ({ site }) => {
  const posts = await getCollection('blog', ({ data }) => !data.draft);
  const camps = await getCollection('campagne', ({ data }) => data.status === 'pubblicata' && !data.example);
  const multi: [RouteKey, string?][] = [['home'], ['recipes'], ['pantry'], ['calabria'], ['newsletter'], ['project'], ...(posts.length ? [['blog']] as [RouteKey][] : []), ['privacy'],
    ...posts.map((p) => ['post', p.id] as [RouteKey, string]),
    ...(vetrina ? [] : [['shop'], ['packs'], ['how'], ['pickup'], ...packs.map((p) => ['pack', p.id]), ...camps.map((c) => ['campaign', c.id])] as [RouteKey, string?][])];
  // Ricette e schede: solo le lingue in cui esistono davvero (italiano + traduzioni).
  const content: [RouteKey, string, typeof LANGS][] = [
    ...(await Promise.all((await recipes()).map(async (r) => ['recipe', r.id, await langsOf('ricette', r.id)] as [RouteKey, string, typeof LANGS]))),
    ...(await Promise.all((await pantry()).map(async (p) => ['ingredient', p.id, await langsOf('dispensa', p.id)] as [RouteKey, string, typeof LANGS]))),
    ...(await Promise.all((await articles()).map(async (a) => ['article', a.id, await langsOf('calabria', a.id)] as [RouteKey, string, typeof LANGS])))];
  const abs = (p: string) => new URL(p, site).href;
  const urls = env !== 'production' ? [] : [
    ...multi.flatMap(([k, p]) => LANGS.map((l) => {
      const links = LANGS.map((a) => `<xhtml:link rel="alternate" hreflang="${a}" href="${abs(href(a, k, p))}"/>`).join('')
        + `<xhtml:link rel="alternate" hreflang="x-default" href="${abs(href(DEFAULT_LANG, k, p))}"/>`;
      return `<url><loc>${abs(href(l, k, p))}</loc>${links}</url>`;
    })),
    ...content.flatMap(([k, p, ls]) => ls.map((l) => {
      const links = ls.length > 1 ? ls.map((a) => `<xhtml:link rel="alternate" hreflang="${a}" href="${abs(href(a, k, p))}"/>`).join('')
        + `<xhtml:link rel="alternate" hreflang="x-default" href="${abs(href(DEFAULT_LANG, k, p))}"/>` : '';
      return `<url><loc>${abs(href(l, k, p))}</loc>${links}</url>`;
    }))
  ];
  const body = `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">\n${urls.join('\n')}\n</urlset>\n`;
  return new Response(body, { headers: { 'Content-Type': 'application/xml; charset=utf-8' } });
};
