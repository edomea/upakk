// Sezioni (tab) del portale /calabria/: ordine dei tab e indirizzo della pagina di ogni sezione per lingua.
// Gli id restano quelli del campo "sezione" degli articoli; gli indirizzi non si cambiano dopo la pubblicazione
// (sono pagine indicizzate). Le pagine di sezione esistono solo se hanno almeno un articolo.
export const SECTIONS = ['luoghi', 'percorsi', 'tradizioni', 'storia', 'nel-mondo', 'vivere'] as const;
export type Section = (typeof SECTIONS)[number];

export const SECTION_SLUGS: Record<string, Record<Section, string>> = {
  it: { luoghi: 'luoghi-da-visitare', percorsi: 'percorsi-e-cucina', tradizioni: 'tradizioni', storia: 'storia', 'nel-mondo': 'calabresi-nel-mondo', vivere: 'vivere-in-calabria' },
  en: { luoghi: 'places-to-visit', percorsi: 'food-and-travel-routes', tradizioni: 'traditions', storia: 'history', 'nel-mondo': 'calabrians-around-the-world', vivere: 'living-in-calabria' },
  pl: { luoghi: 'miejsca-do-zwiedzenia', percorsi: 'szlaki-i-kuchnia', tradizioni: 'tradycje', storia: 'historia', 'nel-mondo': 'kalabryjczycy-na-swiecie', vivere: 'zycie-w-kalabrii' }
};

/** Articoli mostrati per sezione nell'indice del portale. */
export const HUB_PER_SECTION = 2;
