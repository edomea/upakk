# Punti di ritiro InPost (solo PUDO, niente locker)

Decisione del titolare (29/11/2026): i pacchi uPakk si consegnano **solo nei negozi InPost Point (PUDO / PaczkoPunkt)**, non nei locker.

## Componenti

| Parte | File | Ruolo |
|---|---|---|
| Pagina pubblica | `src/views/Pickup.astro` (rotta `pickup`: `/punti-di-ritiro/`, `/pl/punkty-odbioru/`, …) | Mappa + "Come funziona il ritiro", link dalla home |
| Mappa | `src/components/PickupMap.astro` | Leaflet (npm) + OpenStreetMap. `mode="browse"` (pagina) o `mode="checkout"` (campi `pudo_id`, `pudo_cc`, `pudo_name`, `pudo_address` + evento `upakk:pudo-selected`) |
| API | `backend/pudo/api.php` | `action=points&cc=XX` (tutti i PUDO del paese), `action=nearest&cc=XX&q=…` o `&lat=…&lng=…` (i 5 più vicini, il primo è il più vicino) |
| Dati | `backend/pudo/sync.php` (solo CLI) | Scarica i punti InPost, scarta locker e punti non attivi, salva `pudo-XX.json` nella **directory privata** (`~/upakk-private/<env>/pudo/`), fuori dal webroot che il deploy sostituisce |
| Cron | workflow **"cPanel - cron punti di ritiro (staging)"** | Cron orario; lo script aggiorna solo se i dati hanno più di 20 ore |

## Criteri (uguali per pagina e checkout)

- Paesi = `ship_to` del catalogo (gli stessi del checkout).
- Solo punti di tipo `pop`; esclusi `parcel_locker` e stati `NonOperating`, `Disabled`, `Removed`, `Overloaded`.
- Punto più vicino: geocodifica dell'indirizzo con Nominatim (OpenStreetMap, cache 90 giorni, massimo 1 richiesta/s), poi distanza in linea d'aria.
- Il punto salvato dal cliente nella pagina pubblica resta nel suo browser; al checkout vince il punto più vicino all'indirizzo, se presente.

## Paesi e fonti dati

- **PL**: elenco pubblico InPost `api-pl-points.easypack24.net` — attivo.
- **BE, LU, ES**: servono le credenziali **InPost Global API** (OAuth2) nel config privato. Fino ad allora la mappa mostra "presto disponibili".

## Da fare

- Collegare `PickupMap` (mode `checkout`) al modulo d'ordine al posto del campo testuale "locker" e salvare il codice del punto nell'ordine.
- Aggiornare i testi del sito che parlano ancora di "locker".
- Volumi alti: valutare un servizio di geocodifica e di mappe a pagamento (policy d'uso di Nominatim e delle tile OSM).
