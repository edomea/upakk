// Registro delle correlazioni sito ↔ shop (docs/shop-correlazioni.md).
// Regola del titolare (06/12/2026): se un prodotto o un box compare in qualunque pagina del sito, quella pagina è collegata
// allo shop, e la pagina dello shop è collegata a tutte le pagine dove compare. Le varianti di un ingrediente della dispensa
// (es. più 'nduja) valgono per ogni pagina che nomina l'ingrediente; una variante nominata in modo specifico vale per sé.
// Come si riconosce un prodotto in una pagina:
//   - riferimenti espliciti: ingredienti della ricetta (dispensa: …), link alle schede della dispensa e alle ricette;
//   - nomi nel testo: nome della scheda della dispensa (tutte le lingue) e alias della variante (catalogo).
import { getCollection } from 'astro:content';
import { recipes, pantry, articles, recipeText, ingredientText, articleText } from './kitchen';
import { postsFor, pagesFor } from '@edomea/tps-theme/lib/content';
import { localSlugs } from './slugs';
import { type ShopProduct, type ShopBox, productsOnSale, boxesOnSale, productById, shopOn } from './shop-catalog';
import { createMatcher, extractRefs, plainFromMarkdown, termVariants } from '@edomea/tps-theme/commerce/mentions.mjs';
import { type Lang, type RouteKey, LANGS, DEFAULT_LANG, dict, fmt, href, routePath } from '../i18n/config';

export type PageKind = 'ricette' | 'dispensa' | 'calabria' | 'blog' | 'pages';
export const KIND_ROUTE: Record<PageKind, RouteKey> = { ricette: 'recipe', dispensa: 'ingredient', calabria: 'article', blog: 'post', pages: 'page' };
export interface PageRef { kind: PageKind; id: string }
export interface PageLinks { families: Set<string>; products: Set<string>; boxes: Set<string> }
interface Registry {
  pages: Map<string, PageLinks>;
  byProduct: Map<string, Set<string>>; byFamily: Map<string, Set<string>>; byBox: Map<string, Set<string>>;
  familyNames: Map<string, string>; terms: { term: string; key: string }[];
}

const keyOf = (r: PageRef) => `${r.kind}/${r.id}`;
const refOf = (k: string): PageRef => { const i = k.indexOf('/'); return { kind: k.slice(0, i) as PageKind, id: k.slice(i + 1) }; };
const add = (m: Map<string, Set<string>>, k: string, v: string) => { if (!m.has(k)) m.set(k, new Set()); m.get(k)!.add(v); };

/** Segmenti URL della dispensa e delle ricette in tutte le lingue (per riconoscere i link nei Markdown). */
function segmentsFor(): { dispensa: string[]; ricette: string[] } {
  const seg = (key: RouteKey) => [...new Set(LANGS.map((l) => routePath(l, key, 'x').split('/').slice(-2, -1)[0]))].filter(Boolean);
  return { dispensa: seg('ingredient'), ricette: seg('recipe') };
}

let cache: Promise<Registry> | undefined;
export function registry(): Promise<Registry> { return (cache ??= build()); }

async function build(): Promise<Registry> {
  const reg: Registry = { pages: new Map(), byProduct: new Map(), byFamily: new Map(), byBox: new Map(), familyNames: new Map(), terms: [] };
  if (!shopOn) return reg;
  const onSale = productsOnSale();
  const boxes = boxesOnSale();
  const families = new Set(onSale.map((p) => p.family).filter((f): f is string => !!f));
  const trs = await getCollection('translations');
  const trOf = (kind: string, id: string) => trs.filter((t) => t.data.kind === kind && t.data.source === id);

  // Nomi da riconoscere: schede della dispensa con varianti in vendita (tutte le lingue) e alias delle varianti.
  const pan = await pantry();
  for (const p of pan) {
    if (!families.has(p.id)) continue;
    reg.familyNames.set(p.id, p.data.nome);
    const names = [p.data.nome, ...trOf('dispensa', p.id).map((t) => (t.data as any).nome).filter(Boolean)];
    for (const n of names) for (const term of termVariants(n)) reg.terms.push({ term, key: `fam:${p.id}` });
  }
  for (const p of onSale) for (const list of Object.values(p.alias ?? {})) for (const a of list ?? []) for (const term of termVariants(a)) reg.terms.push({ term, key: `p:${p.id}` });
  const matcher = createMatcher(reg.terms);

  // Slug tradotti → id italiano, per i link alle schede scritti nelle altre lingue.
  const slugToId = new Map<string, string>();
  for (const [k, slug] of localSlugs) {
    const [, route, id] = k.split('|');
    if (route === 'ingredient') slugToId.set(`dispensa|${slug}`, id);
    if (route === 'recipe') slugToId.set(`ricette|${slug}`, id);
  }
  const segments = segmentsFor();

  const scan = (ref: PageRef, texts: string[], bodies: string[], explicit: { dispensa?: string[]; ricette?: string[] } = {}) => {
    const links: PageLinks = { families: new Set(), products: new Set(), boxes: new Set() };
    const fams = new Set(explicit.dispensa ?? []);
    const recs = new Set(explicit.ricette ?? []);
    for (const b of bodies) { const r = extractRefs(b, segments, slugToId); r.dispensa.forEach((x) => fams.add(x)); r.ricette.forEach((x) => recs.add(x)); }
    for (const t of [...texts, ...bodies.map(plainFromMarkdown)]) for (const key of matcher.keys(t)) {
      if (key.startsWith('fam:')) fams.add(key.slice(4));
      else if (key.startsWith('p:')) links.products.add(key.slice(2));
    }
    for (const f of fams) if (families.has(f)) links.families.add(f);
    for (const b of boxes) if (b.recipe && recs.has(b.recipe)) links.boxes.add(b.id);
    if (!links.families.size && !links.products.size && !links.boxes.size) return;
    const k = keyOf(ref);
    reg.pages.set(k, links);
    for (const f of links.families) { add(reg.byFamily, f, k); for (const p of onSale) if (p.family === f) add(reg.byProduct, p.id, k); }
    for (const p of links.products) add(reg.byProduct, p, k);
    for (const b of links.boxes) add(reg.byBox, b, k);
  };

  const bodyOf = (e: any) => (typeof e?.body === 'string' ? e.body : '');
  for (const r of await recipes()) {
    const tr = trOf('ricette', r.id);
    const d = r.data;
    scan({ kind: 'ricette', id: r.id },
      [d.title, d.description, ...d.ingredienti.map((i) => i.nome), ...d.passi, ...tr.flatMap((t: any) => [t.data.title, t.data.description, ...(t.data.ingredienti ?? []).map((i: any) => i.nome), ...(t.data.passi ?? [])])],
      [bodyOf(r), ...tr.map(bodyOf)],
      { dispensa: d.ingredienti.map((i) => i.dispensa).filter((x): x is string => !!x), ricette: [r.id] });
  }
  for (const p of pan) {
    const tr = trOf('dispensa', p.id);
    scan({ kind: 'dispensa', id: p.id }, [p.data.title, p.data.description, ...tr.map((t: any) => t.data.title)], [bodyOf(p), ...tr.map(bodyOf)], { dispensa: [p.id] });
  }
  for (const a of await articles()) {
    const tr = trOf('calabria', a.id);
    scan({ kind: 'calabria', id: a.id }, [a.data.title, a.data.description, ...tr.map((t: any) => t.data.title)], [bodyOf(a), ...tr.map(bodyOf)]);
  }
  for (const p of await postsFor(DEFAULT_LANG)) {
    const tr = trOf('blog', p.id);
    scan({ kind: 'blog', id: p.id }, [p.title, p.description ?? '', ...tr.map((t: any) => t.data.title)], [bodyOf(p.entry), ...tr.map(bodyOf)]);
  }
  for (const p of await pagesFor(DEFAULT_LANG)) {
    if (p.draft || p.noindex) continue;
    const tr = trOf('pages', p.id);
    scan({ kind: 'pages', id: p.id }, [p.title, p.description ?? '', ...tr.map((t: any) => t.data.title)], [bodyOf(p.entry), ...tr.map(bodyOf)]);
  }
  return reg;
}

/** Prodotti e box da mostrare su una pagina del sito: box, poi varianti degli ingredienti nominati, poi varianti nominate da sole. */
export async function shopItemsFor(ref: PageRef): Promise<{ boxes: ShopBox[]; products: ShopProduct[] }> {
  const links = (await registry()).pages.get(keyOf(ref));
  if (!links) return { boxes: [], products: [] };
  const boxes = boxesOnSale().filter((b) => links.boxes.has(b.id));
  const products: ShopProduct[] = [];
  for (const f of links.families) for (const p of productsOnSale()) if (p.family === f && !products.includes(p)) products.push(p);
  for (const id of links.products) { const p = productById(id); if (p && !products.includes(p)) products.push(p); }
  return { boxes, products };
}

/** Pagine del sito che parlano di un prodotto, di un box o di un ingrediente (in ordine: ricette, dispensa, articoli, racconti, pagine). */
export async function pagesAbout(target: { product?: string; box?: string; family?: string }): Promise<PageRef[]> {
  const reg = await registry();
  const set = target.product ? reg.byProduct.get(target.product) : target.box ? reg.byBox.get(target.box) : reg.byFamily.get(target.family ?? '');
  const order: PageKind[] = ['ricette', 'dispensa', 'calabria', 'blog', 'pages'];
  return [...(set ?? [])].map(refOf).sort((a, b) => order.indexOf(a.kind) - order.indexOf(b.kind) || a.id.localeCompare(b.id));
}

/** Titolo e indirizzo di una pagina del sito nella lingua richiesta. */
export async function pageInfo(ref: PageRef, lang: Lang): Promise<{ title: string; href: string; lang: Lang }> {
  if (ref.kind === 'ricette') { const r = (await recipes()).find((x) => x.id === ref.id)!; const x = await recipeText(r, lang); return { title: x.title, href: href(lang, 'recipe', ref.id), lang: x.lang }; }
  if (ref.kind === 'dispensa') { const p = (await pantry()).find((x) => x.id === ref.id)!; const x = await ingredientText(p, lang); return { title: x.nome, href: href(lang, 'ingredient', ref.id), lang: x.lang }; }
  if (ref.kind === 'calabria') { const a = (await articles()).find((x) => x.id === ref.id)!; const x = await articleText(a, lang); return { title: x.title, href: href(lang, 'article', ref.id), lang: x.lang }; }
  if (ref.kind === 'blog') { const p = (await postsFor(lang)).find((x) => x.id === ref.id)!; return { title: p.title, href: href(lang, 'post', ref.id), lang: p.lang as Lang }; }
  const p = (await pagesFor(lang)).find((x) => x.id === ref.id)!;
  return { title: p.title, href: href(lang, 'page', ref.id), lang: p.lang as Lang };
}

/** Nome del box: "Int' u Pakk – <ricetta>" se nasce da una ricetta del sito, altrimenti il nome del catalogo. */
export async function boxName(b: ShopBox, lang: Lang): Promise<string> {
  if (b.recipe) {
    const r = (await recipes()).find((x) => x.id === b.recipe);
    if (r) return fmt(dict(lang).shopLinks.boxName, { recipe: (await recipeText(r, lang)).title.split(',')[0].trim() });
  }
  return b.text(lang).name;
}

/** Nome dell'ingrediente (scheda della dispensa) nella lingua. */
export async function familyName(id: string, lang: Lang): Promise<string> {
  const p = (await pantry()).find((x) => x.id === id);
  return p ? (await ingredientText(p, lang)).nome : id;
}

/** Indirizzo dello shop per un nome riconosciuto nel testo: variante → pagina prodotto; ingrediente → sua unica variante o pagina dell'ingrediente. */
export function shopHrefForKey(key: string, lang: Lang): string | null {
  if (key.startsWith('p:')) return href(lang, 'shopProduct', key.slice(2));
  if (key.startsWith('fam:')) {
    const v = productsOnSale().filter((p) => p.family === key.slice(4));
    if (v.length === 1) return href(lang, 'shopProduct', v[0].id);
    if (v.length > 1) return href(lang, 'shopFamily', key.slice(4));
  }
  return null;
}

/** Ingredienti con varianti in vendita (pagine /shop/ingredienti/<id>/). */
export async function familiesOnSale(): Promise<string[]> { return [...(await registry()).familyNames.keys()]; }

export { keyOf, refOf };
