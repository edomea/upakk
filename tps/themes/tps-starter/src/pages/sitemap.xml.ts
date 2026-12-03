import type { APIRoute } from 'astro';
import { sitemapXml, type MultiPage } from '@edomea/tps-theme/lib/seo';
import { postsFor } from '@edomea/tps-theme/lib/content';

export const GET: APIRoute = async ({ site }) => {
  const posts = (await postsFor('it')).filter((p) => !p.draft);
  const pages: MultiPage[] = [['home'], ['newsletter'], ['privacy'], ...(posts.length ? [['blog'] as MultiPage] : []), ...posts.map((p) => ['post', p.id] as MultiPage)];
  return sitemapXml(site, pages);
};
