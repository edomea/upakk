import catalog from '../backend/commerce/catalog.json';

export const env = import.meta.env.PUBLIC_DEPLOY_ENV === 'production' ? 'production' : 'staging';
export const site = {
  name: 'uPakk',
  owner: 'Trasys S.r.l.',
  ownerAddress: 'Via San Sisto 34, 24126 Bergamo (BG), Italia',
  origin: 'Cirò Marina (KR), Calabria',
  email: 'info@upakk.com',
  // Numero WhatsApp Business in formato internazionale senza "+", da variabile di build.
  whatsapp: import.meta.env.PUBLIC_WHATSAPP || '',
  social: {
    instagram: import.meta.env.PUBLIC_INSTAGRAM_URL || '',
    facebook: import.meta.env.PUBLIC_FACEBOOK_URL || '',
    tiktok: import.meta.env.PUBLIC_TIKTOK_URL || ''
  },
  // Statistiche di visita: Matomo ospitato da noi, senza cookie. Spente se le variabili mancano o non sono valide.
  stats: {
    url: /^https:\/\/[a-z0-9.-]+\/$/.test(import.meta.env.PUBLIC_MATOMO_URL || '') ? import.meta.env.PUBLIC_MATOMO_URL : '',
    siteId: /^[0-9]{1,6}$/.test(import.meta.env.PUBLIC_MATOMO_SITE_ID || '') ? import.meta.env.PUBLIC_MATOMO_SITE_ID : ''
  },
  // Endpoint del backend PHP (stesso dominio).
  checkoutApi: '/backend/shop/api.php'
};

export type Pack = (typeof catalog.packs)[number];
export const packs: Pack[] = catalog.packs;

// Illustrazioni vettoriali (non il logo): segnaposto finché non arrivano foto reali autorizzate.
const illustrations: Record<string, string> = {
  'settimana-calabrese': '/illustrations/pacco-ricette.svg',
  'aperitivo-amici': '/illustrations/pacco-aperitivo.svg',
  'domenica-in-famiglia': '/illustrations/pacco-dolci.svg',
  'dispensa-di-calabria': '/illustrations/pacco-dispensa.svg'
};
export const packImage = (id: string) => illustrations[id] ?? '/illustrations/pacco-ricette.svg';
export const sizeLabels: Record<string, string> = { regular: 'Regular', medium: 'Medium', XL: 'XL' };

/** Un pacco è acquistabile solo se il catalogo lo consente e, in produzione, con prezzo confermato. */
export const isBuyable = (p: Pack) => p.purchasable && (p.price_confirmed || env !== 'production');
/** Paesi di consegna dal catalogo (codici ISO); i nomi si localizzano con countryName(). */
export const shipTo: string[] = catalog.ship_to;

export function whatsappLink(text: string): string | null {
  if (!/^[0-9]{8,15}$/.test(site.whatsapp)) return null;
  return `https://wa.me/${site.whatsapp}?text=${encodeURIComponent(text)}`;
}

/** Misura delle visite attiva solo con URL e ID sito validi. */
export const statsEnabled = Boolean(site.stats.url && site.stats.siteId);
