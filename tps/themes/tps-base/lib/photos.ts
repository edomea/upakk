// Foto del sito (tema TPS): manifesto nel progetto in src/data/foto.json, file e crediti generati in build da scripts/fetch-photos.mjs.
// Se una foto non c'è (Commons irraggiungibile, licenza non ammessa) photo() restituisce null e la vista usa il segnaposto.
import { readFileSync, existsSync } from 'node:fs';
import manifest from '@project/data/foto.json';
import { exportMedia } from './content-source';
import { T } from './model';

/** srcset: varianti WebP; avif: varianti AVIF (primo <source>). srcsetAttr/avifAttr: attributi già pronti (solo modelli del Core). */
export interface Photo { id: string; src: string; alt: string; width?: number; height?: number; author?: string; license?: string; licenseUrl?: string; source?: string; own?: boolean; srcset?: { w: number; src: string }[]; avif?: { w: number; src: string }[]; srcsetAttr?: string; avifAttr?: string }

const credits: Record<string, Omit<Photo, 'id' | 'alt'>> = existsSync('src/data/foto-credits.json')
  ? JSON.parse(readFileSync('src/data/foto-credits.json', 'utf8'))
  : {};

/**
 * Indirizzo di un file caricato nel TPS Content Editor (/media/...). Fuori produzione (es. staging) i file stanno sul sito
 * principale: PUBLIC_MEDIA_ORIGIN (es. https://www.example.com) li fa leggere da lì.
 */
export const mediaUrl = (src: string) => (src.startsWith('/media/') ? (process.env.PUBLIC_MEDIA_ORIGIN ?? '') + src : src);

/** Dati finti per i modelli del Core: una forma di foto con segnaposto (lib/model.ts). "-ss": con varianti WebP; "-ss-avif": anche AVIF. */
function modelPhoto(form: string): Photo | null {
  const ss = /-ss(-avif)?$/.exec(form);
  if (ss) {
    const p = modelPhoto(form.slice(0, ss.index));
    return p && { ...p, srcsetAttr: T('photo_srcset'), ...(ss[1] ? { avifAttr: T('photo_avifset') } : {}) };
  }
  const base = { id: T('photo_id'), src: T('photo_src'), alt: T('photo_alt') };
  const dim = { width: T('photo_w') as unknown as number, height: T('photo_h') as unknown as number };
  const wiki = { author: T('photo_author'), source: T('photo_source'), own: false };
  switch (form) {
    case 'own': return { ...base, ...dim, own: true };
    case 'own-nodim': return { ...base, own: true };
    case 'wiki': return { ...base, ...dim, ...wiki, license: T('photo_license'), licenseUrl: T('photo_license_url') };
    case 'wiki-nourl': return { ...base, ...dim, ...wiki, license: T('photo_license') };
    case 'wiki-nolic': return { ...base, ...dim, ...wiki };
    default: return null;
  }
}

export function photo(id?: string): Photo | null {
  if (!id) return null;
  const model = /^__tps_photo_([a-z-]+)__$/.exec(id);
  if (model) return modelPhoto(model[1]);
  // Foto caricate nel TPS Content Editor (arrivano con l'export): proprie del sito, file sul server in /media/.
  const up = exportMedia()[id];
  if (up && up.kind === 'image') {
    // varianti responsive create sul server (solo con le dimensioni dell'originale, come il generatore del Core)
    const v = (l?: { w: number; src: string }[]) => (up.width && l?.length ? l.map((x) => ({ w: x.w, src: mediaUrl(x.src) })) : undefined);
    const srcset = v(up.srcset);
    return { id, src: mediaUrl(up.src), alt: up.alt, width: up.width, height: up.height, author: up.author, license: up.license, own: true, ...(srcset ? { srcset, ...(v(up.avif) ? { avif: v(up.avif) } : {}) } : {}) };
  }
  const m = (manifest.photos as Record<string, { alt: string }>)[id];
  const c = credits[id];
  if (!m || !c || !existsSync('public' + c.src)) return null;
  return { id, alt: m.alt, ...c };
}

export const allPhotos = (): Photo[] => Object.keys(manifest.photos).map((id) => photo(id)).filter((p): p is Photo => !!p);
/** Foto caricate nell'editor (per i crediti: sono del sito o dei loro autori indicati). */
export const uploadedPhotos = (): Photo[] => Object.keys(exportMedia()).map((id) => photo(id)).filter((p): p is Photo => !!p);
