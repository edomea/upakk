# Test eseguiti — TPS Content Editor 0.1.0

Data: 2026-12-03. Ambiente locale: PHP 8.3 (pdo_sqlite, pdo_mysql), Node 22, MariaDB 10 (al posto di MySQL 8.4, che gira in CI). CI GitHub: PHP 8.4 + MySQL 8.4 (vedi la PR).

| Test | Esito locale |
|---|---|
| `tests/ContentEditorTest.php` — schemi reali del progetto: ricetta reale valida; obbligatori, enum, campi non previsti, minimi/massimi, date impossibili, lunghezza UTF-16, minItems, percorsi degli errori negli elenchi; corpo con HTML, commenti, `javascript:`, caratteri di controllo rifiutato | ✅ |
| import di tutti i contenuti di oggi (35 contenuti + 50 traduzioni), stato da `draft`; reimport idempotente senza nuove revisioni | ✅ |
| export dal database identico all'export dai Markdown: **checksum PHP = checksum Node** | ✅ |
| checksum alterato rifiutato; import con un solo contenuto non valido → nessuna scrittura; traduzione senza origine rifiutata | ✅ |
| modifica, salvataggio identico ignorato, SEO Autopilot solo sui campi SEO e validato, storico firmato, rollback (anche della traduzione) → export di nuovo identico | ✅ |
| articolo di Claude programmato: escluso dall'export, pubblicato dal cron alla scadenza con `draft=false`; slug e tipo non gestito rifiutati | ✅ |
| cambio di slug: redirect 301, catene risolte, traduzioni collegate, nessun redirect su se stesso | ✅ |
| archivio SEO: osservazioni per pagina, metriche non ammesse rifiutate, filtro per periodo | ✅ |
| forma canonica uguale a `JSON.stringify` (numeri, unicode, U+2028, ordine delle chiavi) | ✅ |
| `tests/content-editor-runtime.php` (uPakk) — caricato dal TPS Plugin Runtime con `.twc-files.json`: attivazione, 6 tabelle col prefisso, sezione, servizio, cron; file alterato → non caricato | ✅ |
| `tests/content-editor-mysql.php` (uPakk) — migrazione, import, export identico, utf8mb4 (emoji, accenti), unicità tipo/slug, archivio SEO | ✅ su MariaDB locale; MySQL 8.4 in CI |
| Prova "HTML identico": build dai Markdown vs build dall'export, **vetrina 170 file e staging 215 file identici**; build della PR identica a `main` | ✅ |
