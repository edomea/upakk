import { getCollection } from 'astro:content';
import { env } from '../site';
/** In produzione solo campagne pubblicate; in staging tutte tranne le ritirate, con stato visibile. */
export const visibleCampaigns = async () =>
  (await getCollection('campagne', ({ data }) => (env === 'production' ? data.status === 'pubblicata' && !data.example : data.status !== 'ritirata')))
    .sort((a, b) => (b.data.published?.valueOf() ?? 0) - (a.data.published?.valueOf() ?? 0));
export const statusLabel: Record<string, [string, string]> = {
  bozza: ['Bozza', 'up-badge-warn'], in_revisione: ['In revisione', 'up-badge-info'], approvata: ['Approvata', 'up-badge-ok'],
  pubblicata: ['Pubblicata', 'up-badge-ok'], ritirata: ['Ritirata', 'up-badge-err']
};
