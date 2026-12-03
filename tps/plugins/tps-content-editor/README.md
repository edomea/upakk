# TPS Content Editor

Plugin ufficiale TPS (`twc-plugin-api-1`) che contiene i contenuti pubblicati del sito nel database del Core.
Sorgente master: `edomea/upakk`, cartella `tps/plugins/tps-content-editor/`. Scritto da zero; Fotovoltaico Pro lo adotterà al posto del proprio prototipo.

**Principio:** il database contiene solo **dati** conformi al contratto dei contenuti del tema TPS e un corpo in **Markdown limitato** (niente HTML, niente stili). Astro resta l'unico renderer pubblico e legge l'export del plugin. L'editor non conosce l'aspetto delle pagine: conosce solo i tipi e i campi dichiarati con `tpsType()`. Per questo funziona con ogni tema Astro TPS.

## Multilingua
Lingua originale e lingue attive vengono da `backend/commerce/locales.json`; per uPakk: IT → EN, PL. Ogni contenuto ha le sue traduzioni (tabella `i18n`), validate dallo schema `translations` del tema. Per ogni lingua attiva una traduzione è:
- **aggiornata** se il suo `data.source_hash` è uguale all'impronta corrente dell'originale;
- **da aggiornare** se l'originale è cambiato dopo la traduzione;
- **mancante** se non esiste ancora.

Le traduzioni future si scrivono con `saveTranslation()` usando `sourceHash()` dell'originale. Le traduzioni in lingue non attive sono conservate.

## Pubblicazione dal database (0.3.0)
A ogni pubblicazione (staging automatica, vetrina con `PUBBLICA`) il job **contenuti** del workflow:
1. produce l'export dei Markdown del commit e lo carica nella cartella privata di produzione;
2. esegue sul server `backend/tools/content-run.php sync` (cPanel). Il ponte aggiunge i contenuti nuovi e aggiorna solo quelli mai modificati nell'editor; poi scrive l'export del database;
3. scarica l'export, ne controlla il checksum e lo passa alla build (`TPS_CONTENT_SOURCE=export`).

**Garanzia durante il passaggio:** finché i Markdown restano nel repository, la build dal database deve essere identica a quella dai Markdown, altrimenti la pubblicazione si ferma. Si toglie quando i Markdown vengono ritirati e l'editor diventa l'unica fonte.

**Se il plugin non è pronto** (spento o database da aggiornare) si pubblica dai Markdown e il riepilogo del workflow lo segnala. Lo staging legge lo stesso database di produzione: le bozze compaiono lì (anteprima), mai su www.

## Claude e SEO Autopilot (0.4.0)
Scrivono nell'editor tramite `content-requests/*.json` (formato nel [README della cartella](../../../content-requests/README.md)). Il workflow le applica sul server in un'unica transazione, firma le revisioni (`claude` / `autopilot`) e, se richiesto, pubblica il sito. SEO Autopilot può modificare solo i campi SEO e registrare i dati di visibilità nell'archivio per la dashboard SEO.

Dopo la prima modifica fatta nell'editor, la pubblicazione non chiede più pagine identiche ai Markdown. Controlla invece che **nessuna pagina indicizzata sparisca** ed elenca le pagine nuove e cambiate.

## Trasferimento dei contenuti del sito
Ogni pubblicazione aggiunge `backend/content-schemas/content-export.json` (contenuti Markdown e traduzioni). In **Contenuti** il pannello mostra quanti sono nuovi o modificati rispetto al database. **Importa i contenuti del sito** (password + codice) li porta nel database: prima controlla tutto, è ripetibile e registra la revisione "import". Le pagine non cambiano finché il sito non passa alla lettura dal database (fase D).

## Redazione nel pannello (1.0.0)
Guida per chi scrive: **[GUIDA.md](GUIDA.md)**. Sezioni del pannello operativo **Post**, **Pagine**, **Media** (Runtime 1.1 del Core: `opSection`, `opAction`, file statici `assets/`), codice in `src/Editor.php`, interfaccia dei blocchi in `assets/editor.js` (senza JavaScript resta il campo JSON). Ogni salvataggio scrive `<privato>/plugin-data/tps-content-editor/publish-request.json` (`{"at","by","live"}`): il workflow del progetto la legge, la cancella e pubblica.

## Stato — 1.0.0
| Parte | Stato |
|---|---|
| Archivio: contenuti, traduzioni, revisioni append-only, media, redirect 301, archivio SEO | ✅ |
| Validazione con gli schemi generati da Astro (stesso schema per Markdown, editor ed export) | ✅ |
| Import idempotente e export deterministico (`tps-content-export` v1, checksum identico a Node) | ✅ |
| Contenuti programmati: pubblicati dal cron orario del Core | ✅ |
| Firme delle revisioni: persona, `claude` (redazione), `autopilot` (SEO Autopilot, solo campi SEO), `import`; rollback | ✅ |
| Sezione Contenuti: copertura delle traduzioni per lingua, import dei contenuti del sito | ✅ |
| Richieste di Claude e SEO Autopilot (`content-requests/`) | ✅ 0.4.0 |
| Sito pubblicato dal database, ponte dai Markdown | ✅ 0.3.0 |
| Redazione nel pannello operativo con ruoli del Core, moduli dagli schemi, traduzioni, versioni, cambio indirizzo | ✅ 1.0.0 |
| Pagine libere multilingua, blocchi foto/galleria/YouTube/Vimeo/video, script aggiuntivi | ✅ 1.0.0 |
| Media caricati (foto ripulite e ridotte, video), pubblicazione automatica dopo ogni salvataggio | ✅ 1.0.0 |
| Pannello SEO per contenuto (anteprima Google), anteprima immediata senza staging | prossimi passi |

## Formato di scambio `tps-content-export` v1
```json
{ "format": "tps-content-export", "version": 1, "source": "markdown|tps-content-editor",
  "media": [{ "id", "kind": "image|video", "src": "/media/...", "alt", "width", "height", "author", "license" }],  // facoltativo, fuori dal checksum
  "collections": { "<tipo>": [{ "id": "<slug>", "data": { ... }, "body": "<markdown>" }],
                   "translations": [{ "id": "<tipo>/<lingua>/<slug>", "data": { "kind", "lang", "source", ... }, "body": "..." }] },
  "checksum": "<sha256 della forma canonica di collections>" }
```
- `data` = frontmatter del tipo, invariato. Le date di solo giorno sono scritte `AAAA-MM-GG`; Astro le converte con lo schema come per i Markdown.
- Forma canonica: chiavi degli oggetti ordinate (unità UTF-16, come JavaScript), liste nell'ordine dato, JSON senza spazi. Stessa implementazione in `scripts/content-export-md.mjs` e `TpsCeStore::canonical()`.
- Bozze (`draft: true`) incluse: Astro le mostra solo fuori produzione (anteprima sullo staging). Programmati esclusi finché non scadono.

## Configurazione del progetto (fuori dal plugin)
`backend/content-schemas/` (pubblicata con il Core, non raggiungibile dal web):
- `types.json`: tipi gestiti dall'editor (uPakk: `blog`, `calabria`, `dispensa`, `ricette`; le `campagne` restano Markdown nel progetto e-commerce);
- `<tipo>.schema.json` e `translations.schema.json`: copiati da `.astro/collections/` con `node scripts/content-schemas.mjs`. La CI (`--check`) blocca una PR che cambia il contratto senza aggiornarli.

## Lato Astro
`@edomea/tps-theme/lib/content-source` → `tpsSource('<tipo>')` nel `content.config.ts` del progetto.
- `TPS_CONTENT_SOURCE=markdown` (predefinito): loader `glob` come prima.
- `TPS_CONTENT_SOURCE=export` + `TPS_CONTENT_EXPORT=<file>`: legge l'export, valida con lo stesso schema e rende il corpo con la stessa funzione Markdown di Astro.

Il workflow **Prova HTML identico** confronta a ogni PR la build dai Markdown con quella dall'export (vetrina e staging). Nessuna etichetta sblocca una differenza.

## API PHP (servizio `content.store`)
`TpsCeStore`: `save()`, `saveTranslation()`, `saveSeo()` (solo `title`/`description`), `rename()` (redirect 301 con catene risolte), `rollback()`, `history()`, `publishDue()`, `import()`, `export()`, `redirects()`, `recordSeo()`/`seoReport()` (osservazioni di visibilità per pagina: ranking, traffic, audit, change).

## Tabelle
Prefisso del runtime `twc_p_tps_content_editor_`: `content`, `i18n`, `revisions`, `media`, `redirects`, `seo`. Sono incluse nei backup del Core perché iniziano con `twc_`.

## Rimozione d'emergenza
Come ogni plugin TPS: se blocca il pannello, cancella o rinomina `backend/plugins/tps-content-editor/` via FTP o dal File Manager di cPanel. Le pagine pubbliche sono statiche e non dipendono dal plugin.
