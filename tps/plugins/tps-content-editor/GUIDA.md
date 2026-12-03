# Guida d'uso — TPS Content Editor 1.0

Questa guida spiega come scrivere e pubblicare con il TPS Content Editor:
- articoli e pagine in più lingue;
- foto, gallerie e video;
- script aggiuntivi.

Vale per **tutti i provider TPS** (uPakk, Fotovoltaico Pro e i progetti futuri): il plugin è lo stesso, cambiano solo i tipi di contenuto e le lingue di ciascun sito.

Per sviluppatori: [README](README.md) (architettura, formato di scambio), [CHANGELOG](CHANGELOG.md), [TESTS](TESTS.md).

---

## 1. In breve

| Cosa | Dove nel pannello |
|---|---|
| Scrivere un articolo (racconto, articolo, ricetta…) | **Post** → scegli il tipo → **+ Nuovo** |
| Creare una pagina libera (chi siamo, servizi, eventi, landing) | **Pagine** → **+ Nuovo** |
| Tradurre | apri il contenuto → linguetta della lingua (EN, PL…) |
| Caricare foto e video | **Media** → **Carica foto o video** |
| Aggiungere foto, galleria, video, testo sotto l'articolo | nel contenuto → riquadro **Blocchi** |
| Aggiungere uno script (widget, mappa, modulo esterno) | nel contenuto → riquadro **Script aggiuntivi** (solo amministratori) |
| Pubblicare | **Stato: Pubblicato** → **Salva**. Il sito si aggiorna da solo entro circa 15 minuti |

Il pannello è all'indirizzo `https://<sito>/backend/`. Si entra con utente, password e codice Authenticator.

---

## 2. Chi può fare cosa

I ruoli sono quelli del Core TPS. Li assegna l'Amministratore operativo in **Utenti**.

| Ruolo | Scrivere e tradurre | Pubblicare articoli | Pagine | Caricare media | Eliminare media | Script |
|---|---|---|---|---|---|---|
| **Amministratore operativo** | ✅ tutto | ✅ | ✅ | ✅ | ✅ | ✅ |
| **Responsabile editoriale** | ✅ tutto | ✅ | — | ✅ | ✅ | — |
| **Editor** | ✅ solo bozze | — (la pubblica chi rivede) | — | ✅ | — | — |
| **Autore** | ✅ solo le **proprie** bozze | — | — | — | — | — |

Regole pratiche:
- Chi non può pubblicare salva sempre in **bozza**. Un contenuto già pubblicato gli appare **in sola lettura**, così non lo può ritirare per sbaglio.
- Per far scrivere un collaboratore esterno, crea un utente **Autore**: vedrà solo i propri testi.
- Ogni salvataggio porta il nome di chi l'ha fatto. Nelle **Versioni** si vede chi ha cambiato cosa e quando.

---

## 3. Scrivere un articolo

1. **Post** → scegli il tipo in alto (per uPakk: Racconti, Articoli Calabria, Ricette, Dispensa) → **+ Nuovo**.
2. Compila i campi. Il modulo cambia secondo il tipo e gli asterischi indicano i campi obbligatori.
   - **Title**: il titolo che compare su Google e nella scheda del browser. Il contatore indica il limite.
   - **Description**: il riassunto per Google e per la condivisione, 140–160 caratteri.
   - **Indirizzo (slug)**: si compila da solo dal titolo (es. `la-festa-del-paese`). Diventa l'indirizzo `/la-festa-del-paese/`. Usa solo minuscole, numeri e trattini.
   - **Published**: la data di pubblicazione mostrata nell'articolo.
   - Campi del tipo, per esempio sezione, zona o ingredienti. Gli elenchi si scrivono **uno per riga**.
3. **Testo (Markdown)**: il corpo dell'articolo. Si scrive così:

   ```
   ## Un sottotitolo
   Testo con **grassetto**, *corsivo* e un [collegamento](https://www.esempio.it).

   - primo punto
   - secondo punto
   ```

   L'HTML non è ammesso: foto, video e script si aggiungono con i blocchi (§5 e §7). Il sistema rifiuta il salvataggio se trova tag HTML.
4. **Stato**:
   - **Bozza**: non compare sul sito pubblico. Si vede nell'anteprima del sito di prova (staging) qualche minuto dopo il salvataggio.
   - **Pubblicato**: va online.
   - **Programmato il…**: va online da solo alla data e ora indicate. L'ora è UTC: in inverno l'ora italiana è UTC+1, in estate UTC+2.
5. **Salva**. In cima compare l'esito, per esempio «Salvato: il sito si aggiorna entro circa 15 minuti».

**Modificare**: dall'elenco → **Modifica** → cambia → **Salva**. Se nel frattempo qualcun altro ha salvato lo stesso contenuto, il pannello avvisa e chiede di ricaricare la pagina. Così nessuno sovrascrive il lavoro di un altro.

---

## 4. Pagine libere

Le pagine servono per contenuti che non sono articoli: chi siamo, servizi, contatti, eventi, landing di una campagna.

- **Pagine** → **+ Nuovo**. I campi sono titolo, descrizione, **H1** (il titolo in pagina, se diverso dal titolo per Google), data, foto di copertina, testo, blocchi e script.
- Indirizzo: `/<slug>/` nella lingua principale e `/<lingua>/<slug>/` nelle traduzioni (es. `/chi-siamo/`, `/en/chi-siamo/`).
- **Noindex**: spuntalo per pagine di servizio (ringraziamenti, prove). La pagina resta raggiungibile ma è esclusa da Google e dalla sitemap.
- Se lo slug coincide con una sezione del sito (per uPakk per esempio `ricette` o `calabria`), la pubblicazione si ferma e lo segnala: scegli un altro slug.
- Una pagina esiste **solo nelle lingue in cui è tradotta**. Senza traduzione inglese non c'è la versione `/en/…`.

---

## 5. Blocchi: foto, gallerie, video, testo

Il riquadro **Blocchi** aggiunge elementi **sotto il testo**, nell'ordine scelto. Funziona in pagine, racconti e articoli (per uPakk: Pagine, Racconti, Articoli Calabria).

Premi uno dei pulsanti **+ Testo**, **+ Foto**, **+ Galleria**, **+ YouTube**, **+ Vimeo**, **+ Video caricato**, poi compila i campi. Con ↑ ↓ si cambia l'ordine e con ✕ si elimina un blocco.

| Blocco | Campi | Note |
|---|---|---|
| **Testo** | testo Markdown | come il corpo; utile per un paragrafo dopo una foto o un video |
| **Foto** | id della foto, didascalia, «a tutta larghezza» | l'id si sceglie dall'elenco che compare scrivendo (foto caricate in Media) |
| **Galleria** | da 2 a 24 id di foto (uno per riga), didascalia | griglia che si adatta allo schermo |
| **YouTube** | indirizzo o codice del video, titolo, didascalia, secondo di partenza | incolla l'indirizzo completo (`https://www.youtube.com/watch?v=…` o `https://youtu.be/…`): il codice si ricava da solo |
| **Vimeo** | indirizzo o numero del video, titolo, didascalia | come YouTube |
| **Video caricato** | file (`/media/…` dall'elenco) o indirizzo `https://…mp4`, titolo, didascalia, foto di anteprima | per clip brevi caricate in Media |

**Privacy dei video YouTube e Vimeo**: finché il visitatore non preme **Guarda il video**, la pagina non contatta YouTube né Vimeo e non scarica i loro cookie. Dopo il clic si carica il lettore nella versione senza tracciamento (youtube-nocookie, Vimeo «do not track»). Il sito resta conforme alla sua informativa (nessun cookie di terze parti senza un gesto del visitatore).

Senza JavaScript, o per chi preferisce, il pulsante **Mostra il JSON** apre il formato tecnico dei blocchi, modificabile a mano:

```json
[
  { "type": "text", "md": "Un paragrafo **in più**." },
  { "type": "photo", "photo": "tramonto-punta-alice", "caption": "Punta Alice al tramonto", "wide": true },
  { "type": "gallery", "photos": ["foto-uno", "foto-due", "foto-tre"] },
  { "type": "youtube", "id": "dQw4w9WgXcQ", "title": "La festa del paese", "start": 30 },
  { "type": "vimeo", "id": "76979871", "title": "Il frantoio" },
  { "type": "video", "src": "/media/2026/12/clip-ab12cd.mp4", "title": "La raccolta", "poster": "uliveto" }
]
```

---

## 6. Foto e video (sezione Media)

**Caricare**: **Media** → **Carica foto o video**.

- **Foto**: JPG, PNG o WebP fino a 10 MB. Il sistema le riduce a 2400 pixel sul lato lungo e **toglie i dati nascosti**: posizione GPS, modello del telefono, data. Corregge anche l'orientamento delle foto scattate in verticale.
- **Video**: MP4 o WebM fino a 200 MB, se il server lo consente (il limite del server è indicato nell'errore). Per video lunghi o in alta qualità è meglio YouTube o Vimeo: non pesano sul sito e si vedono meglio su ogni dispositivo.
- **Id**: il codice della foto da usare nei blocchi (es. `tramonto-punta-alice`). Se lo lasci vuoto si ricava dal nome del file.
- **Testo alternativo** (obbligatorio per le foto): descrivi cosa si vede, per chi non vede l'immagine e per Google. Per esempio: «Tramonto sul mare a Punta Alice, con le barche dei pescatori».
- **Autore e licenza**: chi ha scattato la foto e con quale licenza (es. «Tutti i diritti riservati», «CC BY 4.0»).
- La casella **«Ho il diritto di pubblicare…»** è obbligatoria: carica solo foto tue o con permesso, e con il consenso delle persone riconoscibili.

**Eliminare** (solo Amministratore operativo e Responsabile editoriale): un file usato in un contenuto non si può eliminare. Il pannello dice dove è usato. Prima va tolto dal contenuto, poi si elimina.

I file stanno in `https://<sito>/media/anno/mese/`. Le pubblicazioni del sito non li toccano e il backup del Core li comprende.

Le foto del manifesto del progetto restano utilizzabili con il loro id, insieme a quelle caricate. Per uPakk sono le foto di Wikimedia Commons, con i crediti mostrati in automatico.

---

## 7. Script aggiuntivi (solo amministratori)

Servono per un widget di prenotazione, una mappa, un modulo esterno, il pixel di una campagna o un calcolatore.

Nel contenuto, riquadro **Script aggiuntivi**:
- **+ Script esterno**: indirizzo `https://…` dello script. Si può scegliere `async`, `defer`, *Modulo* e la posizione: *in fondo alla pagina* (consigliato) o *nel `<head>`*.
- **+ Codice**: codice JavaScript, senza i tag `<script>`, al massimo 20.000 caratteri.

Regole di sicurezza:
- Accettati solo indirizzi **https**. Il codice non può contenere `</script>`.
- Lo vedono e lo modificano **solo gli amministratori**. Per gli altri ruoli il riquadro mostra solo quanti script ci sono, e gli script restano invariati quando salvano.
- Uno script gira con i privilegi del sito. Usa solo fornitori fidati.
- Uno script che scrive cookie o traccia i visitatori (pixel pubblicitari, statistiche) richiede il **consenso** e l'aggiornamento dell'informativa privacy, prima di pubblicarlo.
- Gli script valgono in tutte le lingue della pagina.

---

## 8. Tradurre

1. Apri il contenuto. In alto ci sono le linguette **Originale (IT)**, **EN**, **PL**… con lo stato di ogni traduzione.
2. Scegli la lingua. Se la traduzione manca, i campi contengono il testo originale da tradurre.
3. Traduci i campi testuali: titolo, descrizione, testo e, dove ci sono, H1, blocchi (didascalie e testi), ingredienti o passi. Foto, date, numeri e script restano quelli dell'originale.
4. Indica come è stata fatta la traduzione:
   - **Traduzione automatica**, se l'hai fatta con uno strumento automatico;
   - **Rivista da una persona**, se è stata controllata. Senza questa spunta il sito mostra l'avviso «traduzione automatica».
5. **Salva traduzione**.

Nell'elenco dei contenuti gli stati sono colorati:
- 🟩 **aggiornata**;
- 🟨 **da aggiornare**: l'originale è cambiato dopo la traduzione;
- ⬜ **mancante**.

Quando modifichi un testo italiano già tradotto, ricordati di aggiornare le traduzioni.

---

## 9. Pubblicazione e anteprima

- Ogni salvataggio chiede in automatico di ripubblicare il sito, ogni 10 minuti al massimo. Non serve altro.
  - Bozza: si aggiorna solo l'**anteprima sullo staging** (per uPakk: `staging.upakk.com`).
  - Contenuti pubblicati: si aggiornano staging e sito pubblico, con **backup automatico** prima di ogni aggiornamento.
- In cima alle sezioni Post e Pagine un avviso indica quando una pubblicazione è in attesa.
- I contenuti **programmati** escono da soli all'ora indicata: il Core li controlla ogni ora e poi ripubblica il sito.
- **Protezione delle pagine indicizzate**: la pubblicazione si ferma se una pagina già presente su Google sparirebbe, per esempio un articolo originario rimesso in bozza. Per spostare una pagina usa **Cambia indirizzo** (§10). Per toglierne una davvero, chiedi all'amministratore tecnico.

---

## 10. Versioni, ripristino, cambio di indirizzo

- **Versioni**: sotto ogni contenuto, l'elenco di tutti i salvataggi (numero, data, autore, azione). L'archivio non cancella mai nulla.
- **Ripristina** (Amministratore operativo, Responsabile editoriale): riporta il contenuto a una versione precedente. Il ripristino stesso diventa una nuova versione, quindi si può tornare indietro anche da lì.
- **Cambia indirizzo** (stessi ruoli): cambia lo slug. Il vecchio indirizzo porta al nuovo con un **redirect 301**, così Google e chi aveva il collegamento non perdono la pagina.

---

## 11. Altri modi di inserire contenuti

- **Claude (redazione automatica)**: scrive richieste JSON nella cartella `content-requests/` del repository del progetto, con le stesse operazioni del pannello: salvataggio, traduzione, SEO, rinomina, ripristino. Formato nel [README della cartella](../../../content-requests/README.md). Le revisioni sono firmate `claude`.
- **SEO Autopilot**: modifica solo titoli e descrizioni SEO e registra i dati di visibilità (firma `autopilot`).
- **Import dai Markdown** (sviluppatori): i file in `src/content/<tipo>/` entrano nel database a ogni pubblicazione. Non sovrascrivono mai ciò che è stato modificato nell'editor.

---

## 12. Per un nuovo provider: attivare l'editor sul proprio sito

1. **Tema**: il sito usa il tema base TPS `@edomea/tps-theme` ≥ 0.5 (contratto dei contenuti 1.1). Il progetto di partenza `tps/themes/tps-starter` ha già racconti e pagine configurati: collezioni `blog`, `pages`, `translations` con `tpsSource()`, rotta `page: ':p'` in ogni lingua e vista `Page`.
2. **Tipi propri**: nel `content.config.ts` del progetto aggiungi `...extras` allo schema dei tipi che devono avere blocchi e script, e `...translatedExtras` alle traduzioni. Le viste mostrano blocchi e script con i componenti `Blocks` e `Scripts` del tema.
3. **Schemi per l'editor**: `npx astro sync`, poi la copia degli schemi in `backend/content-schemas/` (`types.json` con tipi, lingue ed etichette, più `<tipo>.schema.json`). In uPakk lo fa `node scripts/content-schemas.mjs`.
4. **Core**: TPS Core con Runtime 1.1, cioè sezioni operative e file statici dei plugin (da `edomea/upakk`, `backend/`).
5. **Plugin**: copia `tps/plugins/tps-content-editor/` in `backend/plugins/tps-content-editor/`, poi nel pannello tecnico **Plugin** → **Attiva** (approva le capacità, password e codice).
6. **Pubblicazione**:
   - escludi `/media/` dalla copia con cancellazione (`rsync --delete`) della pubblicazione;
   - leggi `publish-request.json` dalla cartella privata del plugin e avvia la pubblicazione. In uPakk lo fa il workflow «Contenuti - pubblicazione dal pannello»;
   - fai la build con `TPS_CONTENT_SOURCE=export` e l'export del plugin (`backend/tools/content-run.php export`).
7. **Utenti**: crea gli utenti con il ruolo giusto (§2).

**Rimozione d'emergenza**: se il plugin blocca il pannello, rinomina o cancella `backend/plugins/tps-content-editor/` via FTP o dal File Manager di cPanel. Il sito pubblico resta online: è statico. Gli altri plugin e il Core continuano a funzionare.

---

## 13. Problemi frequenti

| Messaggio | Cosa fare |
|---|---|
| «HTML non ammesso (solo Markdown)» | togli i tag `<…>` dal testo; per foto e video usa i blocchi |
| «il contenuto è stato modificato da un altro salvataggio» | qualcuno ha salvato nel frattempo: ricarica la pagina e rifai la modifica |
| «non hai il permesso…» | il ruolo non lo consente (§2): salva in bozza o chiedi a chi pubblica |
| «file troppo grande per il server» | riduci il file, oppure per i video usa YouTube o Vimeo |
| «file usato in: …» | togli il file dai contenuti indicati, poi eliminalo |
| «slug: già usato» / «indirizzo già usato» | scegli un altro indirizzo |
| La modifica non compare online | attendi 15 minuti; se è una bozza si vede solo sullo staging; controlla che lo stato sia «Pubblicato» |
| «Sezione non disponibile» | il plugin è spento o da aggiornare: pannello tecnico → Plugin |
