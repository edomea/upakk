import type { APIRoute } from 'astro';
import { getCollection } from 'astro:content';
import { packs, env } from '../site';
import { LANGS, DEFAULT_LANG, href, type Lang, type RouteKey } from '../i18n/config';
import { guidesFor } from '../i18n/content';

// Sitemap multilingua con alternate hreflang (solo in produzione).
export const GET: APIRoute = async ({ site }) => {
  const posts = await getCollection('blog', ({ data }) => !data.draft);
  const camps = await getCollection('campagne', ({ data }) => data.status === 'pubblicata' && !data.example);
  // L'elenco racconti entra in sitemap solo quando ha almeno un racconto pubblicato (niente pagine vuote).
  const pages: [RouteKey, string?, Lang[]?][] = [['home'], ['shop'], ['packs'], ['how'], ['pickup'], ...(posts.length ? [['blog'] as [RouteKey]] : []), ['privacy'],
    ...packs.map((p) => ['pack', p.id] as [RouteKey, string]), ...posts.map((p) => ['post', p.id] as [RouteKey, string]),
    ...camps.map((c) => ['campaign', c.id] as [RouteKey, string]),
    // Guide: solo nelle lingue in cui sono pubblicate.
    ...(await guidesFor(DEFAULT_LANG)).map((g) => ['guide', g.id, g.langs] as [RouteKey, string, Lang[]])];
  const abs = (p: string) => new URL(p, site).href;
  const urls = env !== 'production' ? [] : pages.flatMap(([k, p, langs = LANGS]) => langs.map((l) => {
    const links = langs.map((a) => `<xhtml:link rel="alternate" hreflang="${a}" href="${abs(href(a, k, p))}"/>`).join('')
      + `<xhtml:link rel="alternate" hreflang="x-default" href="${abs(href(DEFAULT_LANG, k, p))}"/>`;
    return `<url><loc>${abs(href(l, k, p))}</loc>${links}</url>`;
  }));
  const body = `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">\n${urls.join('\n')}\n</urlset>\n`;
  return new Response(body, { headers: { 'Content-Type': 'application/xml; charset=utf-8' } });
};
