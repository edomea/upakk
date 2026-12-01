// Ricette e dispensa: contenuti sorgente in italiano. Le pagine nelle altre lingue mostrano il testo italiano
// (lang="it") con canonical sulla versione italiana, finché la pipeline di traduzione non li copre.
import { getCollection, type CollectionEntry } from 'astro:content';
import { env } from '../site';

export type Recipe = CollectionEntry<'ricette'>;
export type Ingredient = CollectionEntry<'dispensa'>;

export async function recipes(): Promise<Recipe[]> {
  return (await getCollection('ricette', ({ data }) => env !== 'production' || !data.draft))
    .sort((a, b) => a.data.title.localeCompare(b.data.title, 'it'));
}

export async function pantry(): Promise<Ingredient[]> {
  return (await getCollection('dispensa')).sort((a, b) => a.data.ordine - b.data.ordine || a.data.nome.localeCompare(b.data.nome, 'it'));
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
export const isoDuration = (min: number) => `PT${Math.floor(min / 60) ? Math.floor(min / 60) + 'H' : ''}${min % 60 ? (min % 60) + 'M' : ''}` .replace(/^PT$/, 'PT0M');
