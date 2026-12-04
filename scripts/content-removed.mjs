// Contenuti eliminati nell'editor del Core: li toglie anche dai Markdown del repository di lavoro (solo nella copia della
// pubblicazione, mai nel repository), così la build di riferimento dai Markdown non li conta come "pagine sparite".
//   node scripts/content-removed.mjs <content-export.json>
import { existsSync, readFileSync, rmSync, readdirSync } from 'node:fs';
import { join } from 'node:path';

const file = process.argv[2];
if (!file) { console.error('uso: node scripts/content-removed.mjs <content-export.json>'); process.exit(2); }
const removed = JSON.parse(readFileSync(file, 'utf8')).removed ?? [];
const ok = (s) => typeof s === 'string' && /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(s);
let n = 0;
for (const r of removed) {
  if (!ok(r?.slug) || !/^[a-z][a-z0-9_-]*$/.test(r?.type ?? '')) continue;
  for (const ext of ['md', 'mdx']) {
    const f = join('src/content', r.type, `${r.slug}.${ext}`);
    if (existsSync(f)) { rmSync(f); n++; }
  }
  const tr = join('src/content/translations', r.type);
  if (existsSync(tr)) for (const lang of readdirSync(tr)) for (const ext of ['md', 'mdx']) {
    const f = join(tr, lang, `${r.slug}.${ext}`);
    if (existsSync(f)) { rmSync(f); n++; }
  }
}
console.log(`contenuti eliminati nell'editor: ${removed.length} (${n} file Markdown tolti dalla build di riferimento)`);
