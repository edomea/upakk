// Racconti (collezione "blog") nella lingua richiesta: il sorgente è la lingua principale; senza traduzione si mostra l'originale.
import { getCollection, type CollectionEntry } from 'astro:content';
import config from '@project/tps.config';
import { i18n } from '@project/i18n/config';

type Tr = CollectionEntry<'translations'>;

export interface PostView {
  id: string; lang: string; title: string; description: string; published: Date; updated?: Date; draft: boolean; author: string;
  entry: CollectionEntry<'blog'> | Tr; machine: boolean;
}

/** Traduzione di un contenuto: chiave "<collezione>/<lingua>/<id sorgente>". */
export async function translationsByKey() {
  const all = await getCollection('translations');
  return new Map(all.map((t) => [`${t.data.kind}/${t.data.lang}/${t.data.source}`, t]));
}

export async function postsFor(lang: string): Promise<PostView[]> {
  const tr = await translationsByKey();
  return (await getCollection('blog', ({ data }) => config.env !== 'production' || !data.draft))
    .sort((a, b) => b.data.published.valueOf() - a.data.published.valueOf())
    .map((p) => {
      const t = lang === i18n.DEFAULT_LANG ? undefined : tr.get(`blog/${lang}/${p.id}`);
      return {
        id: p.id, lang: t ? lang : i18n.DEFAULT_LANG, title: t?.data.title ?? p.data.title, description: t?.data.description ?? p.data.description,
        published: p.data.published, updated: p.data.updated, draft: p.data.draft, author: p.data.author,
        entry: t ?? p, machine: !!t && !t.data.reviewed
      };
    });
}
