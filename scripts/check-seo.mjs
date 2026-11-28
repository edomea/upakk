import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
const prod = process.env.PUBLIC_DEPLOY_ENV === 'production';
const pages = ['index.html', 'pacchi/index.html', 'pacchi/settimana-calabrese/index.html', 'come-funziona/index.html', 'privacy/index.html'];
for (const page of pages) {
  const html = await readFile('dist/' + page, 'utf8');
  assert.equal((html.match(/<h1(?:\s|>)/g) || []).length, 1, page + ' h1');
  for (const token of ['lang="it"', 'name="description"', 'rel="canonical"', 'og:title', 'twitter:card', 'application/ld+json', 'cookie-banner', 'Trasys S.r.l.'])
    assert.ok(html.includes(token), page + ' ' + token);
  assert.ok(html.includes(prod ? 'index,follow' : 'noindex,nofollow'), page + ' robots');
  assert.ok(!/fotovoltaico/i.test(html), page + ' residuo Fotovoltaico Pro');
}
const pack = await readFile('dist/pacchi/settimana-calabrese/index.html', 'utf8');
assert.ok(pack.includes('"@type":"Product"') && pack.includes('"price":"100.00"'), 'Product JSON-LD');
assert.ok(pack.includes('action="/backend/shop/api.php?action=create"'), 'checkout form');
const robots = await readFile('dist/robots.txt', 'utf8');
assert.match(robots, prod ? /Disallow: \/backend\// : /Disallow: \/\n/);
const sitemap = await readFile('dist/sitemap.xml', 'utf8');
if (prod) assert.match(sitemap, /<loc>https:\/\/upakk\.com\/pacchi\/settimana-calabrese\/<\/loc>/);
else assert.ok(!sitemap.includes('<loc>'), 'sitemap vuota fuori produzione');
console.log('SEO preflight OK (' + (prod ? 'production' : 'staging') + ')');
