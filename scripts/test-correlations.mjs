#!/usr/bin/env node
// Correlazioni sito ↔ shop: riconoscimento dei nomi nei testi, link nel testo dopo la build, controllo del catalogo scaricato.
import assert from 'node:assert/strict';
import { readFileSync, existsSync } from 'node:fs';
import { normalize, termVariants, createMatcher, extractRefs, plainFromMarkdown } from '../tps/themes/tps-base/commerce/mentions.mjs';
import { linkPage } from '../tps/themes/tps-base/commerce/shop-links.mjs';
import { validCatalog, mergeCatalog } from './shop-catalog-fetch.mjs';

// Nomi: apostrofi tipografici, maiuscole, varianti con e senza apostrofo iniziale, nomi troppo corti esclusi
assert.equal(normalize('‘Nduja  Calabrese'), "'nduja calabrese");
assert.deepEqual(termVariants("’Nduja").sort(), ["'nduja", 'nduja']);
assert.deepEqual(termVariants('olio'), ['olio']);
assert.deepEqual(termVariants('sal'), []);

const m = createMatcher([
  { term: "'nduja", key: 'fam:nduja' }, { term: 'nduja', key: 'fam:nduja' },
  { term: "'nduja affumicata", key: 'p:nduja-affumicata-180' }, { term: 'nduja affumicata', key: 'p:nduja-affumicata-180' },
  { term: 'cipolla rossa di tropea', key: 'fam:cipolla-di-tropea' }
]);
// La variante (nome più lungo) vince sull'ingrediente generico; gli indici valgono sul testo originale
const t = 'Con la ‘Nduja affumicata e la nduja dolce, più Cipolla  Rossa di Tropea.';
const found = m.find(t);
assert.deepEqual(found.map((f) => f.key), ['p:nduja-affumicata-180', 'fam:nduja', 'fam:cipolla-di-tropea']);
assert.equal(t.slice(found[0].start, found[0].end), '‘Nduja affumicata');
assert.equal(t.slice(found[2].start, found[2].end), 'Cipolla  Rossa di Tropea');
// Confini di parola: niente match dentro altre parole
assert.equal(m.find('le ndujaie e la xnduja').length, 0);

// Riferimenti espliciti nei Markdown, anche con slug tradotti e indirizzi assoluti
const refs = extractRefs('Vedi [la nduja](/dispensa/nduja/) e [the recipe](https://upakk.com/en/recipes/fileja-nduja-en/#x).',
  { dispensa: ['dispensa', 'pantry'], ricette: ['ricette', 'recipes'] }, new Map([['ricette|fileja-nduja-en', 'fileja-alla-nduja']]));
assert.deepEqual([...refs.dispensa], ['nduja']);
assert.deepEqual([...refs.ricette], ['fileja-alla-nduja']);
assert.equal(plainFromMarkdown('Usa la [nduja](/x/) `code` ![img](/a.jpg)').replace(/\s+/g, ' ').trim(), 'Usa la nduja');

// Link nel testo: solo dentro [data-tps-md]/[data-tps-blocks], prima menzione per chiave, mai in titoli o link, lingua della pagina
const hrefs = { it: { 'fam:nduja': '/shop/ingredienti/nduja/', 'p:nduja-affumicata-180': '/shop/prodotti/nduja-affumicata-180/' }, en: { 'fam:nduja': '/en/shop/ingredients/nduja/' } };
const page = (lang, body) => `<!doctype html><html lang="${lang}"><head><title>nduja</title></head><body><nav>nduja</nav><main><div data-tps-md="body">${body}</div></main></body></html>`;
let r = linkPage(page('it', '<h2>La nduja</h2><p>La ‘nduja è buona. Ancora nduja. Anche la nduja affumicata &amp; altro.</p><p><a href="/x/">nduja</a></p>'), m, hrefs, '/ricette/x/');
assert.equal(r.links, 2);
assert.match(r.html, /<h2>La nduja<\/h2>/);
assert.match(r.html, /<p>La <a href="\/shop\/ingredienti\/nduja\/" class="tps-shop-mention" data-shop-link="fam:nduja">‘nduja<\/a> è buona\. Ancora nduja\./);
assert.match(r.html, /<a href="\/shop\/prodotti\/nduja-affumicata-180\/"[^>]*>nduja affumicata<\/a> &amp; altro/);
assert.match(r.html, /<nav>nduja<\/nav>/);
assert.match(r.html, /<a href="\/x\/">nduja<\/a>/);
r = linkPage(page('en', '<p>Spicy nduja.</p>'), m, hrefs, '/en/x/');
assert.match(r.html, /href="\/en\/shop\/ingredients\/nduja\/"/);
// Nessun link verso la pagina stessa; pagina senza testi redazionali invariata
assert.equal(linkPage(page('it', '<p>nduja</p>'), m, hrefs, '/shop/ingredienti/nduja/').links, 0);
const plain = '<html lang="it"><body><p>nduja</p></body></html>';
assert.equal(linkPage(plain, m, hrefs, '/').html, plain);
// Opt-out esplicito di un blocco
assert.equal(linkPage(page('it', '<p data-shop-nolink>nduja</p>'), m, hrefs, '/').links, 0);

// Catalogo scaricato dall'anagrafica: forma valida, slug e distinte coerenti
const ok = { source: 'anagrafica', currency: 'EUR', products: [{ id: 'nduja-200', price_cents: 690, family: 'nduja', alias: { it: ['nduja'] } }], recipes: [{ id: 'box-1', bom: [{ sku: 'nduja-200', qty: 1 }], page: 'fileja-alla-nduja' }] };
assert.ok(validCatalog(ok));
assert.ok(!validCatalog({ ...ok, source: 'repo' }));
assert.ok(!validCatalog({ ...ok, products: [{ ...ok.products[0], family: 'Nduja!' }] }));
assert.ok(!validCatalog({ ...ok, recipes: [{ ...ok.recipes[0], bom: [{ sku: 'altro', qty: 1 }] }] }));
// Unione con il server: si aggiungono solo le schede scritte nell'editor che il repository non ha
const srv = { ...ok, products: [...ok.products.map((p) => ({ ...p, managed: 'repo', price_cents: 1 })), { id: 'solo-editor', price_cents: 500, managed: 'editor' }, { id: 'vecchio-repo', price_cents: 500, managed: 'repo' }],
  recipes: [{ id: 'box-editor', bom: [{ sku: 'solo-editor', qty: 1 }], managed: 'editor' }, { id: 'box-rotto', bom: [{ sku: 'vecchio-repo', qty: 1 }], managed: 'editor' }] };
const merged = mergeCatalog(ok, srv).catalog;
assert.deepEqual(merged.products.map((p) => p.id), ['nduja-200', 'solo-editor']);
assert.equal(merged.products[0].price_cents, 690);
assert.deepEqual(merged.recipes.map((r) => r.id), ['box-1', 'box-editor']);
assert.equal(mergeCatalog(ok, { source: 'repo' }).catalog, ok);
// Catalogo del repository: ogni riferimento punta a una scheda o ricetta esistente (con lo shop in Markdown;
// con il database dei contenuti lo stesso controllo lo fa il registro durante la build, ignorando i riferimenti mancanti).
const shop = JSON.parse(readFileSync(new URL('../backend/commerce/shop.json', import.meta.url), 'utf8'));
const site = JSON.parse(readFileSync(new URL('../backend/catalog/site.json', import.meta.url), 'utf8'));
for (const p of shop.products) if (p.family) assert.ok(existsSync(new URL(`../src/content/${site.family.type}/${p.family}.md`, import.meta.url)), `famiglia di ${p.id}: ${p.family}`);
for (const r of shop.recipes) if (r.page) assert.ok(existsSync(new URL(`../src/content/${site.bundle.page_type}/${r.page}.md`, import.meta.url)), `pagina del box ${r.id}: ${r.page}`);
console.log('correlazioni OK');
