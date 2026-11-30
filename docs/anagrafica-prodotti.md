# Anagrafica prodotti — dashboard operativa

Dove si inseriscono prodotti, ricette, categorie, lotti e scadenze di uPakk. Dashboard: `/backend/`, accesso con utente operativo.

| Sezione | Chi la vede (permesso) | Cosa contiene |
|---|---|---|
| **Anagrafica prodotti** (`?section=products`) | Amministratore Operativo, E-commerce Manager, Buyer (`catalog.manage`) | Prodotti, Ricette INT'UPAKK, Categorie, Pubblicazione |
| **Lotti e scadenze** (`?section=stock`) | gli stessi + Responsabile Logistica, Magazziniere (`stock.manage`) | Carico merce, lotti in ordine di prelievo, rettifiche, blocchi, richiami, registro movimenti |
| Pulsante **Pubblica** | Amministratore Operativo, E-commerce Manager (`catalog.publish`) | Porta l'anagrafica sullo shop |

## Scheda prodotto

1. **Identificazione**: codice (non modificabile dopo la creazione), EAN con controllo della cifra di controllo, stato (bozza / attivo / archiviato), categoria, alimentare o no, marchio.
2. **Testi per lingua** (it obbligatorio; en, pl, es, fr): nome, formato visibile, descrizione, ingredienti, conservazione, uso, avvertenze, materiali. Negli ingredienti gli allergeni vanno tra asterischi (`farina di *grano*`) e nello shop escono in grassetto.
3. **Produttore e origine**.
4. **Confezione, misure e peso** per il configuratore: tipo di confezione (niente vetro), quantità netta, L × P × H in mm, peso lordo, fragile, teme il caldo. La scheda mostra ingombro stimato, pacco minimo e pezzi per XL.
5. **Etichetta alimentare** (Reg. UE 1169/2011): TMC o scadenza, durata, vita residua minima all'arrivo, 14 allergeni (o "nessuno"), tracce, dichiarazione nutrizionale per 100 g.
6. **Non alimentari**: conformità (GPSR, MOCA, CPNP, tessile), valore unitario.
7. **Prezzo e acquisto**: prezzo IVA inclusa, aliquota, prezzo confermato, costo e fornitore (riservati, mai pubblicati), pezzi per cartone, ordine minimo, disponibilità (da lotti o su ordinazione), vendibile da solo o solo dentro una ricetta.
8. **Foto**: fino a 4, ridimensionate a 1600 px e ripulite dai metadati; salvate nella cartella privata e servite da `/backend/shop/api.php?action=img`.
9. **Note interne**.

Lo stato **Attivo** richiede i dati obbligatori (misure, peso, prezzo, quantità netta, produttore; per gli alimentari anche ingredienti, allergeni, tabella nutrizionale, tipo di data, indirizzo del produttore). Gli altri mancanti (traduzioni, foto, prezzo da confermare) sono avvisi.

## Assistente AI (Claude)

Riquadro **Censisci con l'assistente AI** nella scheda Prodotti: si scrive un codice a barre, un nome o una descrizione (più eventuali indicazioni) e il server:
1. se è un codice a barre, legge i dati pubblici di **Open Food Facts**;
2. chiede a **Claude** (API Anthropic, modello `CATALOG_AI_MODEL` in `backend/catalog/catalog-ai.php`) di cercare il prodotto sul web (fino a 5 ricerche) e di compilare la scheda con uno strumento a schema fisso;
3. apre il modulo **Nuovo prodotto già compilato in bozza**, con affidabilità, fonti consultate e un elenco di cose da controllare.

Regole: l'AI non salva nulla e non attiva nulla; non compila prezzo, costo né fornitore; misure, peso, ingredienti, allergeni e valori nutrizionali solo se trovati in una fonte (altrimenti vuoti). I testi arrivano già in it, en, pl, es, fr. Nelle schede esistenti (prodotti e ricette) il pulsante **Traduci con l'AI le lingue mancanti** propone le traduzioni dall'italiano salvato: si controllano e si salvano.

- Chiave: `<privata>/anthropic.key` (0600), scritta dal workflow **cPanel - chiave AI** dal secret `ANTHROPIC_API_KEY`, che prima verifica chiave e modello e fa una prova reale (`scripts/ai-smoke.php`).
- Limite: 30 richieste all'ora per utente. Costo indicativo: ricerche web 10 $ ogni 1.000, più i token.
- Test con risposte simulate: `tests/catalog-ai.php`.

## Lotti e scadenze

- Ogni consegna è un lotto: codice, scadenza/TMC (obbligatoria per gli alimentari), data di arrivo, pezzi, DDT, costo. Avviso se la vita residua è sotto il minimo del prodotto.
- **Prelievo FEFO**: prima il lotto che scade prima, esclusi bloccati, richiamati, esauriti e quelli che scadono entro 30 giorni (non spedibili).
- **Vendibili nello shop** = pezzi dei lotti prelevabili. Lo shop controlla la giacenza in tempo reale: niente da ripubblicare dopo un carico.
- Rettifiche e cambi di stato richiedono un motivo e finiscono nel registro movimenti (tracciabilità per i richiami).

## Ricette

Distinta scelta dall'anagrafica (fino a 20 prodotti), persone, tempo, prezzo, testi per lingua (ingredienti da procurare, preparazione). Se cambia la distinta, `bom_version` sale. Una ricetta attiva richiede prodotti attivi; un prodotto in una ricetta attiva non può tornare in bozza.

## Pubblicazione

**Pubblica** scrive `<privata>/catalog/published.json` (0600) nel formato di `backend/commerce/shop.json`, con soli prodotti e ricette attivi e senza costi, fornitori o note. Da quel momento:
- l'API dello shop (preventivo, ordine) usa il catalogo pubblicato, con giacenza dai lotti;
- la pagina `/shop` carica `action=catalog` e sostituisce i prodotti di prova con quelli dell'anagrafica, con foto e scheda prodotto (ingredienti, allergeni, valori nutrizionali, produttore);
- in produzione restano fuori i prezzi non confermati.

**Ritira pubblicazione** cancella il file: lo shop torna ai segnaposto del repository. Capienza dei pacchi e prezzi di spedizione restano in `backend/commerce/shop.json`.

Prodotti che **temono il caldo**: se un pacco ne contiene uno, la mappa del checkout mostra solo negozi InPost e il backend rifiuta i locker.

## Tabelle

`twc_cat_categories`, `twc_cat_products`, `twc_cat_lots`, `twc_cat_lot_moves`, `twc_cat_recipes`, `twc_cat_recipe_lines` (create alla prima apertura; 10 categorie predefinite).

## Test

`tests/catalog.php` (validazione, completezza, FEFO, ricette, istantanea senza dati riservati), `tests/catalog-mysql.php` (in CI), `scripts/test-shop.mjs` + `tests/shop-cart.php` (giacenza e "solo negozi", parità JS/PHP).

## Da fare

- Allocazione dei lotti all'ordine pagato e scarico automatico all'impacchettamento.
- Etichette DYMO e packing list dai dati dell'anagrafica.
