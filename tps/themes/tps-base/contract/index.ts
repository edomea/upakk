/**
 * Contratto dei contenuti TPS — l'accordo tra TPS Content Editor, plugin e temi Astro.
 *
 * - L'editor e i plugin salvano solo DATI conformi a questi schemi (mai HTML del tema).
 * - Un tema TPS mostra questi dati; dichiara la versione del contratto che supporta (CONTRACT_VERSION).
 * - Ogni progetto aggiunge i propri tipi (es. uPakk: ricetta, ingrediente, articolo Calabria) con tpsType():
 *   stessi mattoni comuni (seo, published/draft, foto, correlate), così editor e plugin li gestiscono senza codice dedicato.
 * - Astro genera a ogni build la descrizione JSON di ogni tipo (.astro/collections/<nome>.schema.json): l'editor usa quella.
 *
 * Versioni: MAJOR = campo rimosso o cambiato (i temi vanno adeguati); MINOR = campo nuovo facoltativo; PATCH = testi.
 */
import { z } from 'astro/zod';

export const CONTRACT_VERSION = '1.0.0';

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

/** Tipo "racconto"/blog comune a tutti i progetti TPS. */
export const blogSchema = z.object({
  title: z.string().max(70),
  description: z.string().max(160),
  published: z.coerce.date(),
  updated: z.coerce.date().optional(),
  author: z.string(),
  draft: z.boolean().default(true),
  // Testo breve pensato per la condivisione sui social.
  social: z.string().max(280).optional()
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
