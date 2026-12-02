// Lingue, rotte localizzate e dizionari. Italiano = lingua sorgente, senza prefisso; le altre con /xx/.
import locales from '../../backend/commerce/locales.json';
import it from './locales/it.json';
import en from './locales/en.json';
import es from './locales/es.json';
import fr from './locales/fr.json';
import pl from './locales/pl.json';

export type Lang = 'it' | 'en' | 'es' | 'fr' | 'pl';
/** Lingue pubblicate (enabled in locales.json). Le altre restano nei dizionari ma non generano pagine. */
export const LANGS = (Object.keys(locales.locales) as Lang[]).filter((l) => (locales.locales as Record<string, { enabled?: boolean }>)[l].enabled !== false);
export const DEFAULT_LANG = locales.default as Lang;
export const localeInfo = locales.locales as Record<Lang, { label: string; paypal: string; intl: string; thanks: string; cancelled: string }>;

/** Chiavi di pagina → segmenti URL per lingua. ":param" resta uguale in tutte le lingue (id pacco, slug). */
export type RouteKey = 'home' | 'recipes' | 'recipe' | 'pantry' | 'ingredient' | 'project' | 'credits' | 'calabria' | 'article' | 'newsletter' | 'shop' | 'packs' | 'pack' | 'how' | 'pickup' | 'blog' | 'post' | 'campaigns' | 'campaign' | 'privacy' | 'terms' | 'thanks' | 'cancelled';
const segments: Record<Lang, Record<Exclude<RouteKey, 'thanks' | 'cancelled'>, string>> = {
  it: { home: '', calabria: 'calabria', article: 'calabria/:p', newsletter: 'newsletter', recipes: 'ricette', recipe: 'ricette/:p', pantry: 'dispensa', ingredient: 'dispensa/:p', project: 'il-progetto', credits: 'crediti-foto', shop: 'shop', packs: 'pacchi', pack: 'pacchi/:p', how: 'come-funziona', pickup: 'punti-di-ritiro', blog: 'blog', post: 'blog/:p', campaigns: 'campagne', campaign: 'campagne/:p', privacy: 'privacy', terms: 'condizioni' },
  en: { home: '', calabria: 'calabria', article: 'calabria/:p', newsletter: 'newsletter', recipes: 'recipes', recipe: 'recipes/:p', pantry: 'pantry', ingredient: 'pantry/:p', project: 'the-project', credits: 'photo-credits', shop: 'shop', packs: 'packs', pack: 'packs/:p', how: 'how-it-works', pickup: 'pickup-points', blog: 'stories', post: 'stories/:p', campaigns: 'campaigns', campaign: 'campaigns/:p', privacy: 'privacy', terms: 'terms' },
  es: { home: '', calabria: 'calabria', article: 'calabria/:p', newsletter: 'boletin', recipes: 'recetas', recipe: 'recetas/:p', pantry: 'despensa', ingredient: 'despensa/:p', project: 'el-proyecto', credits: 'creditos-fotos', shop: 'tienda', packs: 'paquetes', pack: 'paquetes/:p', how: 'como-funciona', pickup: 'puntos-de-recogida', blog: 'historias', post: 'historias/:p', campaigns: 'campanas', campaign: 'campanas/:p', privacy: 'privacidad', terms: 'condiciones' },
  fr: { home: '', calabria: 'calabre', article: 'calabre/:p', newsletter: 'lettre', recipes: 'recettes', recipe: 'recettes/:p', pantry: 'garde-manger', ingredient: 'garde-manger/:p', project: 'le-projet', credits: 'credits-photos', shop: 'boutique', packs: 'colis', pack: 'colis/:p', how: 'comment-ca-marche', pickup: 'points-de-retrait', blog: 'recits', post: 'recits/:p', campaigns: 'campagnes', campaign: 'campagnes/:p', privacy: 'confidentialite', terms: 'conditions' },
  pl: { home: '', calabria: 'kalabria', article: 'kalabria/:p', newsletter: 'newsletter', recipes: 'przepisy', recipe: 'przepisy/:p', pantry: 'spizarnia', ingredient: 'spizarnia/:p', project: 'projekt', credits: 'zdjecia', shop: 'sklep', packs: 'paczki', pack: 'paczki/:p', how: 'jak-to-dziala', pickup: 'punkty-odbioru', blog: 'historie', post: 'historie/:p', campaigns: 'kampanie', campaign: 'kampanie/:p', privacy: 'prywatnosc', terms: 'regulamin' }
};

/** URL assoluto di percorso (con slash finale) per una pagina in una lingua. */
export function href(lang: Lang, key: RouteKey, param?: string): string {
  if (key === 'thanks' || key === 'cancelled') return localeInfo[lang][key];
  const seg = segments[lang][key].replace(':p', param ?? '');
  const prefix = lang === DEFAULT_LANG ? '' : `/${lang}`;
  return `${prefix}/${seg}${seg ? '/' : ''}`.replace(/\/{2,}/g, '/') || '/';
}

/** Percorso relativo senza slash iniziale/finale, usato dal dispatcher [...path]. */
export const routePath = (lang: Lang, key: RouteKey, param?: string) => href(lang, key, param).replace(/^\/|\/$/g, '') || undefined;

export const alternates = (key: RouteKey, param?: string, langs: Lang[] = LANGS) =>
  Object.fromEntries(langs.map((l) => [l, href(l, key, param)])) as Partial<Record<Lang, string>>;

const dicts = { it, en, es, fr, pl } as Record<Lang, typeof it>;
type Dict = typeof it;

/** Dizionario della lingua con ripiego sull'italiano per le chiavi mancanti (la pipeline le traduce poi). */
export function dict(lang: Lang): Dict {
  const merge = (a: any, b: any): any => {
    if (Array.isArray(a)) return Array.isArray(b) && b.length === a.length ? b : a;
    if (a && typeof a === 'object') return Object.fromEntries(Object.keys(a).map((k) => [k, merge(a[k], b?.[k])]));
    return typeof b === typeof a && b !== '' ? b : a;
  };
  return lang === DEFAULT_LANG ? dicts.it : merge(dicts.it, dicts[lang]);
}

/** Sostituisce {chiave} nel testo. */
export const fmt = (s: string, vars: Record<string, string | number> = {}) => s.replace(/\{(\w+)\}/g, (m, k) => (k in vars ? String(vars[k]) : m));

export const isMachine = (lang: Lang) => lang !== DEFAULT_LANG && (dicts[lang] as any)._meta?.reviewed !== true;

export const intl = (lang: Lang) => localeInfo[lang].intl;
export const euroIn = (lang: Lang, cents: number) =>
  new Intl.NumberFormat(intl(lang), { style: 'currency', currency: 'EUR', maximumFractionDigits: cents % 100 ? 2 : 0 }).format(cents / 100);
export const countryName = (lang: Lang, code: string) => new Intl.DisplayNames([intl(lang)], { type: 'region' }).of(code) ?? code;
export const listIn = (lang: Lang, items: string[]) => new Intl.ListFormat(intl(lang), { style: 'long', type: 'conjunction' }).format(items);
export const dateIn = (lang: Lang, d: Date) => new Intl.DateTimeFormat(intl(lang), { dateStyle: 'long' }).format(d);
export const ogLocale = (lang: Lang) => intl(lang).replace('-', '_');

/** Testi del pacco nella lingua (il catalogo italiano resta l'unica fonte di prezzi e disponibilità). */
export interface PackText { name: string; short: string; items_label: string; serves: string; contents: string[] }
export function packText(lang: Lang, pack: PackText & { id: string }): PackText {
  const base = { name: pack.name, short: pack.short, items_label: pack.items_label, serves: pack.serves, contents: pack.contents };
  if (lang === DEFAULT_LANG) return base;
  const t = (dicts[lang] as any).catalog?.[pack.id] ?? {};
  return {
    name: t.name || base.name, short: t.short || base.short, items_label: t.items_label || base.items_label, serves: t.serves || base.serves,
    contents: Array.isArray(t.contents) && t.contents.length === base.contents.length ? t.contents : base.contents
  };
}

/** Lingua dalla URL corrente (/en/... → en). */
export const langFromPath = (path: string): Lang => {
  const m = path.match(/^\/([a-z]{2})(\/|$)/);
  return m && (LANGS as string[]).includes(m[1]) ? (m[1] as Lang) : DEFAULT_LANG;
};
