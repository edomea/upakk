# Lead Hunter (0.1)

Pagina della dashboard (sezione **Crescita → Lead Hunter**) che indica **cosa promuovere e dove**. Ragiona su temi, mercati e community, mai su singole persone.

## Regola di base: niente scraping

Leggere profili, gruppi e commenti di Facebook, Instagram e TikTok con un robot è vietato dalle condizioni d'uso di tutte e tre le piattaforme e porta al blocco degli account: per uPakk vorrebbe dire perdere il canale di vendita principale. Raccogliere nomi, profili o commenti di persone per contattarle ricade inoltre nel GDPR senza una base legale.

Quindi il Lead Hunter usa **solo API ufficiali, dati pubblici aggregati e dati dei canali uPakk**. Nessun nome, profilo o contatto entra nel repository (che è pubblico). L'unica lista di persone sono i lead che hanno dato il consenso (parte 4), e vive nel database del backend.

## Le cinque parti

| # | Parte | Stato | Fonti |
|---|---|---|---|
| 1 | Radar trend | **attivo** (questa versione) | Wikipedia pageviews, YouTube Data API, Google Trends «Di tendenza ora» (RSS), Instagram ricerca hashtag, TikTok Creative Center a mano |
| 2 | Mappa community | **attivo** (questa versione) | Elenco curato in `backend/leadhunter/communities.json` + esiti da Matomo via `utm_content` |
| 3 | Segnali dai canali uPakk | in preparazione | Graph API Meta (pagina e Instagram Business), API TikTok Business |
| 4 | Lead con consenso | in preparazione | WhatsApp Business, Meta Lead Ads, newsletter |
| 5 | Raccomandazioni settimanali | in preparazione | Radar + community + Search Console + Matomo, preparate nel giro di seo-autopilot |

## Come scorrono i dati

```
GitHub Actions (lunedì)                     Server (cartella privata, fuori da public_html)
  collettori radar ──► radar.json ──UAPI──►  <home>/upakk-private/<ambiente>/leadhunter/radar.json
  Matomo + ordini  ──► results.json ──UAPI─►  <home>/upakk-private/<ambiente>/leadhunter/results.json
                                                  │
Repository (pubblico, curato via PR)              ▼
  backend/leadhunter/markets.json      ──►  leadhunter-core.php ──► dashboard ?section=leads
  backend/leadhunter/topics.json
  backend/leadhunter/communities.json
  backend/leadhunter/manual-signals.json
```

Le rilevazioni non vengono committate: il repository è pubblico e gli esiti per community sono informazioni commerciali. La configurazione curata invece sì, perché si rivede con le pull request come le campagne.

## File

| File | Ruolo |
|---|---|
| `backend/leadhunter/manifest.json` | Manifest compatibile con `twc-plugin-api-1` (id `upakk-lead-hunter`). Oggi il modulo è integrato nel Core come `commerce/` e `social/`: il Core non carica ancora plugin esterni (vedi `docs/core/twc-plugin-architecture.md`). |
| `backend/leadhunter/src/leadhunter-core.php` | Validazione della configurazione, lettura delle rilevazioni, calcolo del radar, filtri e link tracciati. Nessuna chiamata di rete. |
| `backend/leadhunter/src/leadhunter-view.php` | Sezione della dashboard. |
| `backend/leadhunter/markets.json` | Mercati attivi: **Polonia** (pl) e **Italia** (it), decisione del 29/11/2026: si parte con un solo paese estero più il mercato interno. I quattro mercati precedenti (BE, LU, ES, PL) restano nei dati di prova `tests/fixtures/leadhunter-module/` per i test. |
| `backend/leadhunter/topics.json` | Temi da osservare, ricerche per lingua, hashtag (massimo 25), pacchi collegati. |
| `backend/leadhunter/communities.json` | Mappa community. |
| `backend/leadhunter/manual-signals.json` | Tendenze TikTok annotate a mano dal Creative Center. |
| `backend/leadhunter-v1.css` | Stili della sezione. |
| `tests/leadhunter.php` | Test di configurazione, radar, filtri, permessi e pagina. |

Permesso `leads.view`: Amministratore Tecnico (transitorio, finché è l'unica identità che entra nella dashboard), Amministratore Operativo, Marketing.

## Radar: come si legge

Per ogni mercato e tema il radar calcola un **momentum**: la media delle variazioni settimana su settimana delle fonti disponibili.

- Wikipedia misura l'interesse **per lingua**: le visite alla voce polacca contano per la Polonia, quelle italiane per l'Italia.
- YouTube e Google Trends sono **per paese**.
- Gli hashtag Instagram sono **globali** e pesano la metà.
- Ogni fonte ha un pavimento (es. 30 visite per Wikipedia) e le variazioni sono limitate a ±300%: passare da 1 a 4 visite non è una tendenza.
- Sopra +15% il tema «sale», sotto −15% «scende».

Il risultato è una riga come «Polonia: sale 'Nduja (+50%)» con i pacchi del catalogo collegati a quel tema.

## Mappa community: come si usa

1. Le voci `kind: "ricerca"` sono **punti di partenza** (es. «Italiani a Bruxelles»), non gruppi verificati. Cercate i gruppi reali, leggete il regolamento e registrateli uno per uno con `kind: "gruppo"`, `url`, `size` con la data del controllo e `promo_policy`.
2. Iscrizione e post restano manuali.
3. Nella dashboard inserite il codice della campagna (lo stesso del Social Studio) e ogni community riceve il suo link tracciato: `utm_medium=community`, `utm_term` e `utm_content` = id della community. Usate sempre quel link nel post.
4. Gli esiti compaiono nella colonna «Esito». Le visite degli ultimi 30 giorni arrivano da Matomo, dal report Campagne con parola chiave = id community, tramite `scripts/leadhunter/collect-results.mjs`. Vengono contati solo gli id presenti nella mappa. Gli ordini compariranno quando il checkout salverà i parametri di campagna: Matomo resta senza e-commerce per l'esenzione CNIL.

Nella mappa non si registrano mai persone: solo gruppi, pagine ed enti.

## Collettori (GitHub Actions)

Workflow **Lead Hunter - radar** (`.github/workflows/lead-hunter-radar.yml`): ogni lunedì alle 05:17 UTC, oppure a mano scegliendo l'ambiente.

1. Scarica la rilevazione precedente (artifact `leadhunter-radar`): serve solo per gli hashtag Instagram, che l'API restituisce sulle ultime 24 ore.
2. `scripts/leadhunter/collect-radar.mjs` interroga le fonti configurate sull'ultima settimana chiusa (lunedì–domenica) e su quella prima.
3. `scripts/leadhunter/validate-radar.php` la valida con lo stesso codice della dashboard: temi o mercati sconosciuti bloccano la pubblicazione.
4. `scripts/leadhunter/cpanel-publish.sh` la scrive in `~/upakk-private/<ambiente>/leadhunter/radar.json` (cartella 0700, file 0600).

| Fonte | Cosa misura | Configurazione (environment `cpanel-upakk`) | Costo |
|---|---|---|---|
| Wikipedia | visite settimanali alla voce del tema, per lingua | nessuna | gratis |
| YouTube Data API | video nuovi per settimana, per paese e lingua | secret `YOUTUBE_API_KEY` | quota gratuita: 10.000 unità/giorno, il collettore ne usa al massimo `LH_YOUTUBE_BUDGET` (8.000) |
| Google Trends RSS | ricerche «di tendenza ora» nel paese, solo quelle di cucina | nessuna | gratis |
| Google Trends API | interesse per tema e paese | da aggiungere quando Google concede l'accesso alpha | — |
| Instagram hashtag | post nelle ultime 24 ore per hashtag | variabile `IG_USER_ID`, secret `META_ACCESS_TOKEN` | gratis, 30 hashtag unici ogni 7 giorni |
| TikTok | trend annotati a mano | `backend/leadhunter/manual-signals.json` | — |

Senza nessun secret il radar funziona già con Wikipedia e Google Trends RSS. L'artifact `leadhunter-radar` contiene solo dati aggregati e pubblici, ma in un repository pubblico è scaricabile da chiunque: gli esiti per community (`results.json`) non vengono mai caricati come artifact.

Se ci sono il secret `MATOMO_TOKEN` e la variabile `PUBLIC_MATOMO_URL` (vedi `docs/matomo.md`), lo stesso workflow scrive anche `results.json` con le visite per community. Questo file va solo sul server.

Test senza rete: `node scripts/leadhunter/test-collector.mjs` e `node scripts/leadhunter/test-results.mjs`.

### Come ottenere la chiave YouTube

Google Cloud Console → nuovo progetto «upakk-lead-hunter» → *API e servizi* → abilita **YouTube Data API v3** → *Credenziali* → *Crea credenziali* → *Chiave API*. Limita la chiave alla sola YouTube Data API e salvala come secret `YOUTUBE_API_KEY` nell'environment `cpanel-upakk`.

## Prerequisiti

- **Pagina Facebook + account Instagram Business** (Meta Business): servono per la ricerca hashtag e per la parte 3. La ricerca hashtag richiede la revisione dell'app Meta con la funzione *Instagram Public Content Access*; limite di 30 hashtag unici ogni 7 giorni.
- **Account TikTok Business**: per la parte 3. Per i trend TikTok non esiste un'API pubblica: si annotano a mano dal Creative Center in `manual-signals.json`.
- **WhatsApp Business**: da creare, serve per la parte 4.
- **Chiave YouTube Data API** (progetto Google Cloud, gratuita entro la quota giornaliera).
- **Google Trends API**: in alpha su invito; va richiesto l'accesso. Fino ad allora si usa il feed pubblico «Di tendenza ora».

## Community di partenza (Polonia e Italia)
- **Polonia**: italiani a Varsavia, Cracovia, Breslavia, Poznań, Danzica e gruppi nazionali; calabresi in Polonia; Camera di commercio italiana in Polonia; Istituti Italiani di Cultura di Varsavia e Cracovia; appassionati polacchi di cucina italiana (gruppi e hashtag in polacco).
- **Italia**: polacchi in Italia e in Calabria (testi in polacco, spedizione italiana), associazioni polacche in Italia, calabresi fuori regione, gruppi di cucina calabrese.
- Sono tutte voci «ricerca» o enti «da verificare»: i gruppi reali si registrano uno per uno dopo averne letto il regolamento. Nessun dato di persone.
