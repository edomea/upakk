# Handover — Editor TPS 2.0 e pubblicazione indipendente da GitHub → nuova chat

> **Stato 04/12/2026**: decisioni prese dal titolare (Decap CMS; architettura confermata, regole TPS v1.2). **Fase 1 fatta**: archivio ed editor nel Core, plugin eliminato (PR `feat/editor-core`). Restano i punti 2, 4, 5, 6 del §7. Guida: [tps/EDITOR.md](tps/EDITOR.md).

Data: 03/12/2026 sera. Da: chat UPAKK (Developer Master). A: nuova chat dedicata all'editor e alla pubblicazione.
Repository `edomea/upakk` (pubblico), base `main` @ `76b685e` o successivo. Leggere prima: [AGENTS.md](../AGENTS.md), [regole TPS](tps/TPS-CORE-SHARED-DEVELOPMENT-RULES.md) (§15), [PLUGIN-RUNTIME](tps/PLUGIN-RUNTIME.md), [README del tema](../tps/themes/tps-base/README.md).

## 1. Perché si riparte
Il titolare ha bocciato l'editor attuale (TPS Content Editor 1.0, PR #54/#55, online da stasera):
- poco intuitivo, pezzi sparsi, nessuna anteprima;
- menu in testata e categorie non modificabili (sono nel codice);
- **ogni modifica passa da una ricostruzione Astro su GitHub Actions**: senza GitHub nulla va online;
- le schede prodotto dell'e-commerce non si possono gestire senza passare da Claude.

Requisiti del titolare (vincolanti):
1. **Indipendente da GitHub per i contenuti**: un articolo, una pagina o una scheda prodotto scritti a mano vanno online dal server. GitHub resta per il codice (tema, Core, plugin).
2. **L'editor fa parte del TPS Core**, non è un plugin: «TPS senza editor non può esistere». Il plugin `tps-content-editor` va eliminato.
3. Editor **open source collaudato**, con anteprima, multilingua, galleria media, sostituzione delle foto.
4. Menu in testata (e piè di pagina) e **categorie modificabili** dal pannello.
5. Sito **velocissimo e responsive** come oggi.
6. Il sito sarà assistito dall'AI: Claude scrive nello stesso archivio; l'editor serve per gli interventi manuali.
7. Budget extra zero (salvo decisioni esplicite del titolare).

## 2. Fatti verificati stasera
- **L'hosting cPanel non ha Node.js**: funzione «Applicazioni» (`passengerapps`) assente dal piano e nessun binario Node. Risorse ampie: 64 processori, 128 GB di memoria, 343 GB liberi. Verificato con il workflow di sola lettura `cpanel-node-check.yml` (PR #56). Quindi **Astro non può girare sul server**.
- **Sveltia CMS** (scelta iniziale del titolare per l'interfaccia) supporta solo backend Git (GitHub, GitLab, Gitea/Forgejo) e non permette backend personalizzati: **non si collega al database del Core**.
- **Decap CMS** (da cui Sveltia deriva) permette backend personalizzati (`CMS.registerBackend`): si può scrivere un backend TPS in PHP sul database del Core. L'interfaccia di backend è orientata ai file e a Git: va scritta e provata con cura.
- Astro non ha un editor nativo.

## 3. Architettura decisa (da dettagliare nella nuova chat)
**Astro disegna il guscio, il Core genera le pagine.**
1. **Astro** (build su GitHub, solo quando cambia la grafica): testata, menu, piè di pagina, stili, componenti e **modelli vuoti** per ogni tipo (pagina, articolo, ricetta, scheda prodotto, elenchi di categoria). Le pagine strutturate del progetto (home, sezioni) restano Astro.
2. **TPS Core** (PHP sul server): al salvataggio dal pannello, o da una richiesta di Claude, riempie il modello con i dati del database (testi per lingua, foto, video, blocchi) e **scrive subito la pagina HTML statica** nella cartella del sito. Aggiorna anche elenchi, sitemap, hreflang e redirect. Online in pochi secondi, senza GitHub né Node.
3. **Dati vivi** (prezzi, disponibilità, carrello): letti dal Core con una piccola API dentro la pagina statica; un cambio di prezzo non rigenera la pagina.
4. Il visitatore riceve sempre file statici: velocità e grafica responsive invariate.

Punti tecnici aperti:
- formato dei modelli esportati dal tema (segnaposto, componenti ripetuti come galleria e video, lingue);
- Markdown → HTML in PHP identico al rendering Astro (stessa libreria lato PHP, per esempio league/commonmark, con prova «HTML identico» contro la build Astro);
- generazione delle immagini responsive (oggi le foto hanno un solo formato);
- il tema cambia → rigenerare tutte le pagine dal Core dopo il deploy del nuovo guscio.

## 4. Editor: proposta da confermare
- **Interfaccia: Decap CMS** (open source), servito dal Core in `/backend/editor/` con utenti, password, TOTP e ruoli del Core (Amministratore operativo, Responsabile editoriale, Editor, Autore). Niente account GitHub. File di Decap serviti dal nostro dominio: la CSP del pannello è `script-src 'self'`.
- **Backend TPS** (JS `registerBackend` + API PHP nel Core): contenuti nel database, revisioni, blocco della revisione, firma dell'autore.
- **Collezioni**: Pagine, Racconti, Articoli Calabria, Ricette, Dispensa, **Prodotti**, **Impostazioni** (Menu testata, Menu piè di pagina, Categorie per tipo, con etichette per lingua e slug).
- **Media**: libreria di Decap → `/media/` sul sito (già esclusa dai deploy e compresa nel backup, PR #54), registrata nel database.
- **Anteprima**: template di anteprima con i CSS del tema. In alternativa l'anteprima vera, cioè la pagina generata dal Core in una cartella di prova.
- **Multilingua**: i18n di Decap (IT originale, EN, PL), con lo stato delle traduzioni.
- Alternativa da valutare se Decap risulta troppo legato a Git: **Editor.js** (editor a blocchi open source) dentro moduli del pannello del Core. Più lavoro di interfaccia, nessun vincolo di backend.

## 5. Prodotti
Il Core ha già l'anagrafica prodotti nel pannello operativo (`backend/catalog/`: `catalog-core.php` schema, `catalog-actions.php` salvataggi e pubblicazione, `catalog-ai.php` ricerca EAN/OpenFoodFacts e traduzioni, `catalog-view.php`), con le sezioni **Anagrafica prodotti** e **Lotti e scadenze**. In produzione sono spente (`backend/site.php`: `sections_off` commerce, logistics, products, stock). Da decidere: integrarla come collezione «Prodotti» dell'editor o tenerla come modulo dedicato. In ogni caso deve generare le schede statiche dal Core (§3) e leggere prezzi e stock dal vivo. La chat e-commerce/logistica ha i suoi handover: `claude/2026-11-29-handover-ecommerce-logistica.md`, `claude/2026-11-30-anagrafica-prodotti.md`, `claude/2026-11-30-shop-su-misura.md`.

## 6. Cosa c'è oggi (da riusare o ritirare)
| Parte | Stato | Destino proposto |
|---|---|---|
| Plugin `tps-content-editor` 1.0 (database `twc_p_tps_content_editor_*`, revisioni, redirect, archivio SEO, media, richieste di Claude `content-requests/`) | online, acceso | logica (`Store`, `Schema`, `Cli`) e dati **spostati nel Core**; interfaccia `Editor.php` e plugin **eliminati** |
| Runtime 1.1 (`opSection`, `opAction`, `?plugin_asset=`) | online | resta (serve agli altri plugin) |
| Tema 0.5.1, contratto 1.1.0 (`pages`, blocchi, script, `Blocks`, `Video`, `Scripts`, `Page`) | online | base dei modelli del guscio |
| Pubblicazione: job `contenuti` nei deploy, `contenuti-pubblica.yml` (ogni 10 minuti), `contenuti-richieste.yml` | online | sostituiti dalla generazione nel Core; GitHub solo per tema e codice |
| `/media/` esclusa dai deploy, backup con i media | online | resta |
| Guida `tps/plugins/tps-content-editor/GUIDA.md` | ritirata (04/12) | sostituita da `docs/tps/EDITOR.md` |
| SEO Autopilot e calendario editoriale (Claude, mercoledì, venerdì, domenica) | attivi tramite `content-requests/` | continuano; poi scrivono nel Core |

## 7. Piano proposto per la nuova chat
1. Piano dettagliato al titolare (§15) e decisione Decap o Editor.js.
2. **Prova su una scheda prodotto sullo staging**: modello dal tema, generazione PHP dal Core, prezzo vivo, modifica dall'editor con anteprima e foto dalla galleria.
3. Spostamento di Store, Schema e dati del Content Editor nel Core (migrazione, prova sui dati reali), eliminazione del plugin.
4. Pagine, articoli e ricette generati dal Core, con prova «HTML identico» contro la build Astro prima del passaggio di ogni sezione.
5. Menu, piè di pagina e categorie modificabili (Impostazioni).
6. Ritiro dei workflow di pubblicazione dei contenuti; guida d'uso nuova.

## 8. Regole
- §15 prima di ogni modifica di codice (repository, branch, SHA, piano, impatti); poi `DEVELOPMENT-LOG.md`, `HANDOVER.md`, `ROADMAP.md`.
- Autorizzazione permanente per le operazioni GitHub; pubblicazioni del portale autonome (deciso dal titolare) con backup obbligatorio; test verdi prima del merge; merge di `main`, mai rebase.
- Indicizzazione: nessuna pagina presente su Google può sparire; i cambi di indirizzo passano da redirect 301.
- Repository pubblico: nessun segreto né dato reale.
