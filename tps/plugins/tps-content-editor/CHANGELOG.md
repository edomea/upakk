# Changelog — TPS Content Editor

## 1.0.0 — 2026-12-03
Redazione completa nel pannello operativo per tutti i provider TPS. Guida d'uso: [GUIDA.md](GUIDA.md).
- **Pannello operativo** (Runtime 1.1 del Core): sezioni **Post**, **Pagine**, **Media**; moduli generati dagli schemi del progetto (testo, numeri, date, elenchi, scelte, foto, JSON); slug dal titolo, contatori dei caratteri; stato bozza / pubblicato / programmato; versioni con ripristino; cambio di indirizzo con redirect 301; protezione dalle sovrascritture (revisione).
- **Ruoli** del Core: Amministratore operativo (tutto), Responsabile editoriale (scrive, traduce, pubblica gli articoli, versioni), Editor (bozze, carica media), Autore (solo le proprie bozze). Gli script solo agli amministratori.
- **Pagine libere multilingua** (tipo `pages`, contratto 1.1): `/<slug>/` e `/<lingua>/<slug>/` solo dove esiste la traduzione.
- **Blocchi** testo, foto, galleria, YouTube, Vimeo, video caricato e **script aggiuntivi** (https o codice, head/body) per pagine, racconti e articoli; validazione oltre lo schema (niente HTML nei testi, niente `</script>`).
- **Traduzioni** dal pannello: campi traducibili ricavati dagli schemi, testo originale come base, automatica / rivista, impronta dell'originale.
- **Media**: caricamento di foto (JPG, PNG, WebP; ridotte a 2400 px e ricodificate senza EXIF/GPS) e video (MP4, WebM) in `<sito>/media/AAAA/MM/`, cartella senza esecuzione di script; testo alternativo obbligatorio; eliminazione solo se non usati; media nell'export (`media`, fuori dal checksum) e nel backup del Core.
- **Pubblicazione automatica**: ogni salvataggio scrive `publish-request.json` nella cartella privata del plugin; il workflow del progetto la legge ogni 10 minuti e pubblica (bozze → solo staging). Anche i programmati, alla scadenza.
- Nessuna migrazione del database: autore della prima versione e dimensioni dei file ricavati dai dati esistenti.
- `TpsCeSchema`: riferimenti JSON locali (`#/definitions/.../properties/...`) e espressioni con `/`.

## 0.4.0 — 2026-12-03
Accesso dell'editor per Claude e SEO Autopilot.
- `TpsCeCli::apply()` (comando `apply`): richieste JSON con operazioni `save`, `translation` (impronta dell'originale completata dall'editor), `seo`, `observe`, `rename` e `rollback`.
  - Un'unica transazione: un errore = nessuna modifica.
  - Firma `claude` o `autopilot`; SEO Autopilot può usare solo `seo`, `observe` e `rollback`.
- Canale `content-requests/*.json` con il workflow "Contenuti - richieste all'editor":
  - esecuzione sul server via cPanel;
  - registro in `content-requests/registro.md`;
  - pubblicazione con `publish: true`.
- L'export riporta `edited`, cioè quante voci sono state modificate nell'editor. Non entra nel checksum.
- Pubblicazione:
  - senza modifiche dell'editor, sito dal database identico ai Markdown;
  - con modifiche, `scripts/pages-kept.mjs`: nessuna pagina indicizzata può sparire, quelle nuove o cambiate vengono elencate nel riepilogo.

## 0.3.0 — 2026-12-03
Il sito si pubblica dal database.
- `TpsCeCli` (`sync`, `export`), eseguito sul server da `backend/tools/content-run.php` tramite cPanel. Non ci sono indirizzi pubblici né token aggiuntivi. Scrive `<privato>/content-export.json` (0600).
- `importBridge()`, il ponte dai Markdown durante il passaggio:
  - aggiunge i contenuti e le traduzioni nuovi;
  - aggiorna solo quelli mai modificati nell'editor (ultima modifica = import);
  - non sovrascrive mai ciò che è stato modificato nell'editor e lo segnala come "protetto";
  - valida tutto prima di scrivere.
- Workflow di pubblicazione (staging e vetrina): il job `contenuti` carica l'export dei Markdown del commit, esegue `sync` sul server e scarica l'export. La build usa `TPS_CONTENT_SOURCE=export`. Finché i Markdown esistono, la build dal database deve essere identica a quella dai Markdown, altrimenti la pubblicazione si ferma. Con il plugin spento o il database da aggiornare si pubblica dai Markdown, con avviso.

## 0.2.0 — 2026-12-03
Multilingua e trasferimento dei contenuti del sito.
- Migrazione 2: `source_hash` in `content` e `revisions`. È l'impronta dell'originale a cui puntano le traduzioni (`data.source_hash`). Per i contenuti importati vale lo SHA-256 del file Markdown, come `scripts/i18n.mjs`, così tutte le traduzioni di oggi restano "aggiornate". Dopo una modifica nell'editor l'impronta si ricalcola; pubblicare o cambiare la bozza non la cambia; il rollback la ripristina.
- Lingue del progetto in `content-schemas/types.json` (da `backend/commerce/locales.json`): sorgente IT, attive EN e PL. `translationStatus()` restituisce per ogni contenuto e lingua attiva lo stato aggiornata, da aggiornare o mancante. `sourceHash()` serve per scrivere traduzioni nuove. Le traduzioni in lingue non attive (ES, FR del blog) restano conservate ed esportate.
- Import dal pannello: azione `content_import` (password + codice), che legge `content-schemas/content-export.json` aggiunto a ogni pubblicazione. `importPreview()` mostra nuovi, modificati e invariati senza scrivere. L'import è ripetibile.
- Sezione Contenuti: copertura delle traduzioni per tipo e lingua; stato del database rispetto ai contenuti pubblicati.
- Formato `tps-content-export` v1: campo `source_hash` per ogni contenuto (anche in `scripts/content-export-md.mjs`).

## 0.1.0 — 2026-12-03
Fase A, fondamenta. Nessuna modifica al Core.
- Archivio dei contenuti: tabelle `content`, `i18n`, `revisions` (append-only, autore firmato), `media`, `redirects`, `seo` (MySQL e SQLite).
- `TpsCeSchema`: validazione con il sottoinsieme JSON Schema generato da Astro (lunghezze in unità UTF-16 come Zod). Una parola chiave sconosciuta ferma il caricamento.
- `TpsCeStore`: salvataggio con revisioni, SEO Autopilot limitato ai campi SEO, rollback, cambio di slug con redirect 301, programmazione, import idempotente e atomico, export deterministico con checksum.
- Formato di scambio `tps-content-export` v1, condiviso con `scripts/content-export-md.mjs` e con il loader `@edomea/tps-theme/lib/content-source` (tema 0.3.0).
- Sezione di stato nel pannello tecnico; cron orario `publish-due`; servizio `content.store`.
