# Development log UPAKK (append-only)

Ogni voce: data, autore/provider, base (branch e SHA), cosa e perché, file, test realmente eseguiti, stato di gate/merge/deploy, prossimo passo. Non modificare le voci precedenti: aggiungere correzioni come nuove voci.

## 2026-12-02 — Claude (chat UPAKK) — Portale Calabria, newsletter, regole TPS v1.0

- Base: `main` @ `fce5f12`. PR #19, merge in `main` @ `40be4f0`, pubblicato su www.upakk.com (workflow Pubblica sito vetrina, verifica: pagine 200, /shop/ 404, newsletter health OK).
- Perché: richiesta del titolare (portale sulla Calabria, newsletter con consenso, titolare uPakk – Aloisio sas, avviso cookie nascosto dai blocca-banner).
- Classificazione: personalizzazione locale del Template (frontend, contenuti, `public/api/newsletter.php`); nessuna modifica a `backend/` (Core).
- Test eseguiti: build staging/produzione/vetrina + `check-seo.mjs`, `check-brand.mjs`, prova locale del modulo newsletter con PHP 8.3 (iscrizione, conferma, invio, cancellazione, limite tentativi), CI verde.
- Prima adozione delle regole TPS v1.0: AGENTS.md, CLAUDE.md, HANDOVER.md, contenuti-programmati.md.

## 2026-12-02 — Claude (chat UPAKK) — Recepimento regole TPS v1.1: uPakk Developer Master

- Base: `main` @ `40be4f0`, branch `tps-v1.1-developer-master`. Solo documentazione: nessun codice, workflow, permesso o protezione modificati.
- Perché: il titolare ha nominato uPakk Developer Master di TPS (regole v1.1, §14–15).
- File: `docs/tps/TPS-CORE-SHARED-DEVELOPMENT-RULES.md` (1.0 → 1.1), `AGENTS.md`, `docs/HANDOVER.md`, `docs/ROADMAP.md` (nuovo, con piano del gate), `docs/DEVELOPMENT-LOG.md` (nuovo).
- Test: nessun test di codice necessario (solo Markdown); build e controlli SEO eseguiti per sicurezza.
- Gate Master: non applicabile (modifica locale). TPS Master Validator: **non implementato**.
- Prossimo passo: inventario verificabile del Core (ROADMAP #1), previa autorizzazione e accesso in lettura ai repository Trasys-it.
