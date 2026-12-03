/**
 * Contratto dei contenuti TPS — l'accordo tra TPS Content Editor, plugin e temi Astro.
 *
 * - L'editor e i plugin salvano solo DATI conformi a questi schemi (mai HTML del tema).
 * - Un tema TPS mostra questi dati; dichiara la versione del contratto che supporta (CONTRACT_VERSION).
 * - Ogni progetto aggiunge i propri tipi (es. ricetta, scheda prodotto, articolo) con tpsType():
 *   stessi mattoni comuni (seo, published/draft, foto, correlate), così editor e plugin li gestiscono senza codice dedicato.
 * - Astro genera a ogni build la descrizione JSON di ogni tipo (.astro/collections/<nome>.schema.json): l'editor usa quella.
 *
 * Versioni: MAJOR = campo rimosso o cambiato (i temi vanno adeguati); MINOR = campo nuovo facoltativo; PATCH = testi.
 */
import { z } from 'astro/zod';

export const CONTRACT_VERSION = '1.1.0';

/** Mattoni comuni a tutti i tipi pubblicabili. */
export const seo = {
  title: z.string().max(90),
  description: z.string().max(200)
};
export const publication = {
  published: z.coerce.date(),
  updated: z.coerce.date().optional(),
  draft: z.boolean().default(false)
};
/** Id di una foto del manifesto del progetto (licenza e autore gestiti a parte). */
export const photo = z.string().regex(/^[a-z0-9][a-z0-9-]{1,80}$/);
/** Riferimenti ad altri contenuti dello stesso tipo (id/slug). */
export const related = z.array(z.string()).default([]);

// ------------------------------------------------------------------ blocchi multimediali e script (contratto 1.1.0)
/**
 * Blocchi di contenuto: si aggiungono dopo il corpo Markdown di pagine e articoli. Solo dati, mai HTML:
 * il tema decide l'aspetto. Ogni blocco ha il campo `type`.
 *  - text:    testo Markdown (stesse regole del corpo: niente HTML)
 *  - photo:   foto del manifesto o caricata nell'editor, con didascalia; `wide` = a tutta larghezza
 *  - gallery: da 2 a 24 foto
 *  - youtube / vimeo: video incorporato; il lettore si carica solo al clic (nessun cookie di terzi prima)
 *  - video:   file video caricato nell'editor (/media/...) o indirizzo https di un file .mp4/.webm
 */
const caption = z.string().max(300).optional();
export const textBlock = z.object({ type: z.enum(['text']), md: z.string().min(1).max(20000) });
export const photoBlock = z.object({ type: z.enum(['photo']), photo, caption, wide: z.boolean().optional() });
export const galleryBlock = z.object({ type: z.enum(['gallery']), photos: z.array(photo).min(2).max(24), caption });
export const youtubeBlock = z.object({ type: z.enum(['youtube']), id: z.string().regex(/^[A-Za-z0-9_-]{11}$/), title: z.string().min(2).max(140), caption, start: z.number().int().min(0).max(86400).optional() });
export const vimeoBlock = z.object({ type: z.enum(['vimeo']), id: z.string().regex(/^[0-9]{6,12}$/), title: z.string().min(2).max(140), caption });
export const videoBlock = z.object({
  type: z.enum(['video']),
  src: z.string().max(500).regex(/^(\/media\/[a-z0-9][a-z0-9/_.-]*|https:\/\/[^\s"'<>]+)\.(mp4|webm)$/),
  title: z.string().min(2).max(140), caption, poster: photo.optional()
});
export const block = z.union([textBlock, photoBlock, galleryBlock, youtubeBlock, vimeoBlock, videoBlock]);
export const blocks = z.array(block).max(80);

/**
 * Script aggiuntivi (widget, mappe, moduli esterni, misurazioni). Solo https; `head` li mette nel <head>, `body` in fondo
 * alla pagina. Nell'editor li possono inserire solo gli amministratori: uno script gira con i privilegi del sito.
 */
export const scriptSrc = z.object({
  kind: z.enum(['src']), src: z.string().max(500).regex(/^https:\/\/[^\s"'<>]+$/),
  placement: z.enum(['head', 'body']).default('body'), async: z.boolean().optional(), defer: z.boolean().optional(), module: z.boolean().optional()
});
export const scriptInline = z.object({
  kind: z.enum(['inline']), code: z.string().min(1).max(20000).refine((c) => !/<\/script/i.test(c), 'Il codice non può contenere </script>'),
  placement: z.enum(['head', 'body']).default('body'), module: z.boolean().optional()
});
export const scripts = z.array(z.union([scriptSrc, scriptInline])).max(10);

/** Campi facoltativi per articoli e pagine di qualsiasi tipo: `...extras` nello schema del tipo. */
export const extras = { blocks: blocks.optional(), scripts: scripts.optional() };

/** Pagina libera multilingua (chi siamo, servizi, eventi, landing): indirizzo /<slug>/ in ogni lingua. */
export const pageSchema = z.object({
  title: z.string().max(70),
  description: z.string().max(160),
  /** Titolo in pagina, se diverso dal titolo SEO. */
  h1: z.string().max(120).optional(),
  published: z.coerce.date(),
  updated: z.coerce.date().optional(),
  draft: z.boolean().default(true),
  photo: photo.optional(),
  blocks: blocks.default([]),
  scripts: scripts.optional(),
  /** Pagina tecnica (ringraziamenti, prove): esclusa dai motori di ricerca e dalla sitemap. */
  noindex: z.boolean().optional()
});
/** Campi delle traduzioni per pagine e articoli con blocchi (da aggiungere a translationSchema). */
export const translatedExtras = { h1: z.string().max(120).optional(), blocks: blocks.optional() };

/** Tipo "racconto"/blog comune a tutti i progetti TPS. */
export const blogSchema = z.object({
  title: z.string().max(70),
  description: z.string().max(160),
  published: z.coerce.date(),
  updated: z.coerce.date().optional(),
  author: z.string(),
  draft: z.boolean().default(true),
  // Testo breve pensato per la condivisione sui social.
  social: z.string().max(280).optional(),
  ...extras
});

/**
 * Traduzioni dei contenuti: translations/<tipo>/<lingua>/<id-sorgente>. source_hash = impronta del testo originale:
 * se cambia, la traduzione è "da aggiornare". machine = automatica; reviewed = rivista da una persona.
 * I campi tradotti sono quelli testuali del tipo; numeri, foto e collegamenti restano quelli dell'originale.
 */
export function translationSchema<K extends string, L extends string>(kinds: readonly [K, ...K[]], langs: readonly [L, ...L[]], fields: z.ZodRawShape = {}) {
  return z.object({
    kind: z.enum(kinds as [K, ...K[]]),
    lang: z.enum(langs as [L, ...L[]]),
    source: z.string(),
    source_hash: z.string().regex(/^[a-f0-9]{64}$/),
    machine: z.boolean().default(true),
    reviewed: z.boolean().default(false),
    title: z.string().max(90),
    description: z.string().max(200).optional(),
    ...fields
  });
}

/**
 * Dichiara un tipo di contenuto del progetto. `meta` descrive il tipo all'editor (etichette, campi traducibili, ordine).
 * Restituisce lo schema invariato: nessun effetto sull'HTML prodotto.
 */
export interface TpsTypeMeta {
  label: string;
  /** Campi testuali che vanno tradotti. */
  translatable?: string[];
  /** Campo usato come titolo negli elenchi dell'editor. */
  titleField?: string;
}
export const tpsTypes: Record<string, TpsTypeMeta> = {};
export function tpsType<T extends z.ZodTypeAny>(name: string, schema: T, meta: TpsTypeMeta): T {
  tpsTypes[name] = meta;
  return schema;
}
