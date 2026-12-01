import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { existsSync } from 'node:fs';
const prod = process.env.PUBLIC_DEPLOY_ENV === 'production';
const pages = ['index.html', 'pacchi/index.html', 'pacchi/settimana-calabrese/index.html', 'come-funziona/index.html', 'privacy/index.html',
  'en/index.html', 'en/packs/settimana-calabrese/index.html', 'pl/paczki/settimana-calabrese/index.html', 'pl/jak-to-dziala/index.html',
  'punti-di-ritiro/index.html', 'pl/punkty-odbioru/index.html', 'en/pickup-points/index.html',
  'shop/index.html', 'en/shop/index.html', 'pl/sklep/index.html'];
for (const page of pages) {
  const html = await readFile('dist/' + page, 'utf8');
  assert.equal((html.match(/<h1(?:\s|>)/g) || []).length, 1, page + ' h1');
  for (const token of ['lang="it"', 'name="description"', 'rel="canonical"', 'og:title', 'twitter:card', 'application/ld+json', 'cookie-banner', 'Trasys S.r.l.'])
    assert.ok(html.includes(token), page + ' ' + token);
  assert.ok(html.includes(prod ? 'index,follow' : 'noindex,nofollow'), page + ' robots');
  assert.ok(!/fotovoltaico/i.test(html), page + ' residuo Fotovoltaico Pro');
  const lang = (page.match(/^(en|pl)\//) || [, 'it'])[1];
  assert.ok(html.includes(`<html lang="${lang}"`), page + ' lang');
  for (const l of ['it', 'en', 'pl', 'x-default']) assert.ok(html.includes(`hreflang="${l}"`), page + ' hreflang ' + l);
  for (const l of ['es', 'fr']) assert.ok(!html.includes(`hreflang="${l}"`), page + ' lingua nascosta ' + l);
  assert.ok(html.includes(`href="${lang === 'it' ? '/punti-di-ritiro/' : lang === 'en' ? '/en/pickup-points/' : '/pl/punkty-odbioru/'}"`), page + ' menu: punti di ritiro');
}
// Checkout in lingua: il modulo passa la lingua al backend
assert.ok((await readFile('dist/pl/paczki/settimana-calabrese/index.html', 'utf8')).includes('name="lang" value="pl"'), 'lingua checkout');
assert.ok((await readFile('dist/pl/paczki/settimana-calabrese/index.html', 'utf8')).includes('value="PL"'), 'Polonia nel checkout');
for (const p of ['en/order/thank-you', 'pl/zamowienie/dziekujemy', 'pl/zamowienie/anulowane', 'ordine/grazie'])
  await readFile(`dist/${p}/index.html`, 'utf8');
// Spagnolo e francese nascosti: nessuna pagina generata
for (const p of ['es', 'fr']) assert.ok(!existsSync(`dist/${p}`), `lingua nascosta generata: ${p}`);
const pack = await readFile('dist/pacchi/settimana-calabrese/index.html', 'utf8');
assert.ok(pack.includes('"@type":"Product"') && pack.includes('"price":"100.00"'), 'Product JSON-LD');
assert.ok(pack.includes('action="/backend/shop/api.php?action=create"'), 'checkout form');
// Punti di ritiro: link in home e mappa collegata all'API dei PUDO
assert.ok((await readFile('dist/index.html', 'utf8')).includes('href="/punti-di-ritiro/"'), 'link punti di ritiro in home');
assert.ok((await readFile('dist/punti-di-ritiro/index.html', 'utf8')).includes('data-pickup-map'), 'mappa punti di ritiro');
// Shop su misura: ordine dal carrello, lingua al backend, catalogo strutturato, link nel menu
const shopHtml = await readFile('dist/shop/index.html', 'utf8');
assert.ok(shopHtml.includes('action="/backend/shop/api.php?action=cart"'), 'shop: modulo ordine carrello');
assert.ok(shopHtml.includes('"@type":"ItemList"') && shopHtml.includes('id="shop-data"'), 'shop: ItemList e dati');
assert.ok((await readFile('dist/pl/sklep/index.html', 'utf8')).includes('name="lang" value="pl"'), 'shop: lingua checkout');
assert.ok((await readFile('dist/index.html', 'utf8')).includes('href="/shop/"'), 'shop: link nel menu');
const robots = await readFile('dist/robots.txt', 'utf8');
assert.match(robots, prod ? /Disallow: \/backend\// : /Disallow: \/\n/);
const sitemap = await readFile('dist/sitemap.xml', 'utf8');
if (prod) assert.match(sitemap, /<loc>https:\/\/upakk\.com\/pacchi\/settimana-calabrese\/<\/loc>/);
else assert.ok(!sitemap.includes('<loc>'), 'sitemap vuota fuori produzione');
console.log('SEO preflight OK (' + (prod ? 'production' : 'staging') + ')');
// Guide SEO: una per argomento, solo in italiano finché non sono tradotte, con Article + BreadcrumbList e link ai pacchi.
for (const g of ['pacco-da-giu', 'pacco-da-giu-in-italia', 'pacco-da-giu-in-polonia', 'prodotti-tipici-calabresi', 'nduja-di-spilinga']) {
  const html = await readFile(`dist/${g}/index.html`, 'utf8');
  assert.equal((html.match(/<h1(?:\s|>)/g) || []).length, 1, g + ' h1');
  assert.ok(html.includes('"@type":"Article"') && html.includes('"@type":"BreadcrumbList"'), g + ' JSON-LD');
  assert.ok(html.includes('rel="alternate" hreflang="it"') && !html.includes('rel="alternate" hreflang="pl"'), g + ' hreflang solo it');
  assert.ok(html.includes(prod ? 'index,follow' : 'noindex,nofollow'), g + ' robots');
  assert.ok(html.includes('href="/shop/"'), g + ' link allo shop');
  assert.ok(!existsSync(`dist/pl/poradniki/${g}`), g + ' non tradotta: nessuna pagina polacca');
  if (prod) assert.match(sitemap, new RegExp(`<loc>https://upakk\\.com/${g}/</loc>`), g + ' in sitemap');
}
assert.ok((await readFile('dist/index.html', 'utf8')).includes('"@type":"WebSite"'), 'WebSite JSON-LD in home');
assert.ok(pack.includes('"@type":"BreadcrumbList"') && pack.includes('"image"'), 'Pack: breadcrumb e immagine');
console.log('Guide SEO OK');
