#!/usr/bin/env node
// Catalogo dello shop per la build del sito (pagine dei prodotti e dei box, correlazioni sito ↔ shop).
// Uso: node scripts/shop-catalog-fetch.mjs https://staging.upakk.com
// 1. Se c'è l'istantanea dei file del repository (src/generated/shop-catalog.json, scritta prima da
//    php backend/tools/catalog-run.php snapshot catalog …), quella è la base: il server la caricherà dopo il deploy.
//    Dal catalogo pubblicato sul server si aggiungono solo le schede scritte a mano nell'editor (managed "editor")
//    che il repository non ha: così le pagine coincidono con l'anagrafica dopo il caricamento.
// 2. Senza istantanea del repository: il catalogo pubblicato sul server, se c'è; altrimenti i prodotti di prova
//    di backend/commerce/shop.json.
// Non blocca mai la build. Il file contiene solo dati pubblici (nessun costo o fornitore); la giacenza non si salva.
import { mkdir, writeFile, readFile } from 'node:fs/promises';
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
    if (p.family !== undefined && (typeof p.family !== 'string' || !slug.test(p.family))) return false;
    if (p.alias !== undefined && (typeof p.alias !== 'object' || Array.isArray(p.alias))) return false;
    ids.add(p.id);
  }
  for (const r of c.recipes) {
    if (!r || typeof r.id !== 'string' || !slug.test(r.id) || !Array.isArray(r.bom) || !r.bom.every((l) => ids.has(l?.sku))) return false;
    if (r.page !== undefined && (typeof r.page !== 'string' || !slug.test(r.page))) return false;
  }
  return true;
}

/** Istantanea del repository + schede dell'editor che il repository non ha. */
export function mergeCatalog(repo, server) {
  if (!validCatalog(server)) return { catalog: repo, added: 0 };
  const have = new Set([...repo.products, ...repo.recipes].map((x) => x.id));
  const products = server.products.filter((p) => p.managed === 'editor' && !have.has(p.id));
  const skus = new Set([...repo.products, ...products].map((p) => p.id));
  const recipes = server.recipes.filter((r) => r.managed === 'editor' && !have.has(r.id) && !skus.has(r.id) && r.bom.every((l) => skus.has(l.sku)));
  const cats = new Map([...(repo.categories ?? []), ...(server.categories ?? [])].map((c) => [c.id, c]));
  const catalog = { ...repo, products: [...repo.products, ...products], recipes: [...repo.recipes, ...recipes], categories: [...cats.values()] };
  return { catalog, added: products.length + recipes.length };
}

async function fetchServer() {
  if (!/^https:\/\/[a-z0-9.-]+$/i.test(base)) return null;
  try {
    const res = await fetch(`${base}/backend/shop/api.php?action=catalog`, { signal: AbortSignal.timeout(15000), headers: { Accept: 'application/json' } });
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    const c = await res.json();
    if (c?.source !== 'anagrafica') return null;
    if (!validCatalog(c)) { console.log('::warning::catalogo del server non valido: ignorato'); return null; }
    delete c.stock; // la giacenza cambia di continuo: la legge la pagina dal vivo
    return c;
  } catch (e) {
    console.log(`::warning::catalogo del server non raggiungibile (${e.message})`);
    return null;
  }
}

async function main() {
  let repo = null;
  try { repo = JSON.parse(await readFile(out, 'utf8')); } catch { /* nessuna istantanea del repository */ }
  const server = await fetchServer();
  if (repo && validCatalog(repo)) {
    const { catalog, added } = mergeCatalog(repo, server);
    await writeFile(out, JSON.stringify(catalog));
    console.log(`catalogo shop: file del repository (${repo.products.length} prodotti, ${repo.recipes.length} box)${added ? ` + ${added} schede dall'editor` : ''}`);
    return;
  }
  if (server) {
    await mkdir(dirname(out), { recursive: true });
    await writeFile(out, JSON.stringify(server));
    console.log(`catalogo shop: anagrafica del server v${server.version} (${server.products.length} prodotti, ${server.recipes.length} box)`);
    return;
  }
  console.log('catalogo shop: uso i prodotti di prova del repository (backend/commerce/shop.json)');
}

if (process.argv[1] && fileURLToPath(import.meta.url) === process.argv[1]) await main();
