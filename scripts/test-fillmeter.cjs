// Soglie FillMeter (handover §6): Olive ≤80%, Ambra >80% fino a 100%, Errore >100% con divisione in più pacchi.
const assert = require('node:assert/strict');
// Il file del tema è uno script classico per il browser: lo valutiamo con un "module" finto.
const src = require('node:fs').readFileSync(require('node:path').join(__dirname, '../prestashop/themes/upakk/assets/js/upakk.js'), 'utf8');
const mod = { exports: {} };
new Function('module', src)(mod);
const m = mod.exports;
for (const [f, s] of [[0, 'ok'], [62, 'ok'], [80, 'ok'], [80.5, 'warn'], [86, 'warn'], [100, 'warn'], [100.1, 'over'], [112, 'over'], [-5, 'ok'], ['x', 'ok']])
  assert.equal(m.meterState(f), s, `fill ${f}`);
assert.ok(!/divid/i.test(m.meterMessage(m.meterState(86))), 'nessun avviso di divisione all\'86%');
assert.match(m.meterMessage('over', 3), /3 pacchi/);
assert.match(m.meterMessage('over'), /2 pacchi/);
assert.match(m.meterMessage('over', 2, 'pl'), /2 paczki/);
assert.match(m.meterMessage('over', 5, 'pl'), /5 paczek/);
for (const l of ['it', 'en', 'es', 'fr', 'pl']) for (const k of ['ok', 'warn', 'over', 'value']) assert.ok(m.messages[l][k], `${l}.${k}`);
assert.ok(!/divid|split|répart|podziel/i.test(m.meterMessage('warn', 1, 'en') + m.meterMessage('warn', 1, 'fr')), 'nessun avviso di divisione sotto il 100%');
console.log('FillMeter OK (5 lingue)');
