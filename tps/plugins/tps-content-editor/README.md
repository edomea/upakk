# TPS Content Editor

Plugin ufficiale TPS (`twc-plugin-api-1`) che contiene i contenuti pubblicati del sito nel database del Core.
Sorgente master: `edomea/upakk`, cartella `tps/plugins/tps-content-editor/`. Scritto da zero; Fotovoltaico Pro lo adotterà al posto del proprio prototipo.

**Principio:** il database contiene solo **dati** conformi al contratto dei contenuti del tema TPS e un corpo in **Markdown limitato** (niente HTML, niente stili). Astro resta l'unico renderer pubblico e legge l'export del plugin. L'editor non conosce l'aspetto delle pagine: conosce solo i tipi e i campi dichiarati con `tpsType()`. Per questo funziona con ogni tema Astro TPS.

## Stato — 0.1.0 (fase A, fondamenta)
| Parte | Stato |
|---|---|
| Archivio: contenuti, traduzioni, revisioni append-only, media, redirect 301, archivio SEO | ✅ |
| Validazione con gli schemi generati da Astro (stesso schema per Markdown, editor ed export) | ✅ |
| Import idempotente e export deterministico (`tps-content-export` v1, checksum identico a Node) | ✅ |
| Contenuti programmati: pubblicati dal cron orario del Core | ✅ |
| Firme delle revisioni: persona, `claude` (redazione), `autopilot` (SEO Autopilot, solo campi SEO), `import`; rollback | ✅ |
| Sezione di stato nel pannello tecnico | ✅ |
| Redazione nel pannello operativo, permessi `content.*`, endpoint di export con token, API per Claude/autopilot | fase B (richiede Runtime 1.1 nel Core) |
| Moduli generati dagli schemi, anteprima → Pubblica, pannello SEO per contenuto, media e foto proprie | fase B |
| Pubblicazione (workflow GitHub) e trasferimento dei contenuti di oggi | fasi C–D |

## Formato di scambio `tps-content-export` v1
```json
{ "format": "tps-content-export", "version": 1, "source": "markdown|tps-content-editor",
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
