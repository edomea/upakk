// Scarica le foto di src/data/foto.json da Wikimedia Commons in public/foto/<id>.jpg
// e scrive autore, licenza e fonte in src/data/foto-credits.json.
// Mai bloccante: se Commons non risponde o una licenza non è ammessa, la foto viene saltata
// e le pagine mostrano il segnaposto. Uso: node scripts/fetch-photos.mjs
import { readFile, writeFile, mkdir, stat } from 'node:fs/promises';
import { existsSync } from 'node:fs';

const UA = 'uPakk-site-build/1.0 (https://upakk.com; info@upakk.com)';
const WIDTH = 1400;
// Licenze che consentono l'uso commerciale con attribuzione (niente NC/ND).
const ALLOWED = /^(cc0|public domain|cc[- ]by(-sa)?[- ][1-4]\.\d)/i;

const manifest = JSON.parse(await readFile('src/data/foto.json', 'utf8')).photos;
const out = {};
await mkdir('public/foto', { recursive: true });

const strip = (html = '') => html.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();

async function api(titles) {
  const url = new URL('https://commons.wikimedia.org/w/api.php');
  url.search = new URLSearchParams({
    action: 'query', format: 'json', formatversion: '2', prop: 'imageinfo', titles: titles.join('|'),
    iiprop: 'url|extmetadata|mime|size', iiurlwidth: String(WIDTH), iiextmetadatafilter: 'Artist|LicenseShortName|LicenseUrl|Credit'
  }).toString();
  const r = await fetch(url, { headers: { 'User-Agent': UA }, signal: AbortSignal.timeout(20000) });
  if (!r.ok) throw new Error('Commons API ' + r.status);
  return (await r.json()).query;
}

const entries = Object.entries(manifest).filter(([, v]) => !v.own);
const byTitle = new Map(entries.map(([id, v]) => ['File:' + v.file, id]));
let ok = 0;
try {
  for (let i = 0; i < entries.length; i += 20) {
    const titles = entries.slice(i, i + 20).map(([, v]) => 'File:' + v.file);
    const q = await api(titles);
    const norm = new Map((q.normalized ?? []).map((n) => [n.to, n.from]));
    for (const page of q.pages ?? []) {
      const id = byTitle.get(page.title) ?? byTitle.get(norm.get(page.title));
      const info = page.imageinfo?.[0];
      if (!id || !info) { console.warn('foto non trovata:', page.title); continue; }
      const m = info.extmetadata ?? {};
      const license = strip(m.LicenseShortName?.value);
      if (!ALLOWED.test(license)) { console.warn(`licenza non ammessa (${license || 'sconosciuta'}):`, page.title); continue; }
      if (!/^image\/(jpeg|png)$/.test(info.mime)) { console.warn('formato non gestito:', page.title); continue; }
      const dest = `public/foto/${id}.jpg`;
      if (!existsSync(dest) || (await stat(dest)).size === 0) {
        const img = await fetch(info.thumburl ?? info.url, { headers: { 'User-Agent': UA }, signal: AbortSignal.timeout(30000) });
        if (!img.ok) { console.warn('download fallito', img.status, page.title); continue; }
        await writeFile(dest, Buffer.from(await img.arrayBuffer()));
      }
      out[id] = {
        src: `/foto/${id}.jpg`,
        width: info.thumbwidth ?? info.width, height: info.thumbheight ?? info.height,
        author: strip(m.Artist?.value) || 'Autore su Wikimedia Commons',
        license, licenseUrl: m.LicenseUrl?.value ?? '', source: info.descriptionurl
      };
      ok++;
    }
  }
} catch (e) {
  console.warn('::warning::Foto non scaricate:', e.message);
}
// Foto proprie del repository (own: true): nessun credito esterno.
for (const [id, v] of Object.entries(manifest)) if (v.own && existsSync(`public/foto/${id}.jpg`)) out[id] = { src: `/foto/${id}.jpg`, own: true };
// Varianti WebP più leggere (480/800/1200 px) per i telefoni: il JPG resta come ripiego.
// Mai bloccante: senza sharp (dipendenza opzionale di Astro) le pagine usano solo il JPG.
const WIDTHS = [480, 800, 1200];
try {
  const { default: sharp } = await import('sharp');
  let made = 0;
  for (const [id, v] of Object.entries(out)) {
    const src = 'public' + v.src;
    const meta = await sharp(src).metadata();
    const set = [];
    for (const w of WIDTHS) {
      if (!meta.width || w > meta.width) continue;
      const dest = `public/foto/${id}-${w}.webp`;
      if (!existsSync(dest) || (await stat(dest)).mtimeMs < (await stat(src)).mtimeMs) {
        await sharp(src).resize({ width: w }).webp({ quality: 72, effort: 5 }).toFile(dest);
        made++;
      }
      set.push({ w, src: `/foto/${id}-${w}.webp` });
    }
    if (set.length) v.srcset = set;
  }
  console.log(`Varianti WebP: ${made} create`);
} catch (e) {
  console.warn('::warning::Varianti WebP non create (solo JPG):', e.message);
}
await writeFile('src/data/foto-credits.json', JSON.stringify(out, null, 2) + '\n');
console.log(`Foto pronte: ${ok}/${entries.length}`);
