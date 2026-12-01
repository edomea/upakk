import type { APIRoute } from 'astro';
import { getCollection } from 'astro:content';
import { packs, env, vetrina } from '../site';
import { recipes, pantry } from '../lib/kitchen';
import { LANGS, DEFAULT_LANG, href, type RouteKey } from '../i18n/config';

// Sitemap multilingua con alternate hreflang (solo in produzione).
// Ricette e schede della dispensa esistono solo in italiano (le altre lingue hanno canonical sull'italiano): una sola URL.
export const GET: APIRoute = async ({ site }) => {
  const posts = await getCollection('blog', ({ data }) => !data.draft);
  const camps = await getCollection('campagne', ({ data }) => data.status === 'pubblicata' && !data.example);
  const multi: [RouteKey, string?][] = [['home'], ['recipes'], ['pantry'], ['project'], ...(posts.length ? [['blog']] as [RouteKey][] : []), ['privacy'],
    ...posts.map((p) => ['post', p.id] as [RouteKey, string]),
    ...(vetrina ? [] : [['shop'], ['packs'], ['how'], ['pickup'], ...packs.map((p) => ['pack', p.id]), ...camps.map((c) => ['campaign', c.id])] as [RouteKey, string?][])];
  const italianOnly: [RouteKey, string][] = [...(await recipes()).map((r) => ['recipe', r.id] as [RouteKey, string]), ...(await pantry()).map((p) => ['ingredient', p.id] as [RouteKey, string])];
  const abs = (p: string) => new URL(p, site).href;
  const urls = env !== 'production' ? [] : [
    ...multi.flatMap(([k, p]) => LANGS.map((l) => {
      const links = LANGS.map((a) => `<xhtml:link rel="alternate" hreflang="${a}" href="${abs(href(a, k, p))}"/>`).join('')
        + `<xhtml:link rel="alternate" hreflang="x-default" href="${abs(href(DEFAULT_LANG, k, p))}"/>`;
      return `<url><loc>${abs(href(l, k, p))}</loc>${links}</url>`;
    })),
    ...italianOnly.map(([k, p]) => `<url><loc>${abs(href(DEFAULT_LANG, k, p))}</loc></url>`)
  ];
  const body = `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">\n${urls.join('\n')}\n</urlset>\n`;
  return new Response(body, { headers: { 'Content-Type': 'application/xml; charset=utf-8' } });
};
