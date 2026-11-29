// Soglie FillMeter (handover §6): Olive ≤80%, Ambra >80% fino a 100%, Errore >100% con divisione in più pacchi.
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { meterState, meterMessage } from '../src/lib/fillmeter.js';
for (const [f, s] of [[0, 'ok'], [62, 'ok'], [80, 'ok'], [80.5, 'warn'], [86, 'warn'], [100, 'warn'], [100.1, 'over'], [112, 'over'], [-5, 'ok'], ['x', 'ok']])
  assert.equal(meterState(f), s, `fill ${f}`);
// Messaggi localizzati dai dizionari del sito
for (const l of ['it', 'en', 'es', 'fr', 'pl']) {
  const c = JSON.parse(await readFile(new URL(`../src/i18n/locales/${l}.json`, import.meta.url), 'utf8')).configurator;
  for (const k of ['ok', 'warn', 'over', 'value', 'label', 'sizes']) assert.ok(c?.[k], `${l}.configurator.${k}`);
  assert.ok(c.over.includes('{n}'), `${l}: {n} nel messaggio di divisione`);
  assert.ok(!/\{n\}/.test(c.warn), `${l}: nessuna divisione all'86%`);
  assert.match(meterMessage('over', 3, c), /3/);
  assert.match(meterMessage('over', undefined, c), /2/);
}
console.log('FillMeter OK (5 lingue)');
