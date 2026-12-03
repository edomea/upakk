// Logica condivisa del Social Studio (build Astro e browser). Nessun segreto, nessuna chiamata di rete.
import rules from '../../tps/plugins/tps-newsletter-social/channels.json';

export type ChannelId = 'instagram' | 'facebook' | 'tiktok' | 'whatsapp';
export const CHANNELS: ChannelId[] = ['instagram', 'facebook', 'tiktok', 'whatsapp'];
export const channelRules = rules.channels;
export const toneLint: string[] = rules.tone_lint;

export interface ChannelDraft {
  instagram?: { caption: string; hashtags: string[]; format: string; media: string[] };
  facebook?: { text: string };
  tiktok?: { caption: string; format: string; media: string[] };
  whatsapp?: { text: string };
}
export interface CampaignDraft {
  slug: string; title: string; summary: string; payoff?: string; body?: string;
  cover?: string; cover_alt?: string; packs: string[]; utm_campaign: string; channels: ChannelDraft;
  status?: string; author?: string;
}

/** Lunghezza come la contano le piattaforme più comuni: code point Unicode (emoji = 1+). */
export const charCount = (s: string) => Array.from(s ?? '').length;

export const slugify = (s: string) =>
  s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 40);

export const normalizeHashtag = (h: string) => '#' + h.replace(/^#+/, '').trim();

/** URL della landing con UTM per canale: source = canale, medium = social/messaging. */
export function utmUrl(base: string, slug: string, campaign: string, channel: ChannelId): string {
  const u = new URL(`/campagne/${slug}/`, base);
  u.searchParams.set('utm_source', channel);
  u.searchParams.set('utm_medium', channel === 'whatsapp' ? 'messaging' : 'social');
  u.searchParams.set('utm_campaign', campaign);
  return u.href;
}

/** Testo finale da pubblicare/copiare per canale (Instagram: didascalia + hashtag; link solo dove cliccabile). */
export function channelText(c: CampaignDraft, channel: ChannelId, base: string): string {
  const link = utmUrl(base, c.slug, c.utm_campaign, channel);
  switch (channel) {
    case 'instagram': {
      const ig = c.channels.instagram; if (!ig) return '';
      const tags = (ig.hashtags ?? []).filter(Boolean).map(normalizeHashtag).join(' ');
      return [ig.caption.trim(), tags].filter(Boolean).join('\n\n');
    }
    case 'facebook': return c.channels.facebook ? `${c.channels.facebook.text.trim()}\n\n${link}` : '';
    case 'tiktok': return c.channels.tiktok?.caption.trim() ?? '';
    case 'whatsapp': return c.channels.whatsapp ? `${c.channels.whatsapp.text.trim()}\n\n${link}` : '';
  }
}

export const shareLinks = (c: CampaignDraft, base: string) => ({
  facebook: `https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(utmUrl(base, c.slug, c.utm_campaign, 'facebook'))}`,
  whatsapp: `https://wa.me/?text=${encodeURIComponent(channelText(c, 'whatsapp', base))}`
});

export type Level = 'ok' | 'warn' | 'error';
export interface Issue { level: Level; channel?: ChannelId | 'sito'; text: string }

/** Controlli prima della revisione: limiti tecnici (errore), consigli editoriali e voce del brand (avviso). */
export function lint(c: CampaignDraft, base: string): Issue[] {
  const out: Issue[] = [];
  if (charCount(c.title) < 4 || charCount(c.title) > 70) out.push({ level: 'error', channel: 'sito', text: 'Titolo: da 4 a 70 caratteri.' });
  if (charCount(c.summary) < 20 || charCount(c.summary) > 160) out.push({ level: 'error', channel: 'sito', text: 'Sommario: da 20 a 160 caratteri (diventa la descrizione SEO e social).' });
  if (!/^[a-z0-9-]{3,40}$/.test(c.utm_campaign)) out.push({ level: 'error', channel: 'sito', text: 'Codice campagna UTM: 3–40 caratteri, solo minuscole, numeri e trattini.' });
  if (!/^[a-z0-9-]{3,40}$/.test(c.slug)) out.push({ level: 'error', channel: 'sito', text: 'Indirizzo della landing non valido.' });
  if (c.cover && !c.cover_alt?.trim()) out.push({ level: 'error', channel: 'sito', text: 'Copertina senza testo alternativo.' });
  const active = CHANNELS.filter((k) => c.channels[k]);
  if (active.length === 0) out.push({ level: 'error', text: 'Attiva almeno un canale.' });
  for (const k of active) {
    const r = channelRules[k];
    const text = channelText(c, k, base);
    const n = charCount(text);
    if (n === 0) out.push({ level: 'error', channel: k, text: `${r.label}: testo vuoto.` });
    else if (n > r.hard_max) out.push({ level: 'error', channel: k, text: `${r.label}: ${n} caratteri, il limite è ${r.hard_max}.` });
    else if (n > r.soft_max) out.push({ level: 'warn', channel: k, text: `${r.label}: ${n} caratteri, consigliati al massimo ${r.soft_max}.` });
    if (k === 'instagram') {
      const ig = c.channels.instagram!;
      if ((ig.hashtags?.length ?? 0) > rules.channels.instagram.hashtags_max) out.push({ level: 'error', channel: k, text: `Instagram: al massimo ${rules.channels.instagram.hashtags_max} hashtag.` });
      if (!ig.media?.length) out.push({ level: 'warn', channel: k, text: 'Instagram: serve almeno un\'immagine o un video per pubblicare.' });
      if (ig.media?.some((m) => !/\.(jpe?g|mp4|mov)(\?|$)/i.test(m))) out.push({ level: 'warn', channel: k, text: 'Instagram: per la pubblicazione via API usa immagini JPEG (o video MP4/MOV) su URL pubblico; le illustrazioni SVG vanno esportate.' });
      if (/https?:\/\//.test(ig.caption)) out.push({ level: 'warn', channel: k, text: 'Instagram: i link nella didascalia non sono cliccabili, usa "link in bio".' });
    }
    if (k === 'tiktok' && !c.channels.tiktok?.media?.length) out.push({ level: 'warn', channel: k, text: 'TikTok: serve un video verticale o delle foto per pubblicare.' });
    const low = text.toLowerCase();
    for (const w of toneLint) if (low.includes(w)) out.push({ level: 'warn', channel: k, text: `${r.label}: "${w}" — niente urgenze inventate o promesse non verificate.` });
  }
  return out;
}

/** Frontmatter YAML della campagna per src/content/campagne/<slug>.md (JSON è YAML valido). */
export function toMarkdown(c: CampaignDraft): string {
  const fm: Record<string, unknown> = {
    title: c.title, summary: c.summary, payoff: c.payoff || undefined, status: 'in_revisione', author: c.author || 'Redazione uPakk',
    cover: c.cover || undefined, cover_alt: c.cover_alt || '', packs: c.packs, utm_campaign: c.utm_campaign, channels: c.channels
  };
  const lines = Object.entries(fm).filter(([, v]) => v !== undefined).map(([k, v]) => `${k}: ${JSON.stringify(v)}`);
  return `---\n${lines.join('\n')}\n---\n\n${(c.body ?? '').trim()}\n`;
}

/** Pacchetto per il connettore social del backend (contratto social-package v1). */
export function toPackage(c: CampaignDraft, base: string) {
  return {
    schema: 'upakk.social-package/1',
    campaign: { slug: c.slug, title: c.title, utm_campaign: c.utm_campaign, landing: new URL(`/campagne/${c.slug}/`, base).href },
    posts: CHANNELS.filter((k) => c.channels[k]).map((k) => ({
      channel: k,
      text: channelText(c, k, base),
      format: (c.channels[k] as { format?: string }).format ?? null,
      media: ((c.channels[k] as { media?: string[] }).media ?? []).map((m) => new URL(m, base).href),
      link: utmUrl(base, c.slug, c.utm_campaign, k)
    }))
  };
}
