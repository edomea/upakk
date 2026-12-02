import catalog from '../backend/commerce/catalog.json';

export const env = import.meta.env.PUBLIC_DEPLOY_ENV === 'production' ? 'production' : 'staging';
/**
 * Modalità del sito. "vetrina" = sito pubblico di divulgazione (home, ricette, dispensa, progetto, racconti, privacy):
 * niente shop, pacchi, punti di ritiro, campagne, backend. "completo" = tutto (staging).
 */
export const mode: 'vetrina' | 'completo' = import.meta.env.PUBLIC_SITE_MODE === 'vetrina' ? 'vetrina' : 'completo';
export const vetrina = mode === 'vetrina';
export const site = {
  name: 'uPakk',
  // Titolare del sito e del trattamento (decisione del 02/12/2026). Trasys S.r.l. compare solo come sviluppatore.
  owner: 'uPakk – Aloisio sas',
  ownerAddress: 'Via Togliatti 19, 88811 Cirò Marina (KR), Italia',
  // Partita IVA del titolare: obbligatoria sul sito di un'impresa. Da variabile di build finché non viene confermata.
  vat: import.meta.env.PUBLIC_OWNER_VAT || '',
  developer: { name: 'Trasys S.r.l.', url: 'https://trasys.it' },
  origin: 'Cirò Marina (KR), Calabria',
  email: 'info@upakk.com',
  // Numero WhatsApp Business in formato internazionale senza "+", da variabile di build.
  whatsapp: import.meta.env.PUBLIC_WHATSAPP || '',
  social: {
    instagram: import.meta.env.PUBLIC_INSTAGRAM_URL || '',
    facebook: import.meta.env.PUBLIC_FACEBOOK_URL || '',
    tiktok: import.meta.env.PUBLIC_TIKTOK_URL || ''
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
