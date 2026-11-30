# Shop su misura — upakk.com/shop

Prima implementazione del modello funzionale v1.0 ([`upakk-modello-funzionale.md`](upakk-modello-funzionale.md)): nello stesso pacco uPakk il cliente mette **ricette INT'UPAKK**, **prodotti singoli** o tutti e due. Nessuna ricetta è obbligatoria. I quattro pacchi pronti restano in vendita e compaiono anche nello shop.

| Lingua | URL |
|---|---|
| it | `/shop/` |
| en | `/en/shop/` |
| es | `/es/tienda/` |
| fr | `/fr/boutique/` |
| pl | `/pl/sklep/` |

## Dove stanno i dati

> Dal 30/11/2026 i prodotti si gestiscono dalla dashboard: vedi [`anagrafica-prodotti.md`](anagrafica-prodotti.md). Quando l'anagrafica è pubblicata, lo shop usa quella; `shop.json` resta per capienza, spedizione e come catalogo di prova.

- **`backend/commerce/shop.json`** è l'unica fonte di prezzi, misure, pesi, distinte delle ricette (`bom`, versionate con `bom_version`), parametri del pacco e spedizione. **Tutti i valori sono provvisori** (`price_confirmed`, `capacity.confirmed`, `shipping.confirmed` a `false`): vanno sostituiti con i dati del sourcing e delle prove fisiche.
- **Testi** (nomi, descrizioni, formati, ingredienti da procurare) in `src/i18n/locales/*.json`, chiavi `shop` e `shopItems.<id>`. Passano dalla pipeline traduzioni come il resto dell'interfaccia.
- Le illustrazioni dei prodotti (`ShopGlyph`) sono segnaposto finché non arrivano le foto autorizzate.

## Capienza (parametri, non dati commerciali approvati)

- Capienza utile = volume interno (misure esterne InPost − `wall_mm` per lato) − `reserve_pct` per protezioni.
- Volume dell'articolo = L × P × H della confezione, × `fragile_factor` se fragile. È una **stima**, non una garanzia: validare con prove fisiche.
- Il pacco proposto è il **più piccolo che contiene tutto** (regular → medium → XL), controllando volume, peso (`max_g` − `packaging_g`) e ingombro di ogni articolo con rotazione.
- Il FillMeter è sempre riferito all'XL, così il cliente vede quanto può ancora aggiungere.
- **Nessuna divisione implicita** (`multi_box: false`): se non entra, il checkout è bloccato e il cliente vede il motivo (spazio, peso, misura, disponibilità) e corregge.
- `country_overrides`: verso la Polonia l'XL è alto 39 cm invece di 41.

## Flusso

1. Il browser stima tutto con `src/lib/shop-quote.js` (carrello salvato solo nel browser, `localStorage`).
2. Al checkout chiama `POST /backend/shop/api.php?action=quote` (JSON `{cart, country}`, limite 120/10 min per IP): risposta del backend, che è l'autorità.
3. Il cliente sceglie il punto di ritiro sulla mappa (`PickupMap`): il paese del punto decide la spedizione.
4. `POST ...?action=cart` rivalida composizione, prezzi e capienza con il paese del punto, crea l'ordine (`pack_id = upakk-<misura>`), salva l'**istantanea della composizione** in `twc_shop_order_compositions` (righe, SKU aggregati con provenienza, prezzi, regole; nessun dato personale) e porta a PayPal.
5. Ritorno, cattura e webhook restano quelli dei pacchi pronti.

Il browser invia solo `[tipo, id, quantità]`: prezzi o misure inviati dal client vengono ignorati.

## Produzione

In produzione si vendono solo ricette e prodotti con `price_confirmed: true`, e solo se `capacity.confirmed` e `shipping.confirmed` sono `true`. Con i dati attuali, tutti provvisori, lo shop in produzione mostra solo i pacchi pronti.

## Test

- `npm run test:shop`: invarianti del modello e fixture `tests/fixtures/shop-quotes.json` (dopo una modifica voluta a `shop.json`: `node scripts/test-shop.mjs --write`).
- `tests/shop-cart.php`: stessa fixture lato PHP (parità JS/PHP), parsing del carrello, catalogo non valido.
- `tests/commerce-mysql.php`: ordine da carrello con istantanea immutabile, senza dati personali.

## Da fare

- Dati reali da sourcing: misure, pesi, prezzi, produttori, foto, testi obbligatori (Reg. UE 1169/2011) e `teme_caldo`.
- Politica multi-collo da approvare (oggi: si corregge il carrello).
- Elenco ordini in dashboard: mostrare la composizione dall'istantanea; packing list ed etichette DYMO dalla stessa istantanea.
- Revisione madrelingua dei testi tradotti.
