#!/usr/bin/env node
// Lead Hunter — esiti per community dalla Reporting API di Matomo (report Campagne, parola chiave = id community).
// Uso: node scripts/leadhunter/collect-results.mjs --out out/results.json [--today 2026-11-30]
// Variabili: MATOMO_URL (https, slash finale), MATOMO_SITE_ID, MATOMO_TOKEN (utente di sola lettura).
// Conserva solo numeri aggregati per community già presenti in communities.json: nessun dato di visitatori.
import { readFile, writeFile, mkdir } from 'node:fs/promises';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const args = Object.fromEntries(process.argv.slice(2).reduce((acc, a, i, all) => (a.startsWith('--') ? [...acc, [a.slice(2), all[i + 1]]] : acc), []));

/** Righe "campagna - parola chiave" (flat=1) → visite per id community noto. */
export function aggregate(rows, knownIds) {
  const known = new Set(knownIds);
  const out = {};
  for (const r of Array.isArray(rows) ? rows : []) {
    const label = String(r.label ?? '').toLowerCase();
    const i = label.lastIndexOf(' - ');
    const id = i >= 0 ? label.slice(i + 3).trim() : '';
    if (!known.has(id)) continue;
    const visits = Number(r.nb_visits ?? 0);
    if (!Number.isFinite(visits) || visits < 0) continue;
    out[id] = { visits: (out[id]?.visits ?? 0) + Math.round(visits) };
  }
  return out;
}

export async function collect({ today, env = process.env }) {
  const base = env.MATOMO_URL ?? '';
  if (!/^https:\/\/[a-z0-9.-]+\/$/.test(base) || !/^[0-9]{1,6}$/.test(env.MATOMO_SITE_ID ?? '') || !env.MATOMO_TOKEN) throw new Error('Matomo non configurato');
  const communities = JSON.parse(await readFile(join(ROOT, 'backend', 'leadhunter', 'communities.json'), 'utf8')).communities;
  const ids = communities.filter((c) => c.kind !== 'ricerca').map((c) => c.id);
  const end = new Date(`${today}T00:00:00Z`); end.setUTCDate(end.getUTCDate() - 1);
  const start = new Date(end); start.setUTCDate(end.getUTCDate() - 29);
  const range = `${start.toISOString().slice(0, 10)},${end.toISOString().slice(0, 10)}`;
  // Token nel corpo POST, mai nell'URL.
  const body = new URLSearchParams({ module: 'API', method: 'Referrers.getCampaigns', idSite: env.MATOMO_SITE_ID, period: 'range', date: range,
    format: 'JSON', flat: '1', filter_limit: '-1', token_auth: env.MATOMO_TOKEN });
  const res = await fetch(`${base}index.php`, { method: 'POST', body, headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, signal: AbortSignal.timeout(60000) });
  if (!res.ok) throw new Error(`Matomo HTTP ${res.status}`);
  const rows = await res.json();
  if (rows && !Array.isArray(rows) && rows.result === 'error') throw new Error(`Matomo: ${String(rows.message).slice(0, 160)}`);
  return { schema: 'upakk.leadhunter.results/1', generated_at: new Date().toISOString(), period: `30 giorni al ${range.split(',')[1]}`, source: 'matomo', communities: aggregate(rows, ids) };
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  const out = args.out ?? 'out/results.json';
  const data = await collect({ today: args.today ?? new Date().toISOString().slice(0, 10) });
  await mkdir(dirname(out), { recursive: true });
  await writeFile(out, JSON.stringify(data, null, 1) + '\n');
  console.log(`${Object.keys(data.communities).length} community con visite (${data.period}) → ${out}`);
}
