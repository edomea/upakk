#!/usr/bin/env node
// Scarica il catalogo pubblicato dall'anagrafica prodotti (Core) prima della build dello shop:
// le pagine statiche dei prodotti e dei box e le correlazioni sito ↔ shop usano gli stessi dati del carrello.
// Uso: node scripts/shop-catalog-fetch.mjs https://staging.upakk.com
// Non blocca mai la build: se il catalogo non c'è, non è valido o il server non risponde, restano i prodotti
// del repository (backend/commerce/shop.json). Il file contiene solo dati pubblici (nessun costo o fornitore).
import { mkdir, writeFile, rm } from 'node:fs/promises';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const out = join(dirname(fileURLToPath(import.meta.url)), '..', 'src', 'generated', 'shop-catalog.json');
const base = (process.argv[2] || process.env.PUBLIC_SITE_URL || '').replace(/\/+$/, '');
const slug = /^[a-z0-9-]{2,80}$/;

/** Controllo di forma minimo: lo stesso contratto validato dal Core (shopCatalogValidate). */
export function validCatalog(c) {
  if (!c || c.source !== 'anagrafica' || c.currency !== 'EUR' || !Array.isArray(c.products) || !Array.isArray(c.recipes)) return false;
  const ids = new Set();
  for (const p of c.products) {
    if (!p || typeof p.id !== 'string' || !slug.test(p.id) || ids.has(p.id) || !Number.isInteger(p.price_cents)) return false;
    if (p.dispensa !== undefined && (typeof p.dispensa !== 'string' || !slug.test(p.dispensa))) return false;
    if (p.alias !== undefined && (typeof p.alias !== 'object' || Array.isArray(p.alias))) return false;
    ids.add(p.id);
  }
  for (const r of c.recipes) {
    if (!r || typeof r.id !== 'string' || !slug.test(r.id) || !Array.isArray(r.bom) || !r.bom.every((l) => ids.has(l?.sku))) return false;
    if (r.ricetta !== undefined && (typeof r.ricetta !== 'string' || !slug.test(r.ricetta))) return false;
  }
  return true;
}

async function main() {
  await rm(out, { force: true });
  if (!/^https:\/\/[a-z0-9.-]+$/i.test(base)) { console.log('catalogo shop: nessun indirizzo, uso i prodotti del repository'); return; }
  try {
    const res = await fetch(`${base}/backend/shop/api.php?action=catalog`, { signal: AbortSignal.timeout(15000), headers: { Accept: 'application/json' } });
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    const c = await res.json();
    if (c?.source !== 'anagrafica') { console.log('catalogo shop: anagrafica non pubblicata, uso i prodotti del repository'); return; }
    if (!validCatalog(c)) { console.log('::warning::catalogo shop non valido: uso i prodotti del repository'); return; }
    delete c.stock; // la giacenza cambia di continuo: la legge la pagina dal vivo
    await mkdir(dirname(out), { recursive: true });
    await writeFile(out, JSON.stringify(c));
    console.log(`catalogo shop: anagrafica v${c.version} (${c.products.length} prodotti, ${c.recipes.length} box)`);
  } catch (e) {
    console.log(`::warning::catalogo shop non raggiungibile (${e.message}): uso i prodotti del repository`);
  }
}

if (process.argv[1] && fileURLToPath(import.meta.url) === process.argv[1]) await main();
