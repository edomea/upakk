import type { APIRoute } from 'astro';
import { getCollection } from 'astro:content';
import { packs, env } from '../site';
export const GET: APIRoute = async ({ site }) => {
  const camps = await getCollection('campagne', ({ data }) => data.status === 'pubblicata' && !data.example);
  const posts = await getCollection('blog', ({ data }) => !data.draft);
  const paths = ['/', '/pacchi/', '/come-funziona/', '/blog/', '/privacy/', ...packs.map((p) => `/pacchi/${p.id}/`), ...posts.map((p) => `/blog/${p.id}/`), ...camps.map((c) => `/campagne/${c.id}/`)];
  const urls = env === 'production' ? paths : [];
  const body = `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n${urls.map((p) => `<url><loc>${new URL(p, site).href}</loc></url>`).join('\n')}\n</urlset>\n`;
  return new Response(body, { headers: { 'Content-Type': 'application/xml; charset=utf-8' } });
};
