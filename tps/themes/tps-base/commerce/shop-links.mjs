// Motore comune TPS — collegamenti nel testo verso lo shop (regola del loop sito ↔ shop, ECOMMERCE-ROADMAP §1).
// Ogni sito fornisce il registro /tps-shop-links.json ({on, terms:[{term,key}], hrefs:{lang:{key:href}}}) e aggiunge
// l'integrazione in astro.config (registro di esempio: la pagina src/pages/tps-shop-links.json.ts del progetto).
// Dopo la build: in ogni pagina, la prima menzione di un prodotto o di un ingrediente in vendita dentro i testi
// redazionali ([data-tps-md]) diventa un link alla sua pagina dello shop, nella lingua della pagina.
// Vale per tutte le aree del sito (ricette, dispensa, Calabria, racconti, pagine), anche quelle del tema,
// senza toccarne le viste. L'HTML non viene riserializzato: si inseriscono solo i tag <a> nel testo originale.
import { readFile, writeFile, readdir } from 'node:fs/promises';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { fromHtml } from 'hast-util-from-html';
import { createMatcher } from './mentions.mjs';

/** Tag dentro cui non si mette mai un link (già link, titoli, codice, controlli). */
const SKIP = new Set(['a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'code', 'pre', 'button', 'label', 'script', 'style', 'svg', 'figcaption', 'summary', 'template', 'textarea', 'select', 'option']);
const MAX_LINKS = 8;
const attr = (s) => s.replace(/&/g, '&amp;').replace(/"/g, '&quot;');

/** Aggiunge i link a una pagina. Restituisce l'HTML (identico se non c'è nulla da collegare). */
export function linkPage(html, matcher, hrefs, selfHref) {
  if (!html.includes('data-tps-md')) return { html, links: 0 };
  const tree = fromHtml(html);
  const lang = (tree.children.find((n) => n.tagName === 'html')?.properties?.lang || 'it').slice(0, 2);
  const map = hrefs[lang] ?? hrefs.it ?? {};
  const done = new Set();
  const edits = [];
  const walk = (node, inMd, skip) => {
    if (edits.length >= MAX_LINKS) return;
    if (node.type === 'element') {
      const md = inMd || node.properties?.dataTpsMd !== undefined || node.properties?.dataTpsBlocks !== undefined;
      const sk = skip || SKIP.has(node.tagName) || node.properties?.dataShopNolink !== undefined;
      for (const c of node.children ?? []) walk(c, md, sk);
      if (node.content) walk(node.content, md, sk);
      return;
    }
    if (node.type === 'root') { for (const c of node.children) walk(c, inMd, skip); return; }
    if (node.type !== 'text' || !inMd || skip || !node.position) return;
    const start = node.position.start.offset, end = node.position.end.offset;
    const raw = html.slice(start, end);
    for (const m of matcher.find(raw)) {
      if (edits.length >= MAX_LINKS) break;
      const href = map[m.key];
      if (!href || done.has(m.key) || href === selfHref) continue;
      // Termini senza confini certi nel sorgente (entità HTML a metà) non si toccano.
      if (raw.slice(m.start, m.end).includes('&')) continue;
      done.add(m.key);
      edits.push({ at: start + m.start, to: start + m.end, href, key: m.key });
    }
  };
  walk(tree, false, false);
  if (!edits.length) return { html, links: 0 };
  let out = html;
  for (const e of edits.sort((a, b) => b.at - a.at)) {
    out = out.slice(0, e.at) + `<a href="${attr(e.href)}" class="tps-shop-mention" data-shop-link="${attr(e.key)}">` + out.slice(e.at, e.to) + '</a>' + out.slice(e.to);
  }
  return { html: out, links: edits.length };
}

async function* htmlFiles(dir) {
  for (const e of await readdir(dir, { withFileTypes: true })) {
    const p = join(dir, e.name);
    if (e.isDirectory()) yield* htmlFiles(p);
    else if (e.name.endsWith('.html')) yield p;
  }
}

export default function shopLinks() {
  return {
    name: 'tps-shop-links',
    hooks: {
      'astro:build:done': async ({ dir, logger }) => {
        const root = fileURLToPath(dir);
        let reg;
        try { reg = JSON.parse(await readFile(join(root, 'tps-shop-links.json'), 'utf8')); } catch { return; }
        if (!reg.on || !reg.terms?.length) return;
        const matcher = createMatcher(reg.terms);
        let pages = 0, links = 0;
        for await (const f of htmlFiles(root)) {
          const html = await readFile(f, 'utf8');
          const self = '/' + f.slice(root.length).replace(/\\/g, '/').replace(/^\/+/, '').replace(/index\.html$/, '');
          const r = linkPage(html, matcher, reg.hrefs, self);
          if (r.links) { await writeFile(f, r.html); pages++; links += r.links; }
        }
        logger.info(`collegamenti allo shop nei testi: ${links} in ${pages} pagine`);
      }
    }
  };
}
