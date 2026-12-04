// Ricerca nel sito del tema TPS: barra nella testata e pagina dei risultati (views/Search.astro).
// L'indice e la ricerca stanno nel TPS Core (backend/content/content-search.php, /backend/search.php): l'indice si
// aggiorna a ogni pagina scritta dal Core e dopo ogni deploy, quindi la ricerca vede sempre il sito com'è.
// La ricerca compare solo se il progetto ha la chiave di pagina "search" nei segmenti di src/i18n/config.ts.
import { i18n } from '@project/i18n/config';

/** Indirizzo della pagina dei risultati nella lingua, o null se il progetto non ha la ricerca. */
export function searchHref(lang: string): string | null {
  try { return (i18n as any).href(lang, 'search'); } catch { return null; }
}

export interface SearchTexts { label: string; placeholder: string; submit: string; title: string; h1: string; description: string;
  empty: string; none: string; one: string; many: string; error: string; short: string }

const DEFAULTS: Record<string, SearchTexts> = {
  it: { label: 'Cerca nel sito', placeholder: 'Cerca…', submit: 'Cerca', title: 'Cerca', h1: 'Cerca nel sito', description: 'Cerca fra le pagine del sito.',
    empty: 'Scrivi una o più parole: trovi le pagine che le contengono tutte.', none: 'Nessun risultato per «{q}». Prova con meno parole o con parole diverse.', one: '1 risultato per «{q}»', many: '{n} risultati per «{q}»',
    error: 'La ricerca non è disponibile in questo momento. Riprova fra poco.', short: 'Scrivi almeno 2 lettere.' },
  en: { label: 'Search the site', placeholder: 'Search…', submit: 'Search', title: 'Search', h1: 'Search the site', description: 'Search the pages of the site.',
    empty: 'Type one or more words: you get the pages that contain all of them.', none: 'No results for “{q}”. Try fewer or different words.', one: '1 result for “{q}”', many: '{n} results for “{q}”',
    error: 'Search is not available right now. Please try again shortly.', short: 'Type at least 2 letters.' },
  pl: { label: 'Szukaj w serwisie', placeholder: 'Szukaj…', submit: 'Szukaj', title: 'Szukaj', h1: 'Szukaj w serwisie', description: 'Wyszukiwanie na stronach serwisu.',
    empty: 'Wpisz jedno lub więcej słów: zobaczysz strony, które zawierają je wszystkie.', none: 'Brak wyników dla „{q}”. Spróbuj użyć mniej lub innych słów.', one: '1 wynik dla „{q}”', many: 'Wyniki dla „{q}”: {n}',
    error: 'Wyszukiwanie jest chwilowo niedostępne. Spróbuj ponownie za chwilę.', short: 'Wpisz co najmniej 2 litery.' },
  es: { label: 'Buscar en el sitio', placeholder: 'Buscar…', submit: 'Buscar', title: 'Buscar', h1: 'Buscar en el sitio', description: 'Busca en las páginas del sitio.',
    empty: 'Escribe una o más palabras: verás las páginas que las contienen todas.', none: 'No hay resultados para «{q}». Prueba con menos palabras o con otras.', one: '1 resultado para «{q}»', many: '{n} resultados para «{q}»',
    error: 'La búsqueda no está disponible ahora. Inténtalo de nuevo en un momento.', short: 'Escribe al menos 2 letras.' },
  fr: { label: 'Rechercher sur le site', placeholder: 'Rechercher…', submit: 'Rechercher', title: 'Rechercher', h1: 'Rechercher sur le site', description: 'Recherche dans les pages du site.',
    empty: 'Tapez un ou plusieurs mots : vous obtenez les pages qui les contiennent tous.', none: 'Aucun résultat pour « {q} ». Essayez avec moins de mots ou d’autres mots.', one: '1 résultat pour « {q} »', many: '{n} résultats pour « {q} »',
    error: 'La recherche n’est pas disponible pour le moment. Réessayez dans un instant.', short: 'Tapez au moins 2 lettres.' }
};

/** Testi della ricerca: quelli del tema, sostituibili dal progetto con la chiave "search" del dizionario. */
export function searchTexts(lang: string): SearchTexts {
  const own = ((i18n as any).dict(lang) as any)?.search ?? {};
  return { ...(DEFAULTS[lang] ?? DEFAULTS.en), ...own };
}
