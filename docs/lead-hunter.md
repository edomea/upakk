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
| `backend/leadhunter/markets.json` | Mercati: Belgio, Lussemburgo, Spagna, Polonia con le loro lingue. |
| `backend/leadhunter/topics.json` | Temi da osservare, ricerche per lingua, hashtag (massimo 25), pacchi collegati. |
| `backend/leadhunter/communities.json` | Mappa community. |
| `backend/leadhunter/manual-signals.json` | Tendenze TikTok annotate a mano dal Creative Center. |
| `backend/leadhunter-v1.css` | Stili della sezione. |
| `tests/leadhunter.php` | Test di configurazione, radar, filtri, permessi e pagina. |

Permesso `leads.view`: Amministratore Tecnico (transitorio, finché è l'unica identità che entra nella dashboard), Amministratore Operativo, Marketing.

## Radar: come si legge

Per ogni mercato e tema il radar calcola un **momentum**: la media delle variazioni settimana su settimana delle fonti disponibili.

- Wikipedia misura l'interesse **per lingua**: le visite alla voce francese contano per Belgio e Lussemburgo, quelle olandesi per il Belgio, ecc.
- YouTube e Google Trends sono **per paese**.
- Gli hashtag Instagram sono **globali** e pesano la metà.
- Ogni fonte ha un pavimento (es. 30 visite per Wikipedia) e le variazioni sono limitate a ±300%: passare da 1 a 4 visite non è una tendenza.
- Sopra +15% il tema «sale», sotto −15% «scende».

Il risultato è una riga come «Belgio: sale 'Nduja (+50%)» con i pacchi del catalogo collegati a quel tema.

## Mappa community: come si usa

1. Le voci `kind: "ricerca"` sono **punti di partenza** (es. «Italiani a Bruxelles»), non gruppi verificati. Cercate i gruppi reali, leggete il regolamento e registrateli uno per uno con `kind: "gruppo"`, `url`, `size` con la data del controllo e `promo_policy`.
2. Iscrizione e post restano manuali.
3. Nella dashboard inserite il codice della campagna (lo stesso del Social Studio) e ogni community riceve il suo link tracciato: `utm_medium=community`, `utm_content=<id community>`. Usate sempre quel link nel post.
4. Gli esiti (visite, ordini) arrivano da Matomo e dagli ordini del backend e compaiono nella colonna «Esito».

Nella mappa non si registrano mai persone: solo gruppi, pagine ed enti.

## Prerequisiti

- **Pagina Facebook + account Instagram Business** (Meta Business): servono per la ricerca hashtag e per la parte 3. La ricerca hashtag richiede la revisione dell'app Meta con la funzione *Instagram Public Content Access*; limite di 30 hashtag unici ogni 7 giorni.
- **Account TikTok Business**: per la parte 3. Per i trend TikTok non esiste un'API pubblica: si annotano a mano dal Creative Center in `manual-signals.json`.
- **WhatsApp Business**: da creare, serve per la parte 4.
- **Chiave YouTube Data API** (progetto Google Cloud, gratuita entro la quota giornaliera).
- **Google Trends API**: in alpha su invito; va richiesto l'accesso. Fino ad allora si usa il feed pubblico «Di tendenza ora».
