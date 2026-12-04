// Editor del Core nel browser (CI): Decap CMS con la CSP vera della pagina, contenuti dal Core, salvataggio di un
// contenuto esistente (italiano + inglese), contenuto nuovo con due salvataggi di fila, errori di validazione mostrati,
// anteprima vera nel sito (anche non salvata, in inglese), menu senza "Duplica", eliminazione, libreria dei media.
// Nessun errore JavaScript ammesso.
//   node tests/e2e/editor.mjs   (serve: php, playwright, backend/editor/vendor da scripts/build-editor.sh)
import { chromium } from 'playwright';
import { execFileSync, spawn } from 'node:child_process';
import { mkdtempSync, mkdirSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const dir = mkdtempSync(join(tmpdir(), 'tps-e2e-'));
mkdirSync(join(dir, 'private'));
const db = join(dir, 'db.sqlite');
const php = (code) => execFileSync('php', ['-r', code], { encoding: 'utf8' });
execFileSync('node', ['scripts/content-export-md.mjs', '--out', join(dir, 'md.json')]);
const seeded = php(`require 'backend/content/content-core.php'; $p = new PDO('sqlite:${db}', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
  $r = contentStore($p, null, '${dir}/media')->import(json_decode(file_get_contents('${dir}/md.json'), true)); echo $r['created'], ' ', count($r['errors']);`);
const [created, importErrors] = seeded.split(' ').map(Number);
if (!created || importErrors) throw new Error('contenuti di prova non importati: ' + seeded);
const q = (sql) => JSON.parse(php(`$p = new PDO('sqlite:${db}'); echo json_encode($p->query(${JSON.stringify(sql)})->fetchAll(PDO::FETCH_ASSOC));`));

// sito finto per l'anteprima: una pagina di ricetta pubblicata con i segni del tema (data-tps-*)
const site = join(dir, 'site');
mkdirSync(join(site, 'ricette/pubblicata'), { recursive: true });
writeFileSync(join(site, 'ricette/pubblicata/index.html'), '<!doctype html><html lang="it"><head><meta charset="utf-8"><title>Pubblicata | Sito</title></head><body><header id="menu-del-sito">Menu</header>'
  + '<article data-tps-content="ricette/pubblicata"><h1 data-tps-f="title">Pubblicata</h1><ol data-tps-list="passi"><li data-tps-f=".">Vecchio</li></ol><section data-tps-md="body"><p>Vecchio</p></section></article></body></html>');
writeFileSync(join(site, 'pages-index.json'), JSON.stringify({ pages: { ricette: { pubblicata: { it: '/ricette/pubblicata/', en: '/ricette/pubblicata/' } } } }));
const server = spawn('php', ['-S', '127.0.0.1:8099', '-t', '.', 'tests/e2e/editor-router.php'], { env: { ...process.env, TPS_E2E_DIR: dir, TPS_E2E_SITE: site }, stdio: 'ignore' });
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
const fail = (msg) => { throw new Error('FAIL: ' + msg); };
const base = 'http://127.0.0.1:8099/backend/';
let browser;
try {
  await wait(800);
  browser = await chromium.launch(process.env.TPS_E2E_CHROMIUM ? { executablePath: process.env.TPS_E2E_CHROMIUM } : {});
  const page = await browser.newPage({ viewport: { width: 1400, height: 950 } });
  const errors = [];
  let expectError = false;
  page.on('pageerror', (e) => { if (!expectError) errors.push(String(e)); });
  page.on('console', (m) => { if (m.type() === 'error' && !expectError) errors.push(m.text() + ' @' + JSON.stringify(m.location())); });
  page.on('response', (r) => { if (r.status() === 404) errors.push('404 ' + r.url()); });
  page.on('dialog', (d) => d.accept(d.type() === 'prompt' ? (d.message().includes('doppione') ? '' : 'Foto di prova del banco') : undefined));
  const save = async () => {
    await page.getByRole('button', { name: 'Salva' }).first().click();
    await page.locator('[role="menuitem"]', { hasText: 'Salva ora' }).click();
    await wait(2500);
  };

  // 1. elenco dei contenuti
  await page.goto(base + '?section=posts#/collections/ricette');
  await page.getByText('Raccolte').waitFor({ timeout: 20000 });
  const slug = q("SELECT c.slug FROM twc_p_tps_content_editor_content c JOIN twc_p_tps_content_editor_i18n i ON i.content_id=c.id AND i.lang='en' WHERE c.type='ricette' ORDER BY c.slug LIMIT 1")[0].slug;

  // 2. contenuto esistente con traduzione: titolo IT e EN
  await page.goto(base + `?section=posts#/collections/ricette/entries/${slug}`);
  const titles = page.locator('input[id^="title-field"]');
  await titles.first().waitFor({ timeout: 20000 });
  await titles.nth(0).fill('Prova del banco IT');
  await titles.nth(1).fill('Workbench test EN');
  await save();
  const it = q(`SELECT revision, json_extract(data_json,'$.title') t FROM twc_p_tps_content_editor_content WHERE type='ricette' AND slug='${slug}'`)[0];
  const en = q(`SELECT json_extract(i.data_json,'$.title') t, json_extract(i.data_json,'$.reviewed') r FROM twc_p_tps_content_editor_i18n i JOIN twc_p_tps_content_editor_content c ON c.id=i.content_id WHERE c.slug='${slug}' AND i.lang='en'`)[0];
  if (it.t !== 'Prova del banco IT' || it.revision !== 2 || en.t !== 'Workbench test EN' || en.r !== 1) fail('salvataggio IT/EN: ' + JSON.stringify({ it, en }));

  // 2b. anteprima vera: la pagina del sito con il titolo appena scritto (non salvato), poi in inglese
  await titles.nth(0).fill('');
  await titles.nth(0).fill('Anteprima non salvata');
  await page.locator('button[title="Anteprima nel sito"]').click();
  const previewFrame = async () => {
    for (let i = 0; i < 40; i++) {
      const f = page.frames().find((x) => x.url().includes('editor_preview='));
      if (f && (await f.locator('h1').count())) return f;
      await wait(250);
    }
    fail('anteprima non mostrata');
  };
  let pf = await previewFrame();
  for (let i = 0; i < 20 && (await pf.locator('h1').textContent()) !== 'Anteprima non salvata'; i++) { await wait(300); pf = await previewFrame(); }
  if ((await pf.locator('h1').textContent()) !== 'Anteprima non salvata' || !(await pf.locator('#menu-del-sito').count())) fail('anteprima: titolo non aggiornato o senza la pagina del sito');
  const outer = page.frames().find((f) => f.childFrames().some((c) => c.url().includes('editor_preview=')));
  await outer.getByRole('button', { name: 'EN' }).click();
  for (let i = 0; i < 20; i++) { await wait(300); pf = page.frames().find((x) => x.url().includes('editor_preview=')); if (pf && (await pf.locator('h1').textContent().catch(() => '')) === 'Workbench test EN') break; }
  if ((await pf.locator('h1').textContent()) !== 'Workbench test EN') fail('anteprima in inglese');
  await page.locator('button[title="Anteprima nel sito"]').click();
  if (q(`SELECT json_extract(data_json,'$.title') t FROM twc_p_tps_content_editor_content WHERE slug='${slug}'`)[0].t !== 'Prova del banco IT') fail('l\'anteprima ha salvato');
  await titles.nth(0).fill('');
  await titles.nth(0).fill('Prova del banco IT');

  // 2c. menu "Salva": niente "Duplica" né "Salva e duplica"
  await page.getByRole('button', { name: 'Salva' }).first().click();
  await wait(400);
  if (!(await page.locator('[role="menuitem"]', { hasText: 'Salva e crea nuovo' }).isVisible())) fail('manca "Salva e crea nuovo"');
  if (await page.locator('[role="menuitem"]', { hasText: 'duplica' }).isVisible() || await page.locator('[role="menuitem"]', { hasText: /^Duplica$/ }).isVisible()) fail('"Duplica" ancora visibile');
  await page.keyboard.press('Escape');

  // 3. errore di validazione mostrato, nulla salvato
  await titles.nth(0).fill('x'.repeat(90));
  expectError = true;
  await save();
  expectError = false;
  if (!(await page.getByText('al massimo 70 caratteri').count())) fail('errore di validazione non mostrato');
  if (q(`SELECT revision FROM twc_p_tps_content_editor_content WHERE slug='${slug}'`)[0].revision !== 2) fail('salvato un titolo non valido');

  // 4. contenuto nuovo, due salvataggi di fila
  await page.goto(base + '?section=posts#/collections/calabria/new');
  await page.locator('input[id^="title-field"]').first().waitFor({ timeout: 20000 });
  await page.locator('input[id^="title-field"]').nth(0).fill('Prova del banco nuova');
  await page.locator('textarea[id^="description-field"]').nth(0).fill('Descrizione di prova');
  await page.locator('input[type="date"]').first().fill('2026-12-04');
  await page.locator('[id^="sezione-field"]').first().click();
  await page.getByText('tradizioni', { exact: true }).first().click();
  await save();
  await page.locator('input[id^="title-field"]').nth(0).fill('Prova del banco nuova, seconda');
  await save();
  const nuovo = q("SELECT slug, status, revision, json_extract(data_json,'$.title') t FROM twc_p_tps_content_editor_content WHERE type='calabria' ORDER BY id DESC LIMIT 1")[0];
  if (nuovo.slug !== 'prova-del-banco-nuova' || nuovo.status !== 'draft' || nuovo.revision !== 2 || !nuovo.t.endsWith('seconda')) fail('contenuto nuovo: ' + JSON.stringify(nuovo));

  // 4b. eliminazione (amministratore): contenuto tolto e registrato
  await page.getByRole('button', { name: 'Elimina' }).first().click();
  await wait(2500);
  if (q("SELECT COUNT(*) n FROM twc_p_tps_content_editor_content WHERE type='calabria' AND slug='prova-del-banco-nuova'")[0].n !== 0) fail('contenuto non eliminato');
  if (q("SELECT COUNT(*) n FROM twc_p_tps_content_editor_removed WHERE type='calabria' AND slug='prova-del-banco-nuova'")[0].n !== 1) fail('eliminazione non registrata');

  // 5. libreria dei media
  await page.goto(base + '?section=media');
  await page.getByText('Risorse multimediali').waitFor({ timeout: 20000 });

  // /favicon.ico: lo chiede il browser per la pagina d'anteprima; il banco serve il repository, che non ce l'ha alla radice
  const real = errors.filter((e) => !/Config schema validation skipped/.test(e) && !/\/favicon\.ico"/.test(e));
  if (real.length) fail('errori JavaScript: ' + real.slice(0, 5).join(' | '));
  console.log('Editor del Core nel browser (Decap CMS): elenco, salvataggio IT/EN, anteprima nel sito, menu senza duplica, validazione, contenuto nuovo, eliminazione, media — OK');
} finally {
  await browser?.close();
  server.kill();
}
