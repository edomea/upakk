// Foto del sito (tema TPS): manifesto nel progetto in src/data/foto.json, file e crediti generati in build da scripts/fetch-photos.mjs.
// Se una foto non c'è (Commons irraggiungibile, licenza non ammessa) photo() restituisce null e la vista usa il segnaposto.
import { readFileSync, existsSync } from 'node:fs';
import manifest from '@project/data/foto.json';

export interface Photo { id: string; src: string; alt: string; width?: number; height?: number; author?: string; license?: string; licenseUrl?: string; source?: string; own?: boolean }

const credits: Record<string, Omit<Photo, 'id' | 'alt'>> = existsSync('src/data/foto-credits.json')
  ? JSON.parse(readFileSync('src/data/foto-credits.json', 'utf8'))
  : {};

export function photo(id?: string): Photo | null {
  if (!id) return null;
  const m = (manifest.photos as Record<string, { alt: string }>)[id];
  const c = credits[id];
  if (!m || !c || !existsSync('public' + c.src)) return null;
  return { id, alt: m.alt, ...c };
}

export const allPhotos = (): Photo[] => Object.keys(manifest.photos).map((id) => photo(id)).filter((p): p is Photo => !!p);
