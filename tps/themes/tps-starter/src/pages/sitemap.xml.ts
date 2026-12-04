import type { APIRoute } from 'astro';
import { sitemapXml, type MultiPage, type LocalizedPage } from '@edomea/tps-theme/lib/seo';
import { postsFor, pagesFor } from '@edomea/tps-theme/lib/content';

// Sitemap (solo in produzione). Le stesse regole le applica il TPS Core quando scrive le pagine (backend/content/content-publish.php):
// racconti pubblicati in tutte le lingue, elenco del blog se c'è almeno un racconto, pagine libere non in bozza e non escluse
// dalla ricerca nelle lingue in cui esistono.
export const GET: APIRoute = async ({ site }) => {
  const posts = (await postsFor('it')).filter((p) => !p.draft);
  const pages: MultiPage[] = [['home'], ['newsletter'], ['privacy'], ...(posts.length ? [['blog'] as MultiPage] : []), ...posts.map((p) => ['post', p.id] as MultiPage)];
  const free: LocalizedPage[] = (await pagesFor('it')).filter((p) => !p.draft && !p.noindex).map((p) => ['page', p.id, p.langs]);
  return sitemapXml(site, pages, free);
};
