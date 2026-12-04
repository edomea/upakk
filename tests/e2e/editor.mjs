// Editor del Core nel browser (CI): Decap CMS con la CSP vera della pagina, contenuti dal Core, salvataggio di un
// contenuto esistente (italiano + inglese), contenuto nuovo con due salvataggi di fila, errori di validazione mostrati,
// libreria dei media. Nessun errore JavaScript ammesso.
//   node tests/e2e/editor.mjs   (serve: php, playwright, backend/editor/vendor da scripts/build-editor.sh)
import { chromium } from 'playwright';
import { execFileSync, spawn } from 'node:child_process';
import { mkdtempSync, mkdirSync } from 'node:fs';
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

const server = spawn('php', ['-S', '127.0.0.1:8099', '-t', '.', 'tests/e2e/editor-router.php'], { env: { ...process.env, TPS_E2E_DIR: dir }, stdio: 'ignore' });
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
  page.on('console', (m) => { if (m.type() === 'error' && !expectError) errors.push(m.text()); });
  page.on('response', (r) => { if (r.status() === 404) errors.push('404 ' + r.url()); });
  page.on('dialog', (d) => d.accept(d.type() === 'prompt' ? 'Foto di prova del banco' : undefined));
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

  // 5. libreria dei media
  await page.goto(base + '?section=media');
  await page.getByText('Risorse multimediali').waitFor({ timeout: 20000 });

  const real = errors.filter((e) => !/Config schema validation skipped/.test(e));
  if (real.length) fail('errori JavaScript: ' + real.slice(0, 5).join(' | '));
  console.log('Editor del Core nel browser (Decap CMS): elenco, salvataggio IT/EN, validazione, contenuto nuovo, media — OK');
} finally {
  await browser?.close();
  server.kill();
}
