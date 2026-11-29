import type { APIRoute } from 'astro';
import { env } from '../site';
export const GET: APIRoute = ({ site }) => {
  const body = env === 'production'
    ? `User-agent: *\nDisallow: /backend/\nDisallow: /studio/\nSitemap: ${new URL('/sitemap.xml', site).href}\n`
    : 'User-agent: *\nDisallow: /\n';
  return new Response(body, { headers: { 'Content-Type': 'text/plain; charset=utf-8' } });
};
