# Editor dei contenuti del TPS Core

Versione: fase 1, 4 dicembre 2026 (fase 2 in corso: [EDITOR-FASE2.md](EDITOR-FASE2.md)) (regole TPS v1.2 §9). Sostituisce il plugin TPS Content Editor 1.0 e la sua guida.

L'editor fa parte del Core: si apre dal pannello operativo con le voci **Post**, **Pagine** e **Media**. È costruito su **Decap CMS** (open source, licenza MIT), servito dal nostro dominio. Non serve un account GitHub: si entra con utente, password e codice Authenticator del pannello.

## Per chi scrive

### Aprire e scegliere un contenuto
- **Post** apre l'elenco delle raccolte: per uPakk *Racconti*, *Articoli Calabria*, *Dispensa*, *Ricette*. **Pagine** apre le pagine libere. **Media** apre la libreria di foto e video.
- Il pulsante **← Pannello**, in basso a sinistra, torna alla dashboard.
- **+ <Raccolta>** crea un contenuto nuovo. L'indirizzo della pagina si ricava dal titolo.

### Scrivere
- A sinistra c'è l'**italiano** (lingua originale), a destra un'altra lingua (EN, PL: si cambia dal menu *Scrivendo in …*). Il pulsante con l'occhio a destra mostra l'anteprima dei campi.
- I campi segnati *Obbligatorio in italiano* vanno compilati nella colonna italiana. Nelle traduzioni si compilano quando si traduce.
- **Testo**: Markdown con grassetto, corsivo, collegamenti, titoli, citazioni ed elenchi. Niente HTML: il Core lo rifiuta.
- **Blocchi della pagina** (Racconti, Articoli Calabria, Pagine): testo, foto, galleria, YouTube, Vimeo, video caricato. Si aggiungono con **+** e si spostano trascinandoli. Per YouTube e Vimeo basta incollare l'indirizzo del video.
- **Foto**: *Scegli una foto* o *Sostituisci* apre l'elenco con le anteprime e la ricerca. *Carica una foto tua* chiede una breve descrizione (testo alternativo, per chi non vede l'immagine e per Google) e la conferma dei diritti.

### Stato e pubblicazione
- Il campo **Stato** decide cosa va online: *Bozza* (visibile solo nell'anteprima dello staging), *Pubblicato*, *Programmato* con data e ora italiane in **Pubblica il**.
- **Salva → Salva ora** salva il contenuto. Il sito si aggiorna da solo entro pochi minuti (fase 1: build del sito; dalla fase 2 la pagina la scrive il Core in pochi secondi).
- Se due persone modificano lo stesso contenuto, il secondo salvataggio viene rifiutato: ricarica la pagina. Decap tiene una copia locale delle modifiche non salvate e la propone alla riapertura.
- Se un dato non va bene, in alto compare *Salvataggio della voce non riuscito* con il motivo (per esempio «title: al massimo 70 caratteri»). Non si salva nulla finché non lo correggi.

### Staging e Live: lavorare sullo staging, poi mettere in produzione
Lo staging ha un database suo. A ogni pubblicazione dello staging il Core vi copia i contenuti di www (`content-run.php seed --env=staging`), **tranne** quelli modificati sullo staging e non ancora messi in produzione, che restano come li hai lasciati.

Si può lavorare in due modi:
- **Live**: editor del pannello di www. Il contenuto va online al salvataggio (o con la pubblicazione, per i tipi non ancora gestiti dal Core).
- **Staging**: editor del pannello dello staging. Quando i contenuti sono pronti:
  1. pannello dello staging → **Metti in produzione** (Amministratore Operativo) o **Staging** (Amministratore Tecnico): l'elenco mostra solo ciò che è nuovo o modificato sullo staging e non ancora migrato, anche una sola traduzione. Scegli i contenuti, o "Prepara tutti". Il pacchetto porta con sé le foto e i video caricati sullo staging che quei contenuti usano;
  2. pannello di www → **Da staging** (o **Staging** per il tecnico): per ogni contenuto vedi se è nuovo, se aggiorna quello online, se è già identico, oppure se su www è stato modificato dopo l'ultima copia nello staging (escluso finché non lo scegli tu). Confermi con password e codice Authenticator;
  3. solo allora il database di www riceve le parti scelte, e nient'altro. Lo staging riceve la ricevuta e non le ripropone; quelle non scelte restano da migrare.

Lo staging non si collega mai al database di produzione: il pacchetto passa da una cartella privata comune ai due ambienti (`<cartella privata>/transfer/`, fuori dal sito). Il selettore **Staging | Live** in testata (solo pannello tecnico) apre il pannello dell'altro ambiente, dove si entra con le sue credenziali.
Limite attuale: sul sito dello staging le foto caricate sullo staging non si vedono finché non sono messe in produzione, perché lo staging mostra le foto prese da www.

### Indirizzo e eliminazione
- **Indirizzo della pagina**: per un contenuto nuovo si ricava dal titolo. Il cambio di indirizzo di un contenuto esistente è possibile solo per i tipi le cui pagine le scrive il Core (fase 2): il vecchio indirizzo diventa un redirect 301. Per gli altri tipi è sospeso.
- **Pagine scritte dal Core** (tipi accesi in `core_pages`): al salvataggio la pagina è già aggiornata sul sito dell'ambiente in cui stai lavorando, senza attendere la pubblicazione. Dettagli in [EDITOR-FASE2.md](EDITOR-FASE2.md).
- I contenuti **non si eliminano** dall'editor: nessuna pagina indicizzata deve sparire. Per toglierla dal sito, mettila in *Bozza*.

### Traduzioni
- Una traduzione salvata da una persona diventa *rivista* e *non automatica*: sul sito sparisce l'avviso di traduzione automatica.
- Una lingua lasciata vuota resta *mancante*. Se cambi l'italiano e non la traduzione, la traduzione resta com'era e risulta *da aggiornare*.
- Nelle ricette tradotte si traducono nome e quantità degli ingredienti; il collegamento alla dispensa resta quello italiano.

### Media
- Foto JPG, PNG o WebP fino a 10 MB: il Core le riduce a 2400 pixel e toglie i dati nascosti (posizione GPS, modello del telefono). Video MP4 o WebM fino a 200 MB, se il server lo consente; per i video lunghi meglio YouTube o Vimeo.
- Un file usato in un contenuto non si può eliminare. Solo chi gestisce i media elimina i file.
- I file stanno in `https://<sito>/media/anno/mese/` e sono compresi nel backup.

### Ruoli (catalogo del Core)
| Ruolo | Può |
|---|---|
| Amministratore operativo | tutto, comprese le pagine e gli script aggiuntivi |
| Responsabile editoriale | scrive, traduce, pubblica gli articoli; gestisce i media |
| Editor | scrive e traduce bozze, carica foto e video |
| Autore | scrive e traduce solo le proprie bozze |

### Script aggiuntivi (solo amministratori)
Per widget, mappe, moduli esterni o pixel di campagna. Solo indirizzi **https**; il codice non può contenere `</script>`; uno script che scrive cookie o traccia i visitatori richiede consenso e aggiornamento dell'informativa privacy prima della pubblicazione. Gli altri ruoli non li vedono e salvando non li cambiano.

## Per chi sviluppa

### Dove sta
| Parte | Percorso |
|---|---|
| Archivio, schemi, comandi | `backend/content/content-store.php`, `content-schema.php`, `content-cli.php`, `content-core.php` |
| File caricati | `backend/content/content-media.php` |
| API dell'editor e configurazione di Decap | `backend/content/content-editor.php` (classe `TpsContentEditor`) |
| Pagina e API HTTP | `backend/content/editor-http.php`; agganci in `backend/operational-auth.php` (sezioni `posts`, `pages`, `media`, `?editor_api=1`) |
| Interfaccia | `backend/editor/tps-editor.js` (backend `tps`, widget `tps-photo`, etichette), `tps-editor.css`, `tps-editor-boot.js` |
| Decap CMS | `backend/editor/vendor/`, copiato in build da `scripts/build-editor.sh` (versione fissata, non nel repository) |
| Foto del sito per il selettore | `backend/content-schemas/photos.json`, scritto in build da `scripts/editor-photos.mjs` |
| Test | `tests/content-store.php`, `content-cli.php`, `content-editor.php`, `content-mysql.php`, `tests/e2e/editor.mjs` (browser, CSP vera) |

### Come funziona
- Decap parla con il Core tramite `POST ./?editor_api=1` (JSON, token CSRF nell'header `X-TPS-CSRF`, sessione del pannello operativo). Operazioni: `me`, `config`, `entries`, `entry`, `save`, `media`, `photos`, `upload`, `media_delete`, `history`.
- Ogni contenuto è un file virtuale `<tipo>/<slug>.json` con tutte le lingue (i18n `single_file`): `{"it": {campi, body, _stato, _pubblica_il, _slug, _rev}, "en": {...}, "pl": {...}}`. Una lingua mancante è un oggetto vuoto.
- La configurazione di Decap (raccolte, campi, widget, lingue) si genera dagli schemi del progetto (`backend/content-schemas/`) e dai permessi dell'utente: aggiungere un campo allo schema del tema lo porta nell'editor senza toccare il Core.
- Il Core valida tutto con lo schema (stesso contratto della build Astro) prima di salvare; ogni salvataggio è una revisione firmata e annullabile.
- CSP della pagina dell'editor: `script-src 'self'` (niente `unsafe-eval`; Decap salta la sola validazione della configurazione, fatta in CI), `style-src 'self' 'unsafe-inline'` per gli stili di Decap.
- Tabelle: prefisso storico `twc_p_tps_content_editor_` (era quello del plugin), ora del Core. Nessun dato spostato.
- Richiesta di pubblicazione: `<privato>/content/publish-request.json`, letta da `.github/workflows/contenuti-pubblica.yml` (fase 1).
- Cron orario del Core (`backend/tools/cron.php`): pubblica i contenuti programmati.

### Adottarlo in un altro Template (Fotovoltaico Pro)
1. Copiare `backend/content/`, `backend/editor/` (senza `vendor/`), gli agganci di `operational-auth.php` e `plugin-runtime.php`, `backend/tools/content-run.php` e `cron.php`.
2. Generare gli schemi del proprio tema in `backend/content-schemas/` (`node scripts/content-schemas.mjs`) e scrivere `types.json` (tipi, lingue, etichette).
3. In pubblicazione: `sh scripts/build-editor.sh <release>/backend/editor/vendor` e `node scripts/editor-photos.mjs --out <release>/backend/content-schemas/photos.json`.
4. Eseguire `tests/content-*.php` e `tests/e2e/editor.mjs`.
