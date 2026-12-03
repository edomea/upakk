# Handover — TPS Content Editor → chat dedicata "TPS Content Editor"

Data: 03/12/2026. Da: chat UPAKK (Developer Master: portale, Core, runtime, tema). A: nuova chat **TPS Content Editor**, che da ora sviluppa il plugin.
Repository: `edomea/upakk` (pubblico), base `main` @ `933f7cc` o successivo. Leggere prima: [AGENTS.md](../AGENTS.md), [regole TPS](tps/TPS-CORE-SHARED-DEVELOPMENT-RULES.md) (§9 TPS Editor Plugin, §15), [PLUGIN-RUNTIME](tps/PLUGIN-RUNTIME.md), [piano](tps/PIANO-CONTENT-EDITOR-E-SEO.md), [README del tema](../tps/themes/tps-base/README.md).

## 0. Avanzamento (chat "TPS Content Editor")
| Data | Fatto | Prossimo |
|---|---|---|
| 03/12 | **Fase A (senza Runtime 1.1)**: plugin `tps/plugins/tps-content-editor` 0.1.0 (archivio, validazione con gli schemi, revisioni firmate, SEO Autopilot limitato ai campi SEO, archivio SEO per la dashboard, programmazione con cron, redirect 301, import/export); formato `tps-content-export` v1; `scripts/content-export-md.mjs`; `scripts/content-schemas.mjs` → `backend/content-schemas/`; tema 0.3.0 con `tpsSource()`; CI: prova Markdown = export (vetrina 170, staging 215 file identici), test MySQL. Dettagli nel README e in TESTS.md del plugin. | **Runtime 1.1** nel Core (§4 punto 1) + endpoint export con token + API per Claude/autopilot; poi fase B |

Tabelle reali: prefisso imposto dal runtime `twc_p_tps_content_editor_` (non `tps_ce_`), così sono incluse nei backup del Core.

## 1. Stato iniziale (03/12, prima della fase A)
**Non iniziato: nessun codice dell'editor esiste.** Sono pronti tutti i prerequisiti: Core online su www.upakk.com, backup automatico, runtime plugin v1 con interruttore, TPS Security, tema base TPS 0.2.1 con contratto dei contenuti e prova "HTML identico" in CI.

## 2. Decisioni del titolare (vincolanti)
| Data | Decisione |
|---|---|
| 02/12 | Il plugin contiene nel suo database i post pubblicati; ricette, dispensa e articoli Calabria vanno **trasferiti** nel database. |
| 02/12 | Portale senza staging: si installa direttamente su www.upakk.com (backup verificato prima di ogni installazione/aggiornamento). |
| 02/12 | Il tema resta **indipendente, in Astro**. Il database contiene solo dati strutturati: niente HTML libero, niente stili. Astro resta il renderer pubblico (niente frontend PHP). |
| 02/12 | **Scritto da zero** (non partire dal prototipo FVP, PR #56 di `Trasys-it/fotovoltaico-pro`): Fotovoltaico Pro sostituirà il suo con questo. Il prototipo si può solo consultare come riferimento di requisiti. |
| 02/12 | Tutti i plugin stanno in `backend/plugins/<id>/`; se un plugin blocca il pannello si rimuove via FTP/cPanel senza rompere il Core. Interruttore Acceso/Spento per debug (già nel runtime). |
| 02/12 | L'editor produce le pagine **esattamente come oggi** e deve essere compatibile con **tutti i temi Astro futuri** (per questo esiste il tema base TPS). |
| 02/12 | L'editor pubblica autonomamente i propri contenuti (regole §9), senza approvazione preventiva; non estendere a codice o social. |
| 02/12 | Autopilot SEO pieno senza approvazione; nessuna API AI: una sessione Claude programmata userà l'API dell'editor (revisioni firmate "autopilot", annullabili). |
| 03/12 | Il trasferimento nel database avviene **senza variare l'indicizzazione** (stessi indirizzi, stesso HTML: prova identica obbligatoria). |
| 03/12 | Redazione: il titolare, Claude e gli **editor che verranno censiti in futuro** (ruoli editoriali del catalogo RBAC). |
| 03/12 | Flusso: dalla bozza un tasto **Anteprima** mostra la pagina; se va bene si clicca **Pubblica**. |
| 03/12 | Foto: anche **foto proprie** caricate dalla redazione (licenza e autore obbligatori), oltre a Wikimedia Commons. |
| 03/12 | **Claude** inserisce e modifica articoli tramite l'API dell'editor, applica le foto fornite dal titolare e **pubblica in autonomia**; anche creazioni e modifiche programmate passano dall'editor e poi vengono pubblicate. |
| 03/12 | Ogni contenuto ha una **sezione SEO** modificabile in autonomia da SEO Autopilot (scopo: verificare il posizionamento e migliorare il ranking). Tutti i risultati di visibilità raccolti dall'autopilot vanno in una sezione dell'editor (tabella `seo`) che li passerà alla **dashboard SEO** quando sarà realizzata. |
| sempre | Budget extra zero. Nessun segreto nel repository. Test non eseguito = non verificato. |

## 3. Cosa c'è già e va usato
**Core e runtime** (`backend/`, PHP 8.4, MySQL, cPanel)
- `backend/plugin-runtime.php` (`TwcRuntime`, `TwcPluginApi` v1): `section`, `action` (con `reauth`), `cron`, `service`, `migrate`, `hook` (solo registrazione), `table`, `db`, `dataDir`. Capacità: `panel.section`, `panel.action`, `cron`, `db.own-tables`, `http.outbound`, `mail`, `service`, `export.public`, `security.antispam`.
- RBAC del Core (`backendActionPermission`, `roleAllows`, `roleCatalog`), password + TOTP per azioni sensibili, CSRF, audit `twc_security_audit`.
- Plugin di esempio: `tests/fixtures/plugins/tps-hello`; plugin reale: `tps/plugins/tps-security` (con README, CHANGELOG, TESTS.md: usare la stessa struttura).
- Deploy: `tps/plugins/<id>/` → `backend/plugins/<id>/` con `.twc-files.json` (impronte); i workflow aggiungono una riga di copia per plugin.

**Tema e contenuti** (`tps/themes/tps-base`, pacchetto `@edomea/tps-theme`)
- `contract/index.ts`: `CONTRACT_VERSION 1.0.0`, mattoni `seo`, `publication`, `photo`, `related`, `blogSchema`, `translationSchema()`, `tpsType(nome, schema, {label, translatable, titleField})` con registro `tpsTypes`. Astro scrive gli schemi JSON in `.astro/collections/*.schema.json`: **sono la fonte per generare i moduli dell'editor e validare lato PHP**.
- Tipi uPakk in `src/content.config.ts`: `ricette` (13), `dispensa` (14), `calabria` (7, sezioni tradizioni/luoghi/storia/nel-mondo/vivere), `blog` (1), `campagne` (1, resta nel progetto e-commerce), `translations` (`<tipo>/<lingua>/<id>.md`, con `source_hash`, `machine`, `reviewed`; oggi EN/PL di ricette e dispensa, blog e campagne in en/es/fr/pl).
- Foto: manifesto `src/data/foto.json` + crediti generati in build (`scripts/fetch-photos.mjs`), letto da `@edomea/tps-theme/lib/photos`.
- Lingue: `src/i18n/config.ts` (`createI18n`), attive it/en/pl (es/fr disattivate in `backend/commerce/locales.json`).

**Prova "HTML identico"**: `scripts/html-identity.mjs` + workflow `html-identity.yml` (vetrina e staging, base vs PR). Etichetta `cambia-html` solo per cambi voluti. È il criterio di accettazione del cambio sorgente.

## 4. Piano proposto (da confermare con il titolare all'avvio)
**Fase A — fondamenta**
1. Runtime 1.1 (nel Core, modifica condivisa: §15): sezioni dei plugin nel **pannello operativo** (redazione, non solo tecnico), permessi di contenuto nel catalogo RBAC (`content.write`, `content.review`, `content.publish`, `content.admin`), `settings()` cifrate nella cartella privata, `audit()`.
2. Plugin `tps/plugins/tps-content-editor/` (manifest, migrazioni, test). Tabelle con prefisso `tps_ce_`: `content` (tipo, slug, stato bozza/programmato/pubblicato, date, campi JSON validati dallo schema, foto), `content_i18n` (lingua, hash della sorgente, macchina/revisionata), `revisions` (append-only, autore anche "autopilot"), `media` (licenza, autore, fonte), `redirects` (301 quando cambia uno slug).
3. Export di sola lettura `GET /backend/api/content/export` (token dedicato, capacità `export.public`): JSON con contenuti pubblicati, traduzioni, media, checksum.
4. Import idempotente da Markdown (`scripts/content-export-md.mjs` → stesso formato dell'export).
5. **Interruttore di sorgente** in Astro: loader che legge l'export al posto di `glob`, con la sorgente scelta da variabile di build. Le viste non cambiano.

**Fase B — editor**: moduli generati dagli schemi per ogni tipo, Markdown limitato per il corpo (nessun HTML), anteprima, pannello SEO per contenuto (anteprima Google, lunghezze, alt, link interni, copertura lingue, traduzioni scadute), gestione media, programmazione.

**Fase C — pubblicazione**: "Pubblica" avvia il workflow GitHub (`repository_dispatch`, token con il solo permesso Actions su `edomea/upakk`, conservato nella cartella privata) oppure controllo programmato del checksum; ogni pubblicazione salva anche `content-snapshot/` nel repository (copia, non sorgente).

**Fase D — trasferimento**: import in produzione → build A (Markdown) vs build B (export) **identiche** con `html-identity.mjs` → cambio sorgente → le attività programmate ([contenuti-programmati.md](contenuti-programmati.md): mercoledì tradizioni, venerdì ricetta, domenica luoghi) scrivono tramite API dell'editor → dopo una settimana verificata, PR che rimuove i Markdown di `ricette`, `dispensa`, `calabria`, `blog`.

## 5. Rischi e attenzioni
- **Indicizzazione**: stessi indirizzi, stesso HTML; nessun cambio sorgente senza prova identica su entrambe le build.
- **Determinismo**: ordine dei contenuti, date (formati ISO, fuso), id stabili; il tema già rende deterministico l'id del modulo newsletter.
- **Schema unico**: lo stesso schema Zod valida Markdown, editor ed export; un campo nuovo è una modifica al contratto (versione del contratto + CHANGELOG del tema).
- **Compatibilità temi**: l'editor non conosce l'aspetto delle pagine; conosce solo tipi e campi dichiarati con `tpsType()`.
- **Sicurezza**: input del corpo solo Markdown limitato e sanificato; export con token, nessun dato personale; upload media con controllo tipo/peso, file fuori dalla cartella eseguibile.
- **Backup**: migrazioni solo dopo backup riuscito (già automatico in attivazione e deploy).
- **Altre chat**: newsletter → chat "Newsletter e social" ([HANDOVER-NEWSLETTER](HANDOVER-NEWSLETTER.md)); il tema e il Core restano del Developer Master (chat UPAKK): modifiche lì passano da PR con prova identica.

## 6. Aperto, da chiedere al titolare
1. ~~Ordine delle fasi~~: confermato "realizziamo il plugin, al termine spostiamo i contenuti senza variare l'indicizzazione" (03/12).
2. ~~Ruoli~~: titolare, Claude, editor futuri (03/12).
3. Meccanismo dietro "Pubblica" (token GitHub con il solo permesso Actions oppure controllo programmato): **non ancora scelto**. Ipotesi di lavoro: token GitHub, che pubblica in pochi minuti. Da confermare prima della fase C.
4. ~~Foto proprie~~: sì (03/12).
5. Anteprima: per mostrare la pagina come sarà davvero serve una build Astro. Proposta per la fase B: anteprima sullo staging, dove le bozze sono già visibili; nessun frontend PHP.

## 7. Regole di lavoro
- Prima di cambiare codice: repository, branch, SHA, piano, impatti (§15); dopo: `DEVELOPMENT-LOG.md`, `HANDOVER.md`, `ROADMAP.md` (riga 5b).
- Autorizzazione permanente su GitHub per le chat UPAKK; restano obbligatori test verdi prima del merge e backup prima delle pubblicazioni del portale; pubblicazione del portale con "Pubblica sito vetrina" (`PUBBLICA`, backup obbligatorio).
- Repository pubblico: nessun segreto, nessun dato reale; il controllo CI blocca anche nomi di domini di altri Template.
