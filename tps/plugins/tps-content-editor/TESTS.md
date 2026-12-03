# Test eseguiti — TPS Content Editor 1.0.0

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

## 0.2.0 (2026-12-03)
| Test | Esito locale |
|---|---|
| anteprima dell'import senza scritture; dopo l'import tutto "invariato" | ✅ |
| multilingua: 50/50 traduzioni importate "aggiornate"; mancanti segnalate (Calabria, 4 ricette); ES/FR conservate | ✅ |
| originale modificato (anche dall'autopilot) → traduzioni "da aggiornare"; rollback → di nuovo "aggiornate"; pubblicazione di un programmato → impronta invariata | ✅ |
| traduzione nuova con `sourceHash()` → "aggiornata" | ✅ |
| runtime: sezione con import proposto (password + codice), import dal pannello 85 nuovi, ripetuto 85 invariati, database = contenuti del sito | ✅ |
| MySQL: migrazioni 1 e 2 ripetibili, import, export identico | ✅ (MariaDB locale; MySQL 8.4 in CI) |

## 1.0.0 (2026-12-03)
| Test | Esito locale |
|---|---|
| `tests/EditorTest.php` — moduli generati dagli schemi (racconto, pagina, traduzione); Editor senza script né pubblicazione | ✅ |
| ruoli: Editor salva solo bozze e non modifica i pubblicati; Autore solo le proprie bozze; Responsabile editoriale pubblica; pagine solo con `pages.manage`; script inviati da chi non è amministratore ignorati | ✅ |
| apri e salva senza modifiche → nessuna revisione; revisione superata → rifiutato | ✅ |
| blocchi non validi rifiutati: HTML nel testo, codice YouTube errato, JSON rotto, script con `</script>`, script non https | ✅ |
| media: foto 3000×2000 ridotta a 2400×1600 e ricodificata, senza testo alternativo rifiutata, id doppione rifiutato, video MP4 accettato, file PHP rifiutato, `.htaccess` senza esecuzione, file in uso non eliminabile, file libero eliminato | ✅ |
| pagina multilingua con foto, galleria, video, testo e script; traduzione EN con blocchi tradotti "aggiornata"; media nell'export con dimensioni; checksum invariato nella forma | ✅ |
| richieste di pubblicazione: bozza → solo anteprima, pubblicazione → sito; cambio di indirizzo con redirect; versioni | ✅ |
| Runtime 1.1: sezioni e azioni operative (capacità, nomi `p_*`), file statici solo da plugin acceso, percorso valido e impronta pubblicata | ✅ |
| `tests/content-editor-runtime.php` — sezioni Post/Pagine/Media e azioni registrate dal runtime, permessi, sezione Post del pannello operativo; sezioni per ruolo nel Core | ✅ |
| Prova "HTML identico": la build della PR (Markdown) è identica a `main`, vetrina 170 file e staging 215 | ✅ |
| Prova dal vivo in locale: export dal database con pagina `chi-siamo` (IT + EN, foto caricata, YouTube, script) e video Vimeo aggiunto a un articolo Calabria → build: `/chi-siamo/` e `/en/chi-siamo/` (nessuna `/pl/` senza traduzione), hreflang corretti, sitemap; lettore YouTube solo al clic; `pages-kept`: 0 pagine mancanti | ✅ |
| Progetto di partenza `tps-starter` con pagina d'esempio: build riuscita | ✅ |
