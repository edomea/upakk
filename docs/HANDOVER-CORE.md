# Handover — chat TPS Core (06/12/2026)

Documento di passaggio per la nuova chat dedicata al **TPS Core**. La chat precedente ha lavorato su editor nel Core (fasi 1–2), migrazione Staging → Live, TPS Release e prima installazione dal pannello. Punto di partenza: `main` @ `f4fcbd4` (06/12/2026, merge della PR #115); verificare sempre l'ultimo commit remoto prima di iniziare.

## 1. Da leggere prima di toccare il codice
1. [AGENTS.md](../AGENTS.md): regole comuni a tutte le chat. Nota: cita ancora le regole v1.1, il testo in vigore è la **v1.3**.
2. [TPS Core Shared Rules v1.3](tps/TPS-CORE-SHARED-DEVELOPMENT-RULES.md), in particolare §1 (regola di composizione), §9 (editor del Core), §15 (rendicontazione).
3. [HANDOVER.md](HANDOVER.md), [DEVELOPMENT-LOG.md](DEVELOPMENT-LOG.md) (solo in aggiunta), [ROADMAP.md](ROADMAP.md).
4. Guide del Core: [EDITOR.md](tps/EDITOR.md), [EDITOR-FASE2.md](tps/EDITOR-FASE2.md), [RELEASE.md](tps/RELEASE.md), [PLUGIN-RUNTIME.md](tps/PLUGIN-RUNTIME.md), [IMMAGINI.md](tps/IMMAGINI.md), [RICERCA.md](tps/RICERCA.md).

## 2. Regole del titolare che valgono per questa chat
- Si lavora solo in `edomea/upakk`: branch, PR, **merge commit** (mai rebase), test verdi prima del merge, poi pubblicazione. Autorizzazione permanente per GitHub, workflow e pubblicazione su staging e www.
- Prima di modificare il codice si comunicano repository, branch, SHA, piano e impatti (§15). Dopo ogni intervento si aggiornano DEVELOPMENT-LOG, HANDOVER e ROADMAP.
- Repository pubblico: niente segreti né dati reali. La CI blocca domini e nomi di server di altri progetti e chiavi riconoscibili (elenco nel controllo dei segreti di `ci.yml`): non scriverli nemmeno nella documentazione.
- **Composizione TPS (v1.3, 05/12/2026)**: un solo Core; plugin comuni installabili su ogni Core, anche se nati per un altro progetto TPS; **un tema Astro sviluppato per ogni sito**; un e-commerce uguale per tutti. Il tema è il "format" (tipi di contenuto, campi, struttura delle pagine), l'editor è del Core ed è uguale per tutti: un tema di ricette non si adatta al fotovoltaico. Ogni sito parte dalla base comune (`@edomea/tps-theme`: pagina, articolo, foto, cookie, lingue) e aggiunge i suoi tipi.
- Niente editor alternativi. Plugin in `backend/plugins/<id>/`, rimovibili cancellando la cartella senza fermare il sito.
- Ricette: niente `aggregateRating`, `nutrition` o `video` senza dati reali.
- **Fotovoltaico Pro**: nessuna pubblicazione reale senza il via esplicito del titolare.
- Opzioni di collegamento dello staging in **Staging > Opzioni**, operazioni in **Staging > Operazioni**.

## 3. Mappa del Core (`backend/`)
| Area | File principali |
|---|---|
| Accesso, attivazione, pannelli | `index.php` (`tokenValid`, `activationDigest`), `dashboard-view.php`, `operational-view.php`, `rbac-core.php` |
| Archivio contenuti ed editor | `content/content-store.php`, `content-schema.php`, `content-media.php`, `content-editor.php`, `editor-http.php`, `editor/` (Decap CMS) |
| Pagine generate dal Core | `content/content-markdown.php`, `content-pages.php`, `content-publish.php` (`TpsPagePublisher`), `content-preview.php`, `content-models/` (dal deploy) |
| Staging → Live | `content/content-promote.php`, `content-promote-api.php` (`TpsPromoteLink`, firma HMAC, op `pair`), `promote-http.php`, `promote-api.php` |
| TPS Release e installazione | `release/release-core.php` (`TpsRelease`), `release/release-http.php` |
| Plugin | `plugin-runtime.php`, `plugin-manager.php`, `plugin-session.php` |
| Altro | `search.php`, `image-variants.php` (contratto `images.variants`), `backup*`, `security/`, `smtp-core.php` |

Workflow: `tps-release.yml` (Controllo → Pubblicazione → Installazione → Verifica), `tps-install.yml`, `tps-install-pulizia.yml` (solo domini `prova…`), `deploy-staging.yml`, `deploy-vetrina.yml`, `html-identity.yml`. Librerie: `scripts/release-package.sh`, `scripts/cpanel-lib.sh`. Prove: `scripts/test-php.sh`, `tests/e2e/pages-identity.mjs`.

## 4. Stato verificato
- **Editor fase 1**: fatto (archivio nel Core, Decap CMS, plugin `tps-content-editor` eliminato).
- **Editor fase 2**: tappe 1–6 fatte per Pagina, Post ed elenco del blog del tema base (prova "HTML identico" verde in CI). uPakk ha `core_pages` tutto spento: i suoi contenuti si pubblicano ancora via GitHub. Tappa 7 (anteprima in cartella privata) da fare; oggi c'è l'anteprima nella pagina vera (`content-preview.php`).
- **Staging → Live via API**: fatto (richieste firmate, eliminazioni, conflitti, seed).
- **TPS Release**: aggiornamento dal pannello fatto ma **mai eseguito per davvero** (manca il token GitHub). Prima installazione dal pannello con collegamento automatico (impronte `sha256` del token di attivazione e della chiave, op `pair`): collaudata su `prova.upakk.com` (run 47509893625, tutto verde) e cancellata (run 47510143866, nulla residuo).
- Pannello tecnico: la voce "Pubblicazione" è confluita in **Staging**, con schede Operazioni e Opzioni (PR #105). Su www arriva con la prossima pubblicazione del software.

## 5. Particolarità di cPanel già risolte (non riscoprirle)
- Un sottodominio nuovo nasce con `php.ini` nella cartella: accettato solo in modalità prova.
- `VersionControl/create` clona su `main` e ignora il branch: serve `VersionControl/update` sul branch di installazione (causa principale dei primi fallimenti).
- Durante il primo clone il deploy restituisce `deploy_id` nullo: ciclo di riprova (48×15 s) che controlla `version.txt`.
- Il clone Git non si cancella con Fileman (oggetti in sola lettura): cron una tantum `chmod -R u+w; rm -rf` limitato a `~/repositories/tps-prova*`, poi rimosso.
- `app.key` in base64 (accettata da `webCoreDecodeKey`): serve al collegamento.
- CSS del pannello: le regole `nav a` invadono le schede, quindi selettori `.dash .promote-tabs`.

## 6. Prossimo punto di ripartenza (in ordine)
1. **Titolare**: creare il token GitHub fine-grained (repo `edomea/upakk`; Actions lettura/scrittura, Contents lettura) e incollarlo in Staging > Opzioni → Collegamento con GitHub. Poi primo aggiornamento reale di www dal pannello, da seguire.
2. **Ripristino automatico** (job `Ripristino` di `tps-release.yml`): copia della radice prima del deploy e ritorno alla copia se la verifica fallisce; lo stato "Ripristinato" è già previsto dal pannello.
3. **Viste di uPakk come modelli del Core** (Ricette, Dispensa, Articoli Calabria, elenchi, home), estendendo la prova "HTML identico" a uPakk e accendendo `core_pages` tipo per tipo, prima sullo staging.
4. **Fase 3**: menu, piè di pagina, categorie; ritiro dei workflow dei contenuti via GitHub.
5. Allineare AGENTS.md alle regole v1.3.
6. In sospeso, da chiarire con il titolare: articoli programmati sullo staging; adozione in Fotovoltaico Pro (editor, Release, installazione: solo con il suo via); inventario e confronto del Core con Fotovoltaico Pro (ROADMAP #1–#4).

## 7. Altre chat attive su `main` (coordinarsi, non sovrascrivere)
SEO Manager e auto-SEO, Image Optimizer, Newsletter e social, Logistica/InPost, Lead Hunter (PR #4, #5, #7 aperte). Prima di ogni branch: `git pull` di `main` e controllo delle PR aperte.
