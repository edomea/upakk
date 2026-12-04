// TPS Core, editor: elenco delle foto del sito (manifesto src/data/foto.json con i file scaricati da fetch-photos.mjs)
// per il selettore delle foto dell'editor. Scritto nel pacchetto di rilascio in backend/content-schemas/photos.json.
//   node scripts/editor-photos.mjs --out <file>
import { existsSync, readFileSync, writeFileSync } from 'node:fs';

const out = process.argv[process.argv.indexOf('--out') + 1];
if (!out || process.argv.indexOf('--out') < 0) { console.error('uso: node scripts/editor-photos.mjs --out <file>'); process.exit(2); }
const manifest = JSON.parse(readFileSync('src/data/foto.json', 'utf8')).photos ?? {};
const credits = existsSync('src/data/foto-credits.json') ? JSON.parse(readFileSync('src/data/foto-credits.json', 'utf8')) : {};
const photos = Object.keys(manifest).sort().map((id) => {
  const c = credits[id];
  const src = c && typeof c.src === 'string' && existsSync('public' + c.src) ? c.src : '';
  return { id, alt: String(manifest[id].alt ?? ''), src };
});
writeFileSync(out, JSON.stringify({ format: 'tps-editor-photos', version: 1, photos }, null, 0));
console.log(`foto per l'editor: ${photos.length} (${photos.filter((p) => p.src).length} con file)`);
