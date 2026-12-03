// robots.txt e sitemap multilingua del tema TPS (hreflang + x-default). Il progetto decide quali pagine elencare.
import config from '@project/tps.config';
import { i18n } from '@project/i18n/config';

/** robots.txt: in produzione indicizza tutto tranne le cartelle indicate; negli altri ambienti blocca tutto. */
export function robotsTxt(site: URL | undefined, disallow: string[] = ['/backend/']) {
  const body = config.env === 'production'
    ? `User-agent: *\n${disallow.map((d) => `Disallow: ${d}\n`).join('')}Sitemap: ${new URL('/sitemap.xml', site).href}\n`
    : 'User-agent: *\nDisallow: /\n';
  return new Response(body, { headers: { 'Content-Type': 'text/plain; charset=utf-8' } });
}

/** Pagina presente in tutte le lingue attive: [chiave, parametro?]. */
export type MultiPage = [string, string?];
/** Contenuto presente solo in alcune lingue: [chiave, parametro, lingue]. */
export type LocalizedPage = [string, string, string[]];

/** Sitemap: vuota fuori produzione; alternate hreflang per ogni lingua. */
export function sitemapXml(site: URL | undefined, multi: MultiPage[], content: LocalizedPage[] = []) {
  const { LANGS, DEFAULT_LANG, href } = i18n as any;
  const abs = (p: string) => new URL(p, site).href;
  const urls = config.env !== 'production' ? [] : [
    ...multi.flatMap(([k, p]) => (LANGS as string[]).map((l) => {
      const links = (LANGS as string[]).map((a) => `<xhtml:link rel="alternate" hreflang="${a}" href="${abs(href(a, k, p))}"/>`).join('')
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
}
