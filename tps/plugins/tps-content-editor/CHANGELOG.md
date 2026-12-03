# Changelog — TPS Content Editor

## 0.1.0 — 2026-12-03
Fase A, fondamenta. Nessuna modifica al Core.
- Archivio dei contenuti: tabelle `content`, `i18n`, `revisions` (append-only, autore firmato), `media`, `redirects`, `seo` (MySQL e SQLite).
- `TpsCeSchema`: validazione con il sottoinsieme JSON Schema generato da Astro (lunghezze in unità UTF-16 come Zod). Una parola chiave sconosciuta ferma il caricamento.
- `TpsCeStore`: salvataggio con revisioni, SEO Autopilot limitato ai campi SEO, rollback, cambio di slug con redirect 301, programmazione, import idempotente e atomico, export deterministico con checksum.
- Formato di scambio `tps-content-export` v1, condiviso con `scripts/content-export-md.mjs` e con il loader `@edomea/tps-theme/lib/content-source` (tema 0.3.0).
- Sezione di stato nel pannello tecnico; cron orario `publish-due`; servizio `content.store`.
