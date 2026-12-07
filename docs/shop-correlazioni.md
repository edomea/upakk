# Correlazioni sito ↔ shop

Regola del titolare (06/12/2026): **se un prodotto o un box compare in qualsiasi area del sito, è sempre collegato allo shop, e viceversa.** Quando un ingrediente ha più varianti in vendita (es. 'nduja classica e affumicata), il collegamento vale per la variante, e le pagine correlate mostrano tutte le varianti in vendita, a loro volta collegate alle pagine del sito che ne parlano: un anello chiuso.

Vale solo dove lo shop è acceso (staging, sito completo). Sul sito vetrina (www) non c'è nessuna pagina né collegamento verso lo shop; in produzione completa compaiono solo prodotti e box con prezzo confermato.

## Modello

| Oggetto | Chiave | Dove si imposta |
|---|---|---|
| Ingrediente (famiglia) | slug della scheda della dispensa (`nduja`) | `family` nel file `catalog/products/<id>.json` · *Scheda della dispensa* nell'anagrafica |
| Variante | il prodotto (`nduja-affumicata-180`) | `texts.<lingua>.variant` e `alias` per lingua |
| Box Int' u Pakk | il box nato da una ricetta (id = slug della ricetta) | `page` nel file `catalog/boxes/<id>.json` · *Ricetta del sito da cui nasce il box* (anagrafica) |

Il significato di `family` e `page` lo decide il sito in `backend/catalog/site.json` (contratto prodotti TPS v1, uguale per tutti i siti: [PUBBLICAZIONI.md](tps/PUBBLICAZIONI.md)).

Il box prende il nome **«Int' u Pakk – <titolo della ricetta>»** (chiave `shopLinks.boxName`), con il titolo fino alla prima virgola.

Fonte del catalogo per la build: i file `catalog/` del repository (istantanea scritta in CI da `catalog-run.php snapshot`), più le schede scritte a mano nell'editor che il repository non ha (`scripts/shop-catalog-fetch.mjs`). Dopo il deploy il server carica gli stessi file nell'anagrafica e pubblica il catalogo del carrello. Senza file: `backend/commerce/shop.json` (prodotti di prova minimi, usati anche dai test del preventivo).

**Dati dal vivo**: le schede di prodotti e box (pagine dello shop, riquadri «Nello shop») leggono al caricamento il catalogo pubblicato (`action=catalog`, componente `ShopLive`): prezzo, nome della variante ed esaurito si aggiornano senza ripubblicare il sito.

**Motore comune**: il riconoscimento dei nomi e i link nel testo sono nel tema TPS (`@edomea/tps-theme/commerce/`), usabili da ogni sito; uPakk fornisce solo il registro (`src/lib/correlations.ts`, `/tps-shop-links.json`).

## Come si trovano le correlazioni (`src/lib/correlations.ts`)

Per ogni pagina del sito (ricette, dispensa, Calabria, racconti, pagine libere, in tutte le lingue):

1. **Riferimenti espliciti**: ingredienti della ricetta collegati alla dispensa; link Markdown a schede della dispensa e a ricette, anche con slug tradotti.
2. **Menzioni nel testo**: nomi delle schede della dispensa in tutte le lingue e nomi delle varianti (`alias`), il più lungo vince («'nduja affumicata» prima di «'nduja»), apostrofi tipografici uniformati (`src/lib/mentions.mjs`).
3. Una ricetta è sempre correlata al box che nasce da lei.

Un ingrediente correlato porta con sé tutte le sue varianti in vendita e i box che le contengono.

## Dove si vede

- **Shop**: `/shop/prodotti/<id>/` (altre varianti, box che lo contengono, «Ne parliamo qui»), `/shop/box/<id>/` (contenuto, da procurare, la ricetta), `/shop/ingredienti/<slug>/` (tutte le varianti). Le schede di `/shop/` portano a queste pagine. Lingue: `shop/products|box|ingredients` (en), `tienda/…` (es), `boutique/…` (fr), `sklep/…` (pl).
- **Ricetta**: «Nello shop» dopo ogni ingrediente in vendita, riquadro «Compra il box di questa ricetta» al posto dell'invito generico, blocco «Nello shop».
- **Scheda della dispensa**: «Varianti in vendita». **Articoli della Calabria**: «Nello shop».
- **Ovunque nei testi redazionali** (`[data-tps-md]`, `[data-tps-blocks]`, anche nelle viste del tema): la prima menzione di ogni prodotto o ingrediente diventa un link allo shop, nella lingua della pagina (`integrations/shop-links.mjs`, dopo la build; max 8 per pagina; mai in titoli, link, codice). Un blocco si esclude con `data-shop-nolink`. Registro pubblico: `/tps-shop-links.json`.
- Sitemap e dati strutturati (`Product`/`Offer`, `ItemList`, `BreadcrumbList`) per le pagine dello shop.

## Aggiungere un prodotto o un box

Via GitHub (modalità normale): un file in `catalog/` secondo [PUBBLICAZIONI.md](tps/PUBBLICAZIONI.md). Dalla dashboard (solo emergenza):

1. Anagrafica → prodotto → **Collegamenti con il sito**: slug della scheda della dispensa; se l'ingrediente ha più varianti, *Variante* nei testi e i nomi con cui compare negli articoli.
2. Ricetta (box) → *Ricetta del sito da cui nasce il box*.
3. Pubblica il catalogo: al deploy successivo di staging pagine e collegamenti si aggiornano. Se la scheda della dispensa non esiste ancora, il prodotto resta in vendita ma senza correlazioni: quando la redazione la pubblica, il collegamento nasce da solo (anche al contrario: un nuovo articolo che nomina il prodotto viene collegato allo shop).

Test: `node scripts/test-correlations.mjs` (nomi, link nel testo, catalogo scaricato, riferimenti del repository), `tests/catalog-mysql.php` (campi dell'anagrafica, migrazione, istantanea), `tests/shop-cart.php`.
