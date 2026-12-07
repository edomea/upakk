// Catalogo dello shop per le pagine statiche e le correlazioni sito ↔ shop.
// Fonte: il catalogo pubblicato dall'anagrafica (src/generated/shop-catalog.json, scaricato prima della build da
// scripts/shop-catalog-fetch.mjs) se c'è; altrimenti i prodotti di prova del repository (backend/commerce/shop.json + testi nei dizionari).
import repo from '../../backend/commerce/shop.json';
import { env, vetrina } from '../site';
import { type Lang, DEFAULT_LANG, dict } from '../i18n/config';

export interface ShopText { name: string; desc: string; format: string; variant?: string; procure?: string[]; ingredients?: string; storage?: string; usage?: string; warnings?: string; materials?: string }
export interface ShopProduct {
  id: string; family: string | null; alias: Partial<Record<Lang, string[]>>; cat: string; pack: string; food: boolean;
  price_cents: number; price_confirmed: boolean; purchasable: boolean; images: string[]; demo: boolean;
  info: Record<string, any>; text: (lang: Lang) => ShopText;
}
export interface ShopBox {
  id: string; recipe: string | null; bom: { sku: string; qty: number }[]; price_cents: number; price_confirmed: boolean;
  serves: number; minutes: number; images: string[]; demo: boolean; text: (lang: Lang) => ShopText;
}

const generated = import.meta.glob('../generated/shop-catalog.json', { eager: true, import: 'default' }) as Record<string, any>;
const published = Object.values(generated)[0];
/** "anagrafica" se le pagine usano il catalogo pubblicato dalla dashboard, "repo" con i prodotti di prova. */
export const catalogSource: 'anagrafica' | 'repo' = published?.source === 'anagrafica' && Array.isArray(published.products) ? 'anagrafica' : 'repo';
const raw: any = catalogSource === 'anagrafica' ? published : repo;
/** Catalogo grezzo (parametri di capienza e spedizione inclusi) per la stima nel browser: stessa fonte delle pagine. */
export const shopRaw: any = raw;

const repoText = (kind: 'product' | 'box', id: string) => (lang: Lang): ShopText => {
  const items = dict(lang).shopItems as Record<string, any>;
  const it = (dict(DEFAULT_LANG).shopItems as Record<string, any>)[id] ?? {};
  const x = items[id] ?? it;
  return { name: x.name ?? id, desc: x.desc ?? '', format: x.format ?? '', variant: x.variant, procure: kind === 'box' ? (Array.isArray(x.procure) ? x.procure : []) : undefined };
};
const pubText = (texts: any) => (lang: Lang): ShopText => {
  const t = { ...(texts?.[DEFAULT_LANG] ?? {}), ...(texts?.[lang] ?? {}) };
  return { name: t.name ?? '', desc: t.desc ?? '', format: t.format ?? '', variant: t.variant, procure: typeof t.procure === 'string' ? t.procure.split('\n').map((s: string) => s.trim()).filter(Boolean) : undefined,
    ingredients: t.ingredients, storage: t.storage, usage: t.usage, warnings: t.warnings, materials: t.materials };
};

export const shopProducts: ShopProduct[] = (raw.products ?? []).map((p: any) => ({
  id: p.id, family: typeof p.family === 'string' && p.family ? p.family : null, alias: p.alias ?? {}, cat: p.cat, pack: p.pack, food: !!p.food,
  price_cents: p.price_cents, price_confirmed: !!p.price_confirmed, purchasable: !!p.purchasable, images: Array.isArray(p.images) ? p.images : [], demo: !!p.demo,
  info: catalogSource === 'anagrafica' ? p : {}, text: catalogSource === 'anagrafica' ? pubText(p.texts) : repoText('product', p.id)
}));
export const shopBoxes: ShopBox[] = (raw.recipes ?? []).map((r: any) => ({
  id: r.id, recipe: typeof r.page === 'string' && r.page ? r.page : null, bom: r.bom ?? [], price_cents: r.price_cents, price_confirmed: !!r.price_confirmed,
  serves: r.serves, minutes: r.minutes, images: Array.isArray(r.images) ? r.images : [], demo: !!r.demo, text: catalogSource === 'anagrafica' ? pubText(r.texts) : repoText('box', r.id)
}));

/** Lo shop esiste in questo sito (staging, sito completo). Sul sito vetrina nessuna pagina né collegamento verso lo shop. */
export const shopOn = !vetrina;
/** In vendita qui: vendibile da solo e, in produzione, con prezzo confermato. */
// In produzione mai i dati di prova (demo), anche se un catalogo di staging finisse per errore nella build.
export const productOnSale = (p: ShopProduct) => shopOn && p.purchasable && (env !== 'production' || (p.price_confirmed && !p.demo));
const byId = new Map(shopProducts.map((p) => [p.id, p]));
export const productById = (id: string) => byId.get(id);
/** Box in vendita: prezzo confermato in produzione e tutti i prodotti del contenuto presenti nel catalogo. */
export const boxOnSale = (b: ShopBox) => shopOn && (env !== 'production' || (b.price_confirmed && !b.demo)) && b.bom.length > 0 && b.bom.every((l) => byId.has(l.sku));
export const productsOnSale = () => shopProducts.filter(productOnSale);
export const boxesOnSale = () => shopBoxes.filter(boxOnSale);
/** Varianti in vendita di un ingrediente della dispensa. */
export const variantsOf = (family: string) => productsOnSale().filter((p) => p.family === family);
export const imageUrl = (f: string) => `/backend/shop/api.php?action=img&f=${encodeURIComponent(f)}`;
