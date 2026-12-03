// Foto del sito (tema TPS): manifesto nel progetto in src/data/foto.json, file e crediti generati in build da scripts/fetch-photos.mjs.
// Se una foto non c'è (Commons irraggiungibile, licenza non ammessa) photo() restituisce null e la vista usa il segnaposto.
import { readFileSync, existsSync } from 'node:fs';
import manifest from '@project/data/foto.json';
import { exportMedia } from './content-source';

export interface Photo { id: string; src: string; alt: string; width?: number; height?: number; author?: string; license?: string; licenseUrl?: string; source?: string; own?: boolean }

const credits: Record<string, Omit<Photo, 'id' | 'alt'>> = existsSync('src/data/foto-credits.json')
  ? JSON.parse(readFileSync('src/data/foto-credits.json', 'utf8'))
  : {};

/**
 * Indirizzo di un file caricato nel TPS Content Editor (/media/...). Fuori produzione (es. staging) i file stanno sul sito
 * principale: PUBLIC_MEDIA_ORIGIN (es. https://www.example.com) li fa leggere da lì.
 */
export const mediaUrl = (src: string) => (src.startsWith('/media/') ? (process.env.PUBLIC_MEDIA_ORIGIN ?? '') + src : src);

export function photo(id?: string): Photo | null {
  if (!id) return null;
  // Foto caricate nel TPS Content Editor (arrivano con l'export): proprie del sito, file sul server in /media/.
  const up = exportMedia()[id];
  if (up && up.kind === 'image') return { id, src: mediaUrl(up.src), alt: up.alt, width: up.width, height: up.height, author: up.author, license: up.license, own: true };
  const m = (manifest.photos as Record<string, { alt: string }>)[id];
  const c = credits[id];
  if (!m || !c || !existsSync('public' + c.src)) return null;
  return { id, alt: m.alt, ...c };
}

export const allPhotos = (): Photo[] => Object.keys(manifest.photos).map((id) => photo(id)).filter((p): p is Photo => !!p);
/** Foto caricate nell'editor (per i crediti: sono del sito o dei loro autori indicati). */
export const uploadedPhotos = (): Photo[] => Object.keys(exportMedia()).map((id) => photo(id)).filter((p): p is Photo => !!p);
