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

## 2026-12-02 — Claude (chat UPAKK) — Decisione: Core e plugin ufficiali nel repository uPakk

- Base: branch `tps-v1.1-developer-master` @ `844899f` (PR #20, non ancora unita), da `main` @ `40be4f0`. Solo documentazione.
- Decisione del titolare: il TPS Core originale e i plugin saranno custoditi nel repository `edomea/upakk`. In contrasto con il testo v1.1 (§5 repository dedicato `tps-core`, §14 sorgente "indipendente da uPakk"): prevale la decisione del titolare, segnalata per una v1.2.
- File: `AGENTS.md`, `docs/ROADMAP.md` (struttura proposta `tps/core`, `tps/plugins/<id>`, `tps/registry.json` e punti da gestire), `docs/HANDOVER.md`.
- Nessun file di codice spostato. Prossimo passo: approvazione della struttura, poi inventario del Core (ROADMAP #1).

## 2026-12-02 — Claude (chat UPAKK) — Piano SEO, TPS Content Editor e SEO Dashboard

- Base: branch `tps-v1.1-developer-master` @ `1463530` (PR #20, non unita), nuovo branch `docs/piano-content-editor-seo`. Solo documentazione.
- Richiesta del titolare: ottimizzazione SEO, dashboard SEO, plugin TPS Content Editor con i post nel suo database, trasferimento nel database di ricette, dispensa e articoli Calabria.
- File: `docs/tps/PIANO-CONTENT-EDITOR-E-SEO.md` (nuovo), `docs/ROADMAP.md` (righe 5a, 5b, 5c).
- Verificato: nessun editor di contenuti nel Core attuale; Core su MySQL; Search Console non collegato; 22 traduzioni EN/PL mancanti.
- Nessun codice, workflow, permesso o deploy modificato. Prossimo passo: fase 0 (traduzioni e Search Console).

## 2026-12-02 — Claude (chat UPAKK) — Decisioni: niente staging per il portale, plugin Backup su Google Drive

- Base: branch `docs/piano-content-editor-seo` (PR #21). Solo documentazione.
- Decisioni del titolare: sviluppo subito; Core e plugin del portale installati direttamente su www.upakk.com; SEO Manager con OpenSEO e autopilot AI; nuovo plugin `tps-backup` su Google Drive (quotidiano con 7 copie, prima di ogni aggiornamento, manuale).
- Ordine aggiornato: Backup → Content Editor (con trasferimento verificato) → SEO Manager → OpenSEO → autopilot.
- Autopilot impostato su "proposto dall'AI, approvato dal titolare" finché il titolare non decide diversamente.

## 2026-12-02 — Claude (chat UPAKK) — Decisione: autopilot SEO pieno; tema indipendente in Astro

- Il titolare autorizza l'autopilot SEO ad agire senza la sua approvazione. Annotate le salvaguardie tecniche (revisioni annullabili, limiti di frequenza, ritorno automatico in caso di calo, nessuna produzione in serie, rapporto settimanale).
- Confermato nel piano: il tema grafico resta in Astro nel repository; il database del Content Editor contiene solo contenuti strutturati.
- La chiave API AI e il suo tetto di spesa restano da autorizzare separatamente (budget extra zero).
