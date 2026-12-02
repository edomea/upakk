# Piano: SEO del portale, TPS Content Editor, SEO Dashboard

Stato: **proposta** del 02/12/2026 (chat UPAKK, Developer Master). Nulla di quanto descritto è implementato.
Richiesta del titolare: ottimizzare la SEO per far conoscere uPakk; dashboard di controllo SEO; plugin TPS Content Editor con i post pubblicati nel suo database; trasferire nel database le pagine già costruite (ricette, dispensa, Calabria).

Vincolo che guida tutto il piano: **l'indicizzazione di www.upakk.com non si tocca**. Le pagine restano HTML statico generato da Astro, agli stessi indirizzi, con lo stesso contenuto. Cambia solo da dove Astro legge i testi.

## Situazione verificata (02/12/2026)

- `backend/` (Core) usa MySQL via PDO (`site-config.php`), Plugin Manager con pacchetti firmati `twc-plugin-api-1`. Nessun editor di contenuti presente.
- I contenuti stanno in Markdown nel repository: 13 ricette, 14 pagine dispensa, 7 articoli Calabria, traduzioni EN/PL in `src/content/translations/`. Astro li legge con il loader `glob` (`src/content.config.ts`).
- Mancano 22 traduzioni EN/PL (4 ricette nuove e 7 articoli): pagine che oggi non esistono in inglese e polacco.
- Dati strutturati già presenti: Organization, WebSite, Recipe, Article, BreadcrumbList; sitemap con hreflang; robots; og:image per pagina.
- Search Console **non collegato**. Progetto OpenSEO "uPakk" esistente, senza account Google collegato, 325 crediti residui.

## Fase 0 — SEO subito (senza Core)

| # | Attività | Chi | Costo |
|---|---|---|---|
| 0.1 | Google Search Console (proprietà di dominio `upakk.com`), invio sitemap; Bing Webmaster Tools | titolare (verifica DNS) | zero |
| 0.2 | 22 traduzioni mancanti EN/PL scritte a mano | Claude | zero |
| 0.3 | Ricerca parole chiave mirata (ricette calabresi, singoli piatti, "trasferirsi in Calabria", radici, emigrazione) e revisione di titoli, descrizioni, H1 | Claude, OpenSEO entro i crediti residui | crediti già disponibili |
| 0.4 | IndexNow (Bing, Yandex) a ogni pubblicazione; `ItemList` sugli indici ricette/dispensa/Calabria; `sameAs` social nell'Organization | Claude, PR | zero |
| 0.5 | Fuori dal sito: profilo Google Business di uPakk a Cirò Marina; contatti con associazioni di calabresi all'estero, chef e produttori per link e citazioni; ogni contenuto nuovo rilanciato via newsletter e social | titolare + Claude (testi) | zero |

## Decisioni del titolare (02/12/2026, 15:38–15:43)

- Sviluppo subito; **per il portale niente staging**: Core e plugin si installano direttamente su www.upakk.com. Lo staging resta per l'e-commerce.
- Plugin da sviluppare: **TPS Content Editor**, **TPS SEO Manager** (controllo sito, dashboard risultati, integrazione OpenSEO, autopilot SEO con AI), **TPS Backup** su Google Drive.
- Compensazioni proposte per l'assenza di staging: test automatici in CI con database di prova; controllo "HTML identico" prima del cambio sorgente; backup verificato prima di ogni installazione o aggiornamento, con ritorno alla versione precedente.

## Fase 1 — Core in produzione e backup (nel Core)

> Decisione del titolare (02/12/2026, 17:12): il **backup resta un elemento del Core**, non un plugin. Il meccanismo di esecuzione dei plugin è progettato in [PLUGIN-RUNTIME.md](PLUGIN-RUNTIME.md).

Installazione del Core su www.upakk.com in `/backend/` (noindex, MFA, database dedicato). Le pagine pubbliche non cambiano. **Il plugin di backup è il primo a essere installato**, perché protegge tutto il resto.

**`tps-backup` (destinazione Google Drive)**
- Usa il motore già presente nel Core (`backup-engine.php`, `backup-mysql.php`, `backup-snapshot.php`, `backup-bundle.php`, `backup-restore-preview.php`): archivio cifrato con chiave pubblica prima dell'invio. Su Drive non arriva mai nulla in chiaro (ci sono dati personali, es. iscritti newsletter). La chiave di ripristino resta solo al titolare, fuori dal server.
- Contenuto: database del portale, database newsletter, cartelle dei media e configurazione del Core.
- Quando:
  - **quotidiano** via cron di cPanel (notte), conserva gli **ultimi 7**;
  - **automatico prima di ogni aggiornamento** di Core o plugin: se il backup o la sua verifica falliscono, l'aggiornamento viene bloccato;
  - **manuale** dal pannello ("Backup ora", con motivo) prima di ogni intervento tecnico.
  - I backup automatici pre-aggiornamento e quelli manuali hanno una rotazione separata (ultimi 7 di quel tipo), così una serie di interventi non cancella i quotidiani. Da confermare.
- Verifica dopo l'invio: confronto dell'impronta del file su Drive con quella locale; prova di ripristino isolata (anteprima, senza toccare i dati vivi) una volta al mese.
- Accesso a Drive: OAuth dell'account Google del titolare con permesso `drive.file` (il plugin vede solo i file che crea lui), token conservato nella cartella privata del Core. L'app Google va messa "In produzione": in modalità test i token scadono dopo 7 giorni.
- Avvisi email in caso di errore; stato e storico nel pannello.

Inventario `backend/` vs `Trasys-it/fotovoltaico-pro` e cartella `tps/core/`: restano necessari per consolidare il Core, ma non bloccano l'avvio.

## Tema grafico

Il tema resta **indipendente, in Astro, nel repository** (layout, componenti, CSS, viste). Il database contiene solo contenuti strutturati (campi dello schema e testo Markdown limitato, niente HTML libero né stili). Cambiare il tema non tocca il database; cambiare un contenuto non tocca il tema. Le modifiche al tema seguono il flusso del codice (PR, test, deploy).

## Fase 2 — Plugin `tps-content-editor`

Nasce dal prototipo FVP (`feature/fvp-phase3-pages-editor`, PR #56) come previsto da ROADMAP #5, generalizzato per Astro.

**Database (MySQL del Core, prefisso `tps_ce_`)**
- `content`: id, tipo (ricetta, ingrediente, articolo, racconto), slug, stato (bozza, programmato, pubblicato), data di pubblicazione e aggiornamento, campi in JSON validati con lo stesso schema di `src/content.config.ts`, foto.
- `content_i18n`: traduzioni per lingua, con hash della versione italiana, flag macchina/revisionata.
- `revisions`: storico append-only di ogni salvataggio.
- `media`: manifesto foto con licenza, autore, fonte (oggi `src/data/foto.json`).
- `redirects`: vecchio indirizzo → nuovo (301) quando si rinomina uno slug, così nessuna pagina indicizzata va persa.

**Ruoli (RBAC del Core)**: autore, revisore, editore (pubblica), amministratore. Accesso con doppio fattore.

**Editor**: modulo per tipo generato dallo schema; anteprima; pannello SEO per singolo post (anteprima del risultato Google, lunghezza titolo/descrizione, alt delle foto, link interni, copertura lingue, traduzioni scadute).

**Collegamento con Astro**
1. Il plugin espone `GET /backend/api/content/export` (sola lettura, token dedicato): JSON con tutti i contenuti pubblicati, traduzioni e checksum.
2. Nel workflow di pubblicazione, prima della build, si scarica l'export; in `src/content.config.ts` il loader `glob` viene sostituito da un loader che legge l'export. Le viste non cambiano.
3. "Pubblica" nell'editor avvia il workflow GitHub (`repository_dispatch`, token con il solo permesso Actions sul repository). In alternativa senza token: controllo programmato che ricostruisce solo se il checksum è cambiato.
4. Ogni pubblicazione salva l'export anche nel repository (`content-snapshot/`): copia di sicurezza e storico, **non** più sorgente.

## Fase 3 — Trasferimento delle pagine esistenti nel database

1. Script `scripts/content-export-md.mjs`: converte Markdown e traduzioni nel formato dell'export.
2. Import idempotente nel plugin (per tipo + slug), prima su staging.
3. **Prova di non regressione**: build A dai Markdown attuali, build B dall'export del database. L'HTML deve risultare identico (a parte date di build). Solo con esito identico si cambia sorgente in produzione: è la garanzia che Google non veda differenze.
4. Passaggio: le attività programmate (ricetta il venerdì, tradizioni il mercoledì, luoghi la domenica) smettono di scrivere Markdown e creano i contenuti tramite API dell'editor. Durante il passaggio restano in pausa al massimo un ciclo.
5. I Markdown di `src/content/{ricette,dispensa,calabria}` vengono rimossi dal sorgente con una PR dedicata, dopo una settimana di funzionamento verificato.

## Fase 4 — Plugin `tps-seo-manager`

Controllo del sito e dashboard dei risultati nel Core, sezione SEO:
- **Search Console** (API gratuita, account di servizio Google aggiunto come utente con permessi limitati): clic, impressioni, CTR, posizione media nel tempo; query e pagine principali; pagine non indicizzate.
- **Opportunità**: query in posizione 8–20 → suggerimento di aggiornare la pagina corrispondente, con link diretto all'editor.
- **Salute del sito** dai controlli già presenti in CI (`check-seo`, link rotti, pagine orfane) e copertura traduzioni per lingua.
- **Pubblico**: iscritti alla newsletter; visite da Matomo senza cookie (PR #6) se approvata.
- **Bing** tramite IndexNow e Bing Webmaster API (gratuiti).

- **OpenSEO** tramite il suo endpoint MCP (token): parole chiave, concorrenti, visibilità nelle risposte delle AI. A consumo di crediti, con tetto mensile impostato nel pannello.
- **Autopilot con AI — pieno, senza approvazione del titolare** (decisione del 02/12/2026, 15:47). Agisce da solo su titoli, descrizioni, link interni, testi alternativi, aggiornamento di pagine esistenti e nuovi contenuti. Salvaguardie tecniche, che non richiedono approvazione ma limitano i danni:
  - ogni modifica passa dall'editor come revisione firmata "autopilot", annullabile con un clic;
  - limite di modifiche per giorno e per pagina; nessuna pagina cambiata di nuovo prima di 21 giorni (tempo per misurarne l'effetto);
  - ritorno automatico alla versione precedente se una pagina modificata perde clic o posizioni in modo netto rispetto alle 4 settimane prima;
  - niente produzione di pagine in serie: i contenuti nuovi seguono gli stessi criteri editoriali delle pubblicazioni programmate (ricetta con ingredienti a lunga conservazione, fonti verificate per tradizioni e luoghi);
  - rapporto settimanale al titolare su cosa è cambiato e con quale risultato.
  **Nessuna chiave API AI** (decisione del 02/12/2026, 15:51): l'intelligenza dell'autopilot è una sessione Claude programmata (attività pianificata, come le pubblicazioni editoriali), che usa l'abbonamento del titolare. La sessione legge i dati (OpenSEO e Search Console tramite connettore, rapporti esportati dal plugin), decide e applica le modifiche: oggi con commit nel repository, dopo il Content Editor tramite la sua API (token conservato come segreto GitHub, chiamata da un workflow). Il plugin SEO Manager resta il pannello di controllo e di misura, senza AI al suo interno.

## Autorizzazioni necessarie

| Cosa | Fase | Costo |
|---|---|---|
| Accesso Search Console / verifica DNS | 0 | zero |
| Database del portale su cPanel (produzione e staging) | 1 | zero |
| App Google (OAuth, permesso `drive.file`, pubblicata "In produzione") e collegamento dell'account Drive | 1 | zero |
| Accesso in lettura a `Trasys-it/fotovoltaico-pro` (Core e prototipo editor) | 1–2 | zero |
| Token GitHub con permesso Actions solo su `edomea/upakk`, conservato nella cartella privata del Core | 2 | zero |
| Account di servizio Google per l'API Search Console | 4 | zero |
| Token OpenSEO e tetto crediti | 4 | **a pagamento oltre i 325 crediti residui** |
| Installazioni in produzione e cambio sorgente dei contenuti | 1, 3 | zero; ciascuna con via esplicito |

Budget extra: zero. Tutto passa da PR e test automatici; per il portale niente staging (decisione del titolare), con backup verificato prima di ogni installazione.
