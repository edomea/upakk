// Controlli di marchio (handover §12): master SVG identici agli originali, palette invariata, token sincronizzati, niente vecchi loghi.
import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { readFile, readdir } from 'node:fs/promises';
import { join } from 'node:path';
const sha = async (p) => createHash('sha256').update(await readFile(p)).digest('hex');
const manifest = Object.fromEntries((await readFile('brand/ASSETS-SHA256.txt', 'utf8')).trim().split('\n').map((l) => l.split(/\s+/).reverse()));
const expectSvg = { 'upakk-logo.svg': manifest['assets/upakk-logo.svg'], 'upakk-icon.svg': manifest['assets/upakk-icon.svg'] };
for (const dir of ['public/brand', 'prestashop/themes/upakk/assets/img'])
  for (const [f, h] of Object.entries(expectSvg)) assert.equal(await sha(join(dir, f)), h, `${dir}/${f} diverso dal master`);
assert.equal(await sha('public/favicon.svg'), expectSvg['upakk-icon.svg'], 'favicon diversa dall\'icona master');
for (const f of ['upakk-logo.png', 'upakk-icon.png']) assert.equal(await sha('brand/' + f), manifest['assets/' + f], `brand/${f}`);

const tokens = await readFile('src/styles/tokens.css', 'utf8');
assert.equal(await readFile('prestashop/themes/upakk/assets/css/tokens.css', 'utf8'), tokens, 'tokens.css del tema PrestaShop non sincronizzato');
const palette = { paper: '#faf6ef', ink: '#241a14', peperoncino: '#b8261c', kraft: '#c9a36b', olive: '#4f6b2a', mare: '#1f5f7a' };
const light = tokens.slice(0, tokens.indexOf('[data-theme="dark"]'));
for (const [k, v] of Object.entries(palette)) assert.match(light, new RegExp(`--${k}: ${v};`, 'i'), `palette: ${k}`);

// Nessun vecchio marchio o vecchia palette nel frontend
const walk = async (d) => (await Promise.all((await readdir(d, { withFileTypes: true })).map((e) => e.isDirectory() ? walk(join(d, e.name)) : [join(d, e.name)]))).flat();
for (const f of (await walk('src')).filter((f) => /\.(astro|ts|css|md)$/.test(f))) {
  const s = await readFile(f, 'utf8');
  assert.ok(!/UPAK<span>|--tirreno|--bergamotto|Archivo/.test(s), `${f}: residuo del vecchio marchio`);
  assert.ok(!/\bUPAKK\b/.test(s), `${f}: usare il nome grafico "uPakk"`);
}
console.log('Brand OK: master SVG, palette e token verificati');
