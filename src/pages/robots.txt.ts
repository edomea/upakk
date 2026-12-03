import type { APIRoute } from 'astro';
import { robotsTxt } from '@edomea/tps-theme/lib/seo';
export const GET: APIRoute = ({ site }) => robotsTxt(site, ['/backend/', '/studio/']);
