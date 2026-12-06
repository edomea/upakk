/**
 * Sorgente dei contenuti TPS: Markdown del progetto oppure export del TPS Content Editor.
 *
 *   loader: tpsSource('ricette')                                  // src/content/ricette/**\/*.md
 *   loader: tpsSource('translations', { keepMarkdown: 'campagne/**\/*.md' })
 *
 * TPS_CONTENT_SOURCE=markdown (predefinito) → loader glob di Astro, come sempre.
 * TPS_CONTENT_SOURCE=export → legge il file TPS_CONTENT_EXPORT (predefinito content-export.json, formato
 * "tps-content-export" v1) prodotto dal plugin o da scripts/content-export-md.mjs. Gli id, i dati (validati dallo
 * stesso schema della collezione) e il corpo Markdown arrivano dall'export; il corpo è reso con la stessa funzione che
 * Astro usa per i file .md, così le pagine restano identiche. Le viste non sanno da dove arrivano i contenuti.
 * `keepMarkdown`: parte della collezione che resta in Markdown anche con l'export (es. traduzioni delle campagne).
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { createHash } from 'node:crypto';
import { glob } from 'astro/loaders';
import type { Loader, LoaderContext } from 'astro/loaders';

export const EXPORT_FORMAT = 'tps-content-export';
export const EXPORT_VERSION = 1;

interface ExportEntry { id: string; data: Record<string, unknown>; body?: string }
/** srcset (WebP) e avif: varianti responsive create sul server dal plugin images.variants, solo quelle che esistono (backend/image-variants.php). */
export interface ExportMedia { id: string; kind: 'image' | 'video'; src: string; alt: string; width?: number; height?: number; author?: string; license?: string; srcset?: { w: number; src: string }[]; avif?: { w: number; src: string }[] }
export interface ExportRedirect { type: string; lang?: string; from: string; to: string }
interface ExportFile { format: string; version: number; collections: Record<string, ExportEntry[]>; checksum: string; media?: ExportMedia[]; redirects?: ExportRedirect[] }

export interface TpsSourceOptions {
  /** Cartella dei Markdown (predefinita ./src/content/<collezione>). */
  base?: string;
  pattern?: string;
  /** Glob (relativo a base) dei file che restano Markdown anche quando la sorgente è l'export. */
  keepMarkdown?: string;
}

export const contentSource = (): 'markdown' | 'export' => (process.env.TPS_CONTENT_SOURCE === 'export' ? 'export' : 'markdown');

let cache: { path: string; file: ExportFile } | undefined;
function readExport(): ExportFile {
  const path = resolve(process.env.TPS_CONTENT_EXPORT || 'content-export.json');
  if (cache?.path === path) return cache.file;
  const file = JSON.parse(readFileSync(path, 'utf8')) as ExportFile;
  if (file.format !== EXPORT_FORMAT || file.version !== EXPORT_VERSION) throw new Error(`TPS: export non supportato (${file.format} v${file.version})`);
  if (!file.collections || typeof file.collections !== 'object') throw new Error('TPS: export senza collezioni');
  cache = { path, file };
  return file;
}

/** Media caricati nell'editor (foto e video), per id. Vuoto con la sorgente Markdown. */
export function exportMedia(): Record<string, ExportMedia> {
  if (contentSource() !== 'export') return {};
  const list = readExport().media ?? [];
  return Object.fromEntries(list.filter((m) => m && typeof m.id === 'string' && typeof m.src === 'string' && m.src.startsWith('/media/')).map((m) => [m.id, m]));
}

/** Redirect 301 registrati dall'editor (cambi di indirizzo, eliminazioni con rimando). Vuoto con la sorgente Markdown. */
export function exportRedirects(): ExportRedirect[] {
  if (contentSource() !== 'export') return [];
  const ok = (s: unknown) => typeof s === 'string' && /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(s);
  return (readExport().redirects ?? []).filter((r) => r && ok(r.from) && ok(r.to) && typeof r.type === 'string' && (!r.lang || /^[a-z]{2}$/.test(r.lang)));
}

export function tpsSource(collection: string, options: TpsSourceOptions = {}): Loader {
  const base = options.base ?? `./src/content/${collection}`;
  const markdown = glob({ pattern: options.pattern ?? '**/*.md', base });
  if (contentSource() === 'markdown') return markdown;
  return {
    name: 'tps-content-export',
    load: async (ctx: LoaderContext) => {
      const entries = readExport().collections[collection];
      // Collezione nuova non ancora presente nell'export del server (es. il codice che la introduce viene pubblicato
      // proprio ora): si usano i Markdown del progetto, come prima del passaggio al database.
      if (entries === undefined) { ctx.logger.warn(`TPS: la collezione "${collection}" manca nell'export: uso i Markdown`); return markdown.load(ctx); }
      if (!Array.isArray(entries)) throw new Error(`TPS: la collezione "${collection}" nell'export non è valida`);
      if (options.keepMarkdown) await glob({ pattern: options.keepMarkdown, base }).load(ctx);
      else ctx.store.clear();
      const md = ctx.entryTypes.get('.md');
      const render = md?.getRenderFunction ? await md.getRenderFunction(ctx.config) : undefined;
      const seen = new Set<string>();
      for (const e of [...entries].sort((a, b) => (a.id < b.id ? -1 : a.id > b.id ? 1 : 0))) {
        if (typeof e.id !== 'string' || !e.id || seen.has(e.id) || ctx.store.has(e.id)) throw new Error(`TPS: id non valido o duplicato in ${collection}: ${e.id}`);
        seen.add(e.id);
        const body = typeof e.body === 'string' ? e.body : '';
        const digest = createHash('sha256').update(JSON.stringify([e.id, e.data, body])).digest('hex').slice(0, 16);
        const data = await ctx.parseData({ id: e.id, data: e.data });
        const rendered = render ? await render({ id: e.id, data: e.data, body, digest } as never) : undefined;
        ctx.store.set({ id: e.id, data, body, digest, rendered, assetImports: rendered?.metadata?.imagePaths as string[] | undefined });
      }
    }
  };
}
