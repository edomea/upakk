// Contenuti tradotti: il sorgente è sempre l'italiano; se manca la traduzione si mostra l'originale con lang="it".
import type { CollectionEntry } from 'astro:content';
import { type Lang, DEFAULT_LANG } from './config';
import { visibleCampaigns } from '../social/visibility';
import { translationsByKey } from '@edomea/tps-theme/lib/content';

type T = CollectionEntry<'translations'>;
// Racconti: logica comune nel tema TPS.
export { postsFor, type PostView } from '@edomea/tps-theme/lib/content';
const byKey = translationsByKey;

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
