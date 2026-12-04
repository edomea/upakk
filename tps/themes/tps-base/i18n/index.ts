/**
 * Motore delle lingue del tema TPS: lingue attive, indirizzi localizzati, dizionari con ripiego sulla lingua principale,
 * formattazione (date, valute, elenchi). Il progetto fornisce solo i dati (createI18n) nel suo src/i18n/config.ts.
 * La lingua principale non ha prefisso negli indirizzi; le altre usano /xx/.
 */
export interface LocaleInfo { label: string; intl: string; enabled?: boolean; [extra: string]: unknown }

export interface I18nConfig<L extends string, K extends string, D extends Record<string, any>> {
  defaultLang: L;
  locales: Record<L, LocaleInfo>;
  /** Chiave di pagina → segmento URL per lingua; ":p" = parametro (slug, id). */
  segments: Record<L, Partial<Record<K, string>>>;
  dictionaries: Record<L, D>;
  /** Indirizzi fuori dal sistema dei segmenti (es. pagine gestite da un servizio esterno). */
  external?: (lang: L, key: K) => string | undefined;
}

export function createI18n<L extends string, K extends string, D extends Record<string, any>>(cfg: I18nConfig<L, K, D>) {
  const DEFAULT_LANG = cfg.defaultLang;
  const LANGS = (Object.keys(cfg.locales) as L[]).filter((l) => cfg.locales[l].enabled !== false);
  const localeInfo = cfg.locales;

  /**
   * Indirizzi tradotti dei contenuti ("lang|chiave|slug italiano" → slug nella lingua), registrati dal progetto prima
   * della build delle pagine (setLocalSlugs). Senza registrazione lo slug è lo stesso in tutte le lingue.
   */
  let localSlugs: ReadonlyMap<string, string> = new Map();
  const setLocalSlugs = (map: ReadonlyMap<string, string>) => { localSlugs = map; };
  const localSlug = (lang: L, key: K, param: string) => localSlugs.get(`${lang}|${key}|${param}`) ?? param;

  /** URL assoluto di percorso (con slash finale) per una pagina in una lingua. */
  function href(lang: L, key: K, param?: string): string {
    const ext = cfg.external?.(lang, key);
    if (ext !== undefined) return ext;
    const raw = cfg.segments[lang][key];
    if (raw === undefined) throw new Error(`tps-theme: pagina "${key}" senza indirizzo in ${lang}`);
    const seg = raw.replace(':p', param === undefined ? '' : localSlug(lang, key, param));
    const prefix = lang === DEFAULT_LANG ? '' : `/${lang}`;
    return `${prefix}/${seg}${seg ? '/' : ''}`.replace(/\/{2,}/g, '/') || '/';
  }
  /** Percorso relativo senza slash iniziale/finale, per il dispatcher [...path]. */
  const routePath = (lang: L, key: K, param?: string) => href(lang, key, param).replace(/^\/|\/$/g, '') || undefined;
  const alternates = (key: K, param?: string, langs: L[] = LANGS) =>
    Object.fromEntries(langs.map((l) => [l, href(l, key, param)])) as Partial<Record<L, string>>;

  /** Dizionario della lingua con ripiego sulla lingua principale per le chiavi mancanti. */
  function dict(lang: L): D {
    const merge = (a: any, b: any): any => {
      if (Array.isArray(a)) return Array.isArray(b) && b.length === a.length ? b : a;
      if (a && typeof a === 'object') return Object.fromEntries(Object.keys(a).map((k) => [k, merge(a[k], b?.[k])]));
      return typeof b === typeof a && b !== '' ? b : a;
    };
    return lang === DEFAULT_LANG ? cfg.dictionaries[DEFAULT_LANG] : merge(cfg.dictionaries[DEFAULT_LANG], cfg.dictionaries[lang]);
  }
  /** Sostituisce {chiave} nel testo. */
  const fmt = (s: string, vars: Record<string, string | number> = {}) => s.replace(/\{(\w+)\}/g, (m, k) => (k in vars ? String(vars[k]) : m));
  /** Lingua con testi tradotti automaticamente e non ancora rivisti. */
  const isMachine = (lang: L) => lang !== DEFAULT_LANG && (cfg.dictionaries[lang] as any)?._meta?.reviewed !== true;
  const intl = (lang: L) => localeInfo[lang].intl;
  const euroIn = (lang: L, cents: number) =>
    new Intl.NumberFormat(intl(lang), { style: 'currency', currency: 'EUR', maximumFractionDigits: cents % 100 ? 2 : 0 }).format(cents / 100);
  const countryName = (lang: L, code: string) => new Intl.DisplayNames([intl(lang)], { type: 'region' }).of(code) ?? code;
  const listIn = (lang: L, items: string[]) => new Intl.ListFormat(intl(lang), { style: 'long', type: 'conjunction' }).format(items);
  // Data finta dei modelli del Core (lib/model.ts): segnaposto, il Core la formatta come Intl.
  const dateIn = (lang: L, d: Date) => ((d as any)?.__tps ? `__tps_${(d as any).__tps}_long__` : new Intl.DateTimeFormat(intl(lang), { dateStyle: 'long' }).format(d));
  const ogLocale = (lang: L) => intl(lang).replace('-', '_');
  /** Lingua dalla URL corrente (/en/... → en). */
  const langFromPath = (path: string): L => {
    const m = path.match(/^\/([a-z]{2})(\/|$)/);
    return m && (LANGS as string[]).includes(m[1]) ? (m[1] as L) : DEFAULT_LANG;
  };
  return { DEFAULT_LANG, LANGS, localeInfo, setLocalSlugs, localSlug, href, routePath, alternates, dict, fmt, isMachine, intl, euroIn, countryName, listIn, dateIn, ogLocale, langFromPath };
}
