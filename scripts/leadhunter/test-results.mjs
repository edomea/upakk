// Test del collettore esiti senza rete.
import assert from 'node:assert/strict';
import { aggregate, collect } from './collect-results.mjs';

assert.deepEqual(aggregate([
  { label: 'domenica-calabrese - ass-comites-bruxelles', nb_visits: 7 },
  { label: 'Aperitivo-Amici - ASS-COMITES-BRUXELLES', nb_visits: 3 },
  { label: 'domenica-calabrese - mario rossi', nb_visits: 2 },
  { label: 'senza-parola-chiave', nb_visits: 9 },
  { label: 'x - ass-cci-be', nb_visits: -1 },
], ['ass-comites-bruxelles', 'ass-cci-be']), { 'ass-comites-bruxelles': { visits: 10 } }, 'solo id noti, somma per community');

await assert.rejects(collect({ today: '2026-11-30', env: {} }), /non configurato/);
await assert.rejects(collect({ today: '2026-11-30', env: { MATOMO_URL: 'http://stats.upakk.com/', MATOMO_SITE_ID: '1', MATOMO_TOKEN: 't' } }), /non configurato/);

let sent;
globalThis.fetch = async (url, opts) => { sent = { url: String(url), body: String(opts.body) }; return { ok: true, status: 200, json: async () => [{ label: 'c - ass-comites-bruxelles', nb_visits: 4 }] }; };
const r = await collect({ today: '2026-11-30', env: { MATOMO_URL: 'https://stats.upakk.com/', MATOMO_SITE_ID: '1', MATOMO_TOKEN: 'segreto' } });
assert.equal(sent.url, 'https://stats.upakk.com/index.php', 'token mai nell\'URL');
assert.ok(sent.body.includes('token_auth=segreto') && sent.body.includes('date=2026-10-31%2C2026-11-29') && sent.body.includes('flat=1'));
assert.deepEqual(r.communities, { 'ass-comites-bruxelles': { visits: 4 } });
assert.equal(r.schema, 'upakk.leadhunter.results/1');
globalThis.fetch = async () => ({ ok: true, status: 200, json: async () => ({ result: 'error', message: 'token non valido' }) });
await assert.rejects(collect({ today: '2026-11-30', env: { MATOMO_URL: 'https://stats.upakk.com/', MATOMO_SITE_ID: '1', MATOMO_TOKEN: 'x' } }), /token non valido/);
console.log('Lead Hunter results collector checks passed');
