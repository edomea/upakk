// Test del collettore senza rete: fetch simulato con risposte delle API ufficiali.
import assert from 'node:assert/strict';
import { periods, parseTrendsRss, matchTopic, collect } from './collect-radar.mjs';

assert.deepEqual(periods('2026-11-30'), { cur: { from: '2026-11-23', to: '2026-11-29' }, prev: { from: '2026-11-16', to: '2026-11-22' } });
assert.deepEqual(periods('2026-12-03').cur, { from: '2026-11-23', to: '2026-11-29' }, 'a metà settimana vale la settimana chiusa');

const rss = `<?xml version="1.0"?><rss><channel><item><title>receta de lasaña</title><pubDate>Fri, 28 Nov 2026 10:00:00 +0100</pubDate></item><item><title><![CDATA[Real Madrid &amp; Barça]]></title><pubDate>x</pubDate></item></channel></rss>`;
assert.deepEqual(parseTrendsRss(rss), [{ title: 'receta de lasaña', date: '2026-11-28' }, { title: 'Real Madrid & Barça', date: null }]);
const topics = [{ id: 'nduja', label: "'Nduja", queries: { es: 'nduja' } }, { id: 'pasta-fatta-in-casa', label: 'Pasta fatta in casa', queries: { es: 'pasta casera' } }];
assert.equal(matchTopic('Nduja picante', topics), 'nduja');
assert.equal(matchTopic('pasta', topics), 'pasta-fatta-in-casa');
assert.equal(matchTopic('Real Madrid', topics), null);
assert.equal(matchTopic('a', topics), null);

const calls = [];
globalThis.fetch = async (url) => {
  const u = String(url); calls.push(u);
  const ok = (body, text = false) => ({ ok: true, status: 200, json: async () => body, text: async () => (text ? body : JSON.stringify(body)) });
  if (u.startsWith('https://it.wikipedia.org/w/api.php')) {
    const title = new URL(u).searchParams.get('titles');
    if (title === "'Nduja") return ok({ query: { pages: [{ title, langlinks: [{ lang: 'fr', title: "'Nduja" }, { lang: 'pl', title: 'Nduja' }] }] } });
    return ok({ query: { pages: [{ title, missing: true }] } });
  }
  if (u.startsWith('https://wikimedia.org/')) {
    const items = [];
    for (let d = 16; d <= 29; d++) items.push({ timestamp: `202611${d}00`, views: d >= 23 ? 30 : 20 });
    return ok({ items });
  }
  if (u.startsWith('https://trends.google.com/trending/rss')) {
    if (u.endsWith('geo=LU')) return { ok: false, status: 404, json: async () => ({}), text: async () => '' };
    return ok(rss, true);
  }
  throw new Error('rete non attesa: ' + u);
};
const snap = await collect({ today: '2026-11-30', env: {} });
assert.equal(snap.schema, 'upakk.leadhunter.radar/1');
assert.deepEqual(snap.period, { from: '2026-11-23', to: '2026-11-29' });
const fr = snap.signals.find((s) => s.source === 'wikipedia' && s.lang === 'fr' && s.topic === 'nduja');
assert.deepEqual([fr.current, fr.previous, fr.market], [210, 140, null], 'somma settimanale delle visite');
assert.equal(snap.sources.wikipedia.status, 'partial', 'voci mancanti segnalate');
assert.equal(snap.sources.youtube.status, 'not_configured');
assert.equal(snap.sources.instagram_hashtags.status, 'not_configured');
assert.equal(snap.sources.google_trends_rss.status, 'partial', 'LU senza feed');
assert.ok(snap.mentions.every((m) => m.source === 'google_trends_rss' && m.term === 'receta de lasaña'), 'solo voci di cucina, niente sport');
assert.ok(!calls.some((u) => /facebook|instagram|tiktok|googleapis/.test(u)), 'nessuna chiamata a fonti non configurate');
assert.ok(calls.every((u) => u.startsWith('https://')), 'solo https');
console.log('Lead Hunter collector checks passed');
if (process.env.LH_TEST_OUT) { const { writeFile } = await import('node:fs/promises'); await writeFile(process.env.LH_TEST_OUT, JSON.stringify(snap)); }
