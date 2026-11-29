// Test di public/stats-v1.js senza browser: nessuna misura con GPC/DNT/opt-out, URL ripulito, pulsante di esclusione.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
const code = readFileSync(new URL('../public/stats-v1.js', import.meta.url), 'utf8');

function run({ href = 'https://upakk.com/pacchi/?utm_source=facebook&utm_campaign=x&token=PAYPAL123&orderId=9', referrer = 'https://www.facebook.com/groups/123/posts/456', gpc = false, dnt = null, stored = {}, base = 'https://stats.upakk.com/', site = '1' } = {}) {
  const store = { ...stored }; const appended = []; let click = null;
  const btn = { hidden: true, disabled: false, textContent: '', dataset: { off: 'OFF', on: 'ON', refused: 'REF' }, attrs: {}, setAttribute(k, v) { this.attrs[k] = v; }, addEventListener(_, f) { click = f; } };
  const ctx = {
    URL, URLSearchParams,
    localStorage: { getItem: (k) => store[k] ?? null, setItem: (k, v) => { store[k] = v; }, removeItem: (k) => { delete store[k]; } },
    navigator: { globalPrivacyControl: gpc, doNotTrack: dnt },
    location: new URL(href),
    document: { currentScript: { dataset: { matomo: base, site } }, referrer, querySelector: () => btn, createElement: () => ({}), head: { appendChild: (s) => appended.push(s) } },
  };
  ctx.window = ctx;
  vm.runInNewContext(code, ctx);
  return { paq: ctx._paq, appended, btn, store, click: () => click?.() };
}

const ok = run();
const cmd = Object.fromEntries(ok.paq.map(([k, ...v]) => [k, v]));
assert.deepEqual(cmd.disableCookies, [], 'senza cookie');
assert.equal(cmd.setCustomUrl[0], 'https://upakk.com/pacchi/?utm_source=facebook&utm_campaign=x', 'solo parametri di campagna');
assert.equal(cmd.setReferrerUrl[0], 'https://www.facebook.com/', 'del referrer resta solo il sito');
assert.equal(ok.appended[0].src, 'https://stats.upakk.com/matomo.js');
assert.equal(ok.btn.textContent, 'OFF');

assert.equal(run({ gpc: true }).paq, undefined, 'Global Privacy Control');
assert.equal(run({ dnt: '1' }).paq, undefined, 'Do Not Track');
assert.equal(run({ dnt: '1' }).btn.textContent, 'REF');
assert.equal(run({ stored: { upk_stats_optout: '1' } }).paq, undefined, 'opt-out');
assert.equal(run({ base: 'http://stats.upakk.com/' }).paq, undefined, 'solo https');
assert.equal(run({ site: '1;alert(1)' }).paq, undefined, 'ID sito non valido');
assert.equal(run({ href: 'https://upakk.com/studio/' }).paq, undefined, 'Social Studio escluso');
assert.equal(run({ referrer: 'https://upakk.com/pacchi/' }).paq.find(([k]) => k === 'setReferrerUrl')[1], '', 'navigazione interna');

const t = run(); t.click();
assert.equal(t.store.upk_stats_optout, '1'); assert.equal(t.btn.textContent, 'ON'); assert.equal(t.btn.attrs['aria-pressed'], 'true');
t.click(); assert.equal(t.store.upk_stats_optout, undefined, 'riattivazione');
console.log('Matomo stats script checks passed');
