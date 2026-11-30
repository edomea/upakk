// Preventivo UPAKK su misura: invarianti del modello funzionale e parità con il backend PHP.
//   node scripts/test-shop.mjs          verifica (tests/shop-cart.php controlla gli stessi casi lato PHP)
//   node scripts/test-shop.mjs --write  rigenera tests/fixtures/shop-quotes.json dopo una modifica voluta
import assert from 'node:assert/strict';
import { readFile, writeFile } from 'node:fs/promises';
import { quote, itemMl, boxInner } from '../src/lib/shop-quote.js';

const c = JSON.parse(await readFile(new URL('../backend/commerce/shop.json', import.meta.url), 'utf8'));
const many = (type, id, qty) => ({ type, id, qty });
const cases = [
  { name: 'vuoto', cc: 'IT', env: 'staging', lines: [] },
  { name: 'ricetta del titolare', cc: 'IT', env: 'staging', lines: [many('recipe', 'frese-pomodorini-origano', 1)] },
  { name: 'mix due ricette + singolo', cc: 'IT', env: 'staging', lines: [many('recipe', 'fileja-nduja', 1), many('recipe', 'aperitivo-nduja-taralli', 1), many('product', 'olio-evo-bio-500', 1)] },
  { name: 'solo singoli piccoli', cc: 'IT', env: 'staging', lines: [many('product', 'liquirizia-pura', 2), many('product', 'sapone-bergamotto', 1)] },
  { name: 'oltre la capienza', cc: 'IT', env: 'staging', lines: [many('product', 'taralli-finocchietto', 12), many('product', 'frese-integrali', 12)] },
  { name: 'Polonia, XL più basso', cc: 'PL', env: 'staging', lines: [many('recipe', 'frese-pomodorini-origano', 2), many('product', 'tagliere-ulivo', 1)] },
  { name: 'articolo sconosciuto', cc: 'IT', env: 'staging', lines: [many('product', 'inesistente', 1)] },
  { name: 'produzione con prezzi provvisori', cc: 'IT', env: 'production', lines: [many('recipe', 'fileja-nduja', 1)] },
  { name: 'paese non servito', cc: 'FR', env: 'staging', lines: [many('product', 'olio-evo-bio-500', 1)] },
  { name: 'giacenza insufficiente', cc: 'IT', env: 'staging', lines: [many('recipe', 'fileja-nduja', 1), many('product', 'nduja-200', 1)], stock: { 'nduja-200': 1, 'fileja-500': 0 } },
  { name: 'giacenza sufficiente', cc: 'IT', env: 'staging', lines: [many('product', 'nduja-200', 2)], stock: { 'nduja-200': 5 } }
];
const results = cases.map((k) => ({ ...k, expect: quote(c, k.lines, k.cc, k.env, k.stock ?? null) }));
const path = new URL('../tests/fixtures/shop-quotes.json', import.meta.url);
if (process.argv.includes('--write')) { await writeFile(path, JSON.stringify(results, null, 1) + '\n'); console.log('fixture scritta'); process.exit(0); }
const fixture = JSON.parse(await readFile(path, 'utf8'));
assert.deepEqual(results, fixture, 'fixture non aggiornata: rilancia con --write dopo una modifica voluta');

const by = Object.fromEntries(results.map((r) => [r.name, r.expect]));
// Capienza: volume interno meno riserva (XL Italia 630×370×400 mm, riserva 20%)
assert.equal(boxInner(c, 'XL', 'IT').usable_ml, Math.floor((630 * 370 * 400 * 0.8) / 1000));
assert.ok(boxInner(c, 'XL', 'PL').usable_ml < boxInner(c, 'XL', 'IT').usable_ml, 'XL Polonia più piccolo');
assert.equal(itemMl({ size_mm: [100, 100, 100], fragile: true }, c), 1300, 'maggiorazione fragile');
assert.equal(by['vuoto'].ok, false); assert.deepEqual(by['vuoto'].reasons, [{ code: 'empty' }]);
assert.equal(by['ricetta del titolare'].ok, true);
assert.equal(by['ricetta del titolare'].skus.length, 4, 'ricetta espansa in 4 SKU');
// Mix: la stessa 'nduja da due ricette si somma, ma conserva la provenienza
const nduja = by['mix due ricette + singolo'].skus.find((s) => s.sku === 'nduja-200');
assert.equal(nduja.qty, 2); assert.equal(nduja.from.length, 2);
assert.equal(by['mix due ricette + singolo'].ok, true);
assert.equal(by['solo singoli piccoli'].box, 'regular', 'misura più piccola proposta');
assert.equal(by['oltre la capienza'].ok, false); assert.equal(by['oltre la capienza'].box, null, 'nessuna divisione implicita');
assert.ok(by['oltre la capienza'].reasons.some((r) => r.code === 'volume' && r.over_ml > 0));
assert.deepEqual(by['articolo sconosciuto'].reasons.map((r) => r.code), ['unavailable']);
assert.ok(by['produzione con prezzi provvisori'].reasons.some((r) => r.code === 'unconfirmed'));
assert.ok(by['paese non servito'].reasons.some((r) => r.code === 'country'));
assert.deepEqual(by['giacenza insufficiente'].reasons, [{ code: 'stock', id: 'nduja-200', available: 1 }], 'solo i prodotti a lotti contano la giacenza');
assert.equal(by['giacenza sufficiente'].ok, true);
assert.equal(by['giacenza sufficiente'].shops_only, true, "la 'nduja teme il caldo: solo negozi");
assert.equal(by['ricetta del titolare'].shops_only, false);
for (const r of results) assert.equal(r.expect.total_cents, r.expect.subtotal_cents + r.expect.shipping_cents, r.name + ' totale');
console.log('shop quote OK (' + results.length + ' casi)');
