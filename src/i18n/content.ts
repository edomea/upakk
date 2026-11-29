// Contenuti tradotti: il sorgente è sempre l'italiano; se manca la traduzione si mostra l'originale con lang="it".
import { getCollection, type CollectionEntry } from 'astro:content';
import { env } from '../site';
import { type Lang, DEFAULT_LANG } from './config';
import { visibleCampaigns } from '../social/visibility';

type T = CollectionEntry<'translations'>;
const byKey = async () => {
  const all = await getCollection('translations');
  return new Map(all.map((t) => [`${t.data.kind}/${t.data.lang}/${t.data.source}`, t]));
};

export interface PostView {
  id: string; lang: Lang; title: string; description: string; published: Date; updated?: Date; draft: boolean; author: string;
  entry: CollectionEntry<'blog'> | T; machine: boolean;
}
export async function postsFor(lang: Lang): Promise<PostView[]> {
  const tr = await byKey();
  return (await getCollection('blog', ({ data }) => env !== 'production' || !data.draft))
    .sort((a, b) => b.data.published.valueOf() - a.data.published.valueOf())
    .map((p) => {
      const t = lang === DEFAULT_LANG ? undefined : tr.get(`blog/${lang}/${p.id}`);
      return {
        id: p.id, lang: t ? lang : DEFAULT_LANG, title: t?.data.title ?? p.data.title, description: t?.data.description ?? p.data.description,
        published: p.data.published, updated: p.data.updated, draft: p.data.draft, author: p.data.author,
        entry: t ?? p, machine: !!t && !t.data.reviewed
      };
    });
}

export interface CampaignView {
  id: string; lang: Lang; data: CollectionEntry<'campagne'>['data']; title: string; summary: string; payoff?: string; cover_alt: string;
  entry: CollectionEntry<'campagne'> | T; machine: boolean;
}
export async function campaignsFor(lang: Lang): Promise<CampaignView[]> {
  const tr = await byKey();
  return (await visibleCampaigns()).map((c) => {
    const t = lang === DEFAULT_LANG ? undefined : tr.get(`campagne/${lang}/${c.id}`);
    return {
      id: c.id, lang: t ? lang : DEFAULT_LANG, data: c.data, title: t?.data.title ?? c.data.title, summary: t?.data.summary ?? c.data.summary,
      payoff: t?.data.payoff ?? c.data.payoff, cover_alt: t?.data.cover_alt ?? c.data.cover_alt, entry: t ?? c, machine: !!t && !t.data.reviewed
    };
  });
}
