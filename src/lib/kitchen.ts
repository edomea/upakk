// Ricette e dispensa: sorgente in italiano, traduzioni in src/content/translations/<ricette|dispensa>/<lingua>/<id>.md.
// Senza traduzione la pagina mostra l'italiano (lang="it") con canonical sulla versione italiana.
import { getCollection, type CollectionEntry } from 'astro:content';
import { env } from '../site';
import { type Lang, DEFAULT_LANG, LANGS } from '../i18n/config';

export type Recipe = CollectionEntry<'ricette'>;
export type Ingredient = CollectionEntry<'dispensa'>;
export type Article = CollectionEntry<'calabria'>;
type Tr = CollectionEntry<'translations'>;

let trCache: Map<string, Tr> | undefined;
async function tr(kind: 'ricette' | 'dispensa' | 'calabria', lang: Lang, id: string): Promise<Tr | undefined> {
  if (lang === DEFAULT_LANG) return undefined;
  trCache ??= new Map((await getCollection('translations')).map((t) => [`${t.data.kind}/${t.data.lang}/${t.data.source}`, t]));
  return trCache.get(`${kind}/${lang}/${id}`);
}

export async function recipes(): Promise<Recipe[]> {
  return (await getCollection('ricette', ({ data }) => env !== 'production' || !data.draft))
    .sort((a, b) => a.data.title.localeCompare(b.data.title, 'it'));
}

export async function pantry(): Promise<Ingredient[]> {
  return (await getCollection('dispensa')).sort((a, b) => a.data.ordine - b.data.ordine || a.data.nome.localeCompare(b.data.nome, 'it'));
}

/** Testi della ricetta nella lingua richiesta (con ripiego sull'italiano). */
export async function recipeText(r: Recipe, lang: Lang) {
  const t = await tr('ricette', lang, r.id);
  const d = r.data;
  return {
    lang: (t ? lang : DEFAULT_LANG) as Lang, translated: !!t, machine: !!t && !t.data.reviewed, entry: (t ?? r) as Recipe | Tr,
    title: t?.data.title ?? d.title, description: t?.data.description ?? d.description, zona: t?.data.zona ?? d.zona, stagione: t?.data.stagione ?? d.stagione,
    ingredienti: d.ingredienti.map((i, n) => ({ ...i, ...(t?.data.ingredienti?.length === d.ingredienti.length ? t.data.ingredienti[n] : {}) })),
    da_casa: t?.data.da_casa?.length === d.da_casa.length ? t.data.da_casa : d.da_casa,
    passi: t?.data.passi?.length === d.passi.length ? t.data.passi : d.passi
  };
}

/** Testi della scheda della dispensa nella lingua richiesta (con ripiego sull'italiano). */
export async function ingredientText(p: Ingredient, lang: Lang) {
  const t = await tr('dispensa', lang, p.id);
  const d = p.data;
  return {
    lang: (t ? lang : DEFAULT_LANG) as Lang, translated: !!t, machine: !!t && !t.data.reviewed, entry: (t ?? p) as Ingredient | Tr,
    title: t?.data.title ?? d.title, nome: t?.data.nome ?? d.nome, description: t?.data.description ?? d.description,
    zona: t?.data.zona ?? d.zona, conservazione: t?.data.conservazione ?? d.conservazione
  };
}

/** Lingue in cui una ricetta o scheda esiste davvero (italiano + traduzioni). */
export async function langsOf(kind: 'ricette' | 'dispensa' | 'calabria', id: string): Promise<Lang[]> {
  const out: Lang[] = [];
  for (const l of LANGS) if (l === DEFAULT_LANG || (await tr(kind, l, id))) out.push(l);
  return out;
}

/** Ricette che usano un ingrediente della dispensa. */
export async function recipesUsing(slug: string): Promise<Recipe[]> {
  return (await recipes()).filter((r) => r.data.ingredienti.some((i) => i.dispensa === slug));
}

/** Correlate dichiarate, poi completate con ricette dello stesso tipo, fino a 3. */
export async function relatedTo(r: Recipe, n = 3): Promise<Recipe[]> {
  const all = await recipes();
  const byId = new Map(all.map((x) => [x.id, x]));
  const out = r.data.correlate.map((id) => byId.get(id)).filter((x): x is Recipe => !!x);
  for (const x of all) if (out.length < n && x.id !== r.id && !out.includes(x) && x.data.tipo === r.data.tipo) out.push(x);
  for (const x of all) if (out.length < n && x.id !== r.id && !out.includes(x)) out.push(x);
  return out.slice(0, n);
}

export const totalMinutes = (r: Recipe) => r.data.preparazione_min + r.data.cottura_min;
export const isoDuration = (min: number) => `PT${Math.floor(min / 60) ? Math.floor(min / 60) + 'H' : ''}${min % 60 ? (min % 60) + 'M' : ''}`.replace(/^PT$/, 'PT0M');

/** Articoli del portale sulla Calabria, dal più recente. */
export async function articles(): Promise<Article[]> {
  return (await getCollection('calabria', ({ data }) => env !== 'production' || !data.draft))
    .sort((a, b) => b.data.published.getTime() - a.data.published.getTime() || a.data.title.localeCompare(b.data.title, 'it'));
}

/** Testi dell'articolo nella lingua richiesta (con ripiego sull'italiano). */
export async function articleText(a: Article, lang: Lang) {
  const t = await tr('calabria', lang, a.id);
  return { lang: (t ? lang : DEFAULT_LANG) as Lang, translated: !!t, machine: !!t && !t.data.reviewed, entry: (t ?? a) as Article | Tr,
    title: t?.data.title ?? a.data.title, description: t?.data.description ?? a.data.description };
}

export const SECTIONS = ['tradizioni', 'luoghi', 'percorsi', 'storia', 'nel-mondo', 'vivere'] as const;
