# Pubblicazioni via GitHub — linea guida tassativa (TPS, contratto prodotti v1)

**Versione:** 1.0 · **Data:** 7 dicembre 2026 · **Decisione del titolare:** 7 dicembre 2026
**Vale per:** tutte le chat Claude e tutti i provider AI che pubblicano articoli, pagine o prodotti su un sito TPS (oggi uPakk), e per chi li revisiona.
**Non si deroga.** Un file che non rispetta queste regole viene rifiutato dai controlli automatici (CI) e non arriva sul sito. Se una regola non si può rispettare, ci si ferma e si chiede al titolare.

Questo documento contiene le regole. Le altre guide ne spiegano il funzionamento: [richieste all'editor](../../content-requests/README.md), [contenuti programmati](../contenuti-programmati.md), [correlazioni sito ↔ shop](../shop-correlazioni.md), [immagini](IMMAGINI.md), [roadmap e-commerce](ECOMMERCE-ROADMAP.md).

---

## 1. Le due modalità

| Modalità | Chi | Quando | Come |
|---|---|---|---|
| **1. Manuale** | il titolare, lo staff | **solo in emergenza** (errore da correggere subito, prodotto da ritirare, prezzo sbagliato) | editor del Core (contenuti) e anagrafica prodotti nella dashboard |
| **2. Via GitHub** | chat Claude, altri provider | sempre, per tutto il resto | file nel repository → PR → CI verde → merge → il sito si aggiorna da solo |

Nella modalità 2 le fonti ufficiali sono i file del repository. Una modifica d'emergenza fatta a mano **va riportata nel repository entro lo stesso giorno** da chi l'ha fatta o dalla chat che la trova (§4.6). Finché non la si riporta, il sito tiene la versione manuale e il deploy la segnala come **conflitto**.

## 2. Regole comuni (articoli e prodotti)

1. **Sempre una PR** su `edomea/upakk`, dal branch `contenuti/<data>-<argomento>` (articoli) o `catalogo/<data>-<argomento>` (prodotti). Mai push diretto su `main`. Il merge si fa solo con **tutti i controlli verdi**.
2. **Una PR, un argomento**: un articolo con le sue traduzioni, oppure un gruppo coerente di prodotti (per esempio i prodotti di una ricetta e il suo box). Niente PR che mescolano codice e contenuti.
3. **Repository pubblico.** Non vi entrano mai:
   - segreti;
   - dati personali di clienti o di persone private;
   - prezzi d'acquisto, costi, margini, nomi e codici dei fornitori, condizioni commerciali, note interne.
   Questi dati si inseriscono **solo** dall'editor della dashboard.
4. **Niente inventato spacciato per vero.** Nutrizione, allergeni, ingredienti, produttore, origine, codice a barre, scadenze e certificazioni si copiano dall'**etichetta reale** o dalla scheda del produttore. Se il dato manca, il campo si lascia vuoto e il prodotto resta `draft`. I dati di fantasia sono ammessi **solo** come dati di prova (§4.5).
5. **Diritti sulle foto**: solo foto del titolare, foto fornite dal produttore con permesso scritto, oppure foto con licenza libera e attribuzione ([IMMAGINI.md](IMMAGINI.md)). Mai foto prese da altri shop, da Google o da social. Mai foto di persone riconoscibili senza consenso.
6. **Lingue**: l'italiano è la lingua sorgente ed è obbligatorio. Inglese e polacco sono richiesti per la pubblicazione. Spagnolo e francese sono facoltativi: dove mancano, il sito mostra l'italiano. Le traduzioni automatiche restano marcate come tali finché un madrelingua non le rilegge.
7. **Nessun dato strutturato senza dati reali**: niente `aggregateRating`, recensioni, voti, video o valori nutrizionali inventati nelle pagine.
8. **Rendicontazione** (regole §15): ogni PR aggiunge una voce in `docs/DEVELOPMENT-LOG.md` (in coda) con cosa è stato pubblicato, la fonte dei dati e gli esiti dei controlli.

## 3. Articoli, ricette e pagine

- **Nuovo contenuto**: Markdown in `src/content/<tipo>/` con le voci foto, secondo [contenuti-programmati.md](../contenuti-programmati.md). Oppure una richiesta all'editor in `content-requests/` ([README](../../content-requests/README.md)): `save`, `translation`, `seo`, `redirect`.
- Corpo **solo Markdown**, niente HTML. I campi seguono lo schema del tipo (`backend/content-schemas/<tipo>.schema.json`): la CI prova ogni richiesta su una copia del database.
- Gli **slug non si rinominano**. Per spostare un indirizzo si usa `redirect`.
- **Prodotti nei testi**: non si inseriscono link manuali allo shop. Basta nominare il prodotto o l'ingrediente (o linkare la sua scheda della dispensa): il collegamento allo shop nasce da solo ([shop-correlazioni.md](../shop-correlazioni.md)). Un blocco che non deve avere link allo shop si marca con `data-shop-nolink`.
- **Ricette in vendita**: una ricetta che diventa box ha un file in `catalog/boxes/` con `page` uguale allo slug della ricetta (§4.3). La pagina della ricetta mostra da sola «Compra il box».

## 4. Anagrafica prodotti (contratto prodotti TPS v1)

### 4.1 Dove

```
catalog/
  products/<id>.json   un file per prodotto (una variante = un prodotto)
  boxes/<id>.json      un file per box (bundle Int' u Pakk)
  images/<id>-<n>.jpg  foto del prodotto (n = 1…4), almeno 600 × 600 px, al massimo 4 MB
backend/catalog/site.json   configurazione del sito: famiglia, box, categorie e campi aggiuntivi (§4.4)
```

- Il nome del file **è** l'id: `nduja-200.json` contiene `"id": "nduja-200"`.
- **Id**: 3–60 caratteri, minuscole, numeri e trattini. Il formato fa parte dell'id (`nduja-200`, `olio-evo-bio-500`). **Un id non cambia mai**: per sostituire un prodotto si crea il nuovo e si toglie il vecchio file (il server lo archivia, ordini e lotti restano).
- Controllo locale prima della PR: `php backend/tools/catalog-run.php check catalog`. La CI esegue lo stesso controllo.

### 4.2 Prodotto: campi standard (uguali per tutti i siti TPS)

| Campo | Obbligatorio | Regola |
|---|---|---|
| `contract` | sì | `1` |
| `id` | sì | uguale al nome del file |
| `status` | sì | `draft` (non in vendita), `active`, `archived` |
| `demo` | se di prova | `true` solo per i dati di fantasia (§4.5) |
| `kind` | sì | `food` o `nonfood` |
| `category` | sì | una categoria esistente: predefinite (`pasta`, `conserve`, `condimenti`, `spezie`, `forno`, `salumi`, `dolci`, `casa`, `tessili`, `cosmetica`) o del sito (`site.json`) |
| `ean` | se c'è | EAN/GTIN reale con cifra di controllo, copiato dalla confezione; `null` se manca |
| `brand` | consigliato | marchio sulla confezione |
| `producer` | per `active` | `{ "name", "address" }`: chi immette in commercio, come in etichetta |
| `origin` | consigliato | origine dichiarata |
| `pack` | sì | `busta`, `sottovuoto`, `lattina`, `latta`, `brick`, `scatola`, `carta`, `piegata`, `altro` |
| `net` | per `active` | `{ "amount": 500, "unit": "g" }` (`g`, `ml`, `pz`) |
| `size_mm` | per `active` | `[lunghezza, larghezza, altezza]` della confezione **misurata**, in mm. Serve al configuratore del pacco |
| `gross_g` | per `active` | peso lordo **pesato**, in grammi |
| `fragile`, `heat_sensitive` | sì | `true` se vetro o ceramica; `true` se teme il caldo (spedizioni estive) |
| `stock_mode` | sì | `lots` (alimentari con lotto e scadenza) o `free` |
| `date_type` | food | `tmc` (da consumarsi preferibilmente) o `scadenza`; `none` per i non alimentari |
| `shelf_life_days`, `min_residual_days` | food | durata dalla produzione e vita residua minima all'arrivo |
| `price` | per `active` | `{ "cents": 690, "confirmed": false, "vat": 10 }`. **`confirmed: true` lo mette solo il titolare**: in produzione si vendono solo prodotti con prezzo confermato |
| `sold_single` | sì | `true` se si vende anche fuori dai box |
| `allergens` / `allergens_none` | food, per `active` | codici dei 14 allergeni UE (`glutine`, `crostacei`, `uova`, `pesce`, `arachidi`, `soia`, `latte`, `frutta_guscio`, `sedano`, `senape`, `sesamo`, `solfiti`, `lupini`, `molluschi`) oppure `allergens_none: true`. Mai entrambi |
| `traces` | se in etichetta | «può contenere», stessi codici |
| `nutrition` | food, per `active` | per 100 g/ml: `energy_kj`, `energy_kcal`, `fat`, `saturates`, `carbs`, `sugars`, `protein`, `salt`; `fibre` facoltativo. Saturi ≤ grassi, zuccheri ≤ carboidrati |
| `compliance` | nonfood | `gpsr`, `moca`, `cpnp`, `tessile`, solo con documentazione del produttore |
| `family` | se c'è | pagina del sito della famiglia (su uPakk lo slug della scheda della dispensa, es. `nduja`). Deve esistere |
| `alias` | per le varianti | `{ "it": ["'nduja affumicata"], "en": […] }`: come la variante compare nei testi. Al massimo 8 per lingua, 3–60 caratteri |
| `extra` | se il sito li prevede | campi aggiuntivi del sito (§4.4) |
| `texts` | sì | per lingua (`it`, `en`, `pl`, `es`, `fr`): `name` (obbligatorio in `it`), `variant`, `desc` (max 400), `format` («busta da 500 g»), `ingredients` (food: copia esatta dell'etichetta, allergeni tra `*asterischi*` per il grassetto), `storage`, `usage`, `warnings`, `materials` (nonfood) |
| `images` | consigliato | `["<id>-1.jpg", …]` in `catalog/images/`, al massimo 4 |

**Vietati** nel file (CI rifiuta): `supplier`, `supplier_code`, `cost`, `cost_cents`, `units_per_case`, `min_order`, `notes`, `lots`, `stock`. Lotti, scadenze dei lotti e giacenze si registrano **solo** in dashboard, al ricevimento della merce. Qualunque altro campo non in tabella è rifiutato (le chiavi che iniziano con `_` sono commenti e vengono ignorate).

Un prodotto `active` deve essere **completo**: misure, peso, prezzo, quantità netta, produttore e, per gli alimentari, ingredienti, allergeni, nutrizione, tipo di data e indirizzo del produttore. Altrimenti resta `draft`.

### 4.3 Box (bundle)

| Campo | Regola |
|---|---|
| `contract`, `id`, `status`, `demo` | come i prodotti. Su uPakk l'id del box è lo slug della ricetta |
| `page` | pagina del sito da cui nasce il box (su uPakk la ricetta). Il nome mostrato diventa «Int' u Pakk – <ricetta>» |
| `serves`, `minutes` | persone (1–20) e tempo totale della ricetta in minuti |
| `price` | `{ "cents", "confirmed" }`, come i prodotti |
| `bom` | `[{ "sku": "<id prodotto>", "qty": 1 }]`: solo prodotti esistenti e `active`, al massimo 20 righe |
| `texts` | `name` (in `it`, di riserva), `desc`, `procure` (elenco di ciò che il cliente compra da sé: freschi, vino…) |

Nel box vanno solo prodotti che viaggiano bene: niente freschi, surgelati o vetro non protetto. Il resto va in `procure`.

### 4.4 Campi aggiuntivi del sito (`backend/catalog/site.json`)

- Ogni sito può aggiungere campi propri (oggi uPakk: `provincia`, `piccante`, `presidio`, `nota_redazione`), categorie proprie (`legumi`) e il significato di `family` e `page`.
- Tipi: `text` (max 300 caratteri, niente `< >`), `int` (con `min`/`max`), `select` (`options`), `bool`. `"public": false` = il valore **non esce mai** sul sito.
- Solo la chat di sviluppo del sito modifica `site.json`, con una PR di codice: i campi standard **non si ridefiniscono** e non si duplicano.

### 4.5 Dati di prova

- Servono solo a provare lo shop sullo staging. Vanno marcati `"demo": true`.
- `price.confirmed` deve restare `false`.
- `ean` è `null` oppure un codice interno di 13 cifre che inizia con `2`: mai un codice reale.
- Il produttore è dichiaratamente di fantasia («Laboratorio di prova uPakk (dati di fantasia)»): mai il nome di un'azienda reale.
- Un box che contiene prodotti di prova è anch'esso `demo`.
- In **produzione** i dati di prova non vengono caricati né mostrati. Il sito li etichetta «Dati di prova».
- Quando arriva il prodotto vero, si sostituiscono **tutti** i dati con quelli dell'etichetta e si toglie `demo`. Se il prodotto vero è diverso, si toglie il file di prova e si crea quello nuovo con un altro id.

### 4.6 Cosa succede dopo il merge

1. La CI valida tutti i file con le stesse regole del modulo dell'editor.
2. Il deploy di staging costruisce le pagine dello shop dai file e poi li carica nell'anagrafica del server («Anagrafica dai file del repository»), che pubblica il catalogo del carrello.
3. Regole del caricamento:
   - un prodotto nuovo viene creato;
   - un prodotto uguale non viene toccato;
   - un prodotto cambiato viene aggiornato. Fornitore, costi, note e lotti restano quelli dell'editor;
   - un file tolto dal repository fa **archiviare** il prodotto: non viene mai cancellato;
   - un prodotto **modificato a mano** nell'editor dopo l'ultimo caricamento **non viene sovrascritto**: il log del deploy segnala `conflitto: «id»`. Si riporta la modifica nel file e si fa una nuova PR. Solo il titolare può forzare il file (`catalog-run.php import --force`).
4. I prezzi e la disponibilità mostrati sulle pagine si aggiornano al caricamento dal catalogo pubblicato, senza ripubblicare il sito.

## 5. Checklist prima di aprire la PR

- [ ] Branch e titolo della PR parlano di un solo argomento.
- [ ] `php backend/tools/catalog-run.php check catalog` dà `ESITO: OK` (prodotti).
- [ ] Ogni dato del prodotto viene dall'etichetta o dal produttore, oppure il prodotto è `demo` e lo dichiara.
- [ ] Nessun costo, fornitore, dato personale o segreto nei file.
- [ ] Foto con diritti chiari e nominate `<id>-<n>.jpg`.
- [ ] Italiano completo; inglese e polacco almeno per nome, descrizione, formato e ingredienti.
- [ ] `family` e `page` puntano a pagine esistenti; le varianti hanno `variant` e `alias`.
- [ ] Voce in `docs/DEVELOPMENT-LOG.md`.
