# Piano: SEO del portale, TPS Content Editor, SEO Dashboard

Stato: **proposta** del 02/12/2026 (chat UPAKK, Developer Master). Nulla di quanto descritto è implementato.
Richiesta del titolare: ottimizzare la SEO per far conoscere uPakk; dashboard di controllo SEO; plugin TPS Content Editor con i post pubblicati nel suo database; trasferire nel database le pagine già costruite (ricette, dispensa, Calabria).

Vincolo che guida tutto il piano: **l'indicizzazione di www.upakk.com non si tocca**. Le pagine restano HTML statico generato da Astro, agli stessi indirizzi, con lo stesso contenuto. Cambia solo da dove Astro legge i testi.

## Situazione verificata (02/12/2026)

- `backend/` (Core) usa MySQL via PDO (`site-config.php`), Plugin Manager con pacchetti firmati `twc-plugin-api-1`. Nessun editor di contenuti presente.
- I contenuti stanno in Markdown nel repository: 13 ricette, 14 pagine dispensa, 7 articoli Calabria, traduzioni EN/PL in `src/content/translations/`. Astro li legge con il loader `glob` (`src/content.config.ts`).
- Mancano 22 traduzioni EN/PL (4 ricette nuove e 7 articoli): pagine che oggi non esistono in inglese e polacco.
- Dati strutturati già presenti: Organization, WebSite, Recipe, Article, BreadcrumbList; sitemap con hreflang; robots; og:image per pagina.
- Search Console **non collegato**. Progetto OpenSEO "uPakk" esistente, senza account Google collegato, 325 crediti residui.

## Fase 0 — SEO subito (senza Core)

| # | Attività | Chi | Costo |
|---|---|---|---|
| 0.1 | Google Search Console (proprietà di dominio `upakk.com`), invio sitemap; Bing Webmaster Tools | titolare (verifica DNS) | zero |
| 0.2 | 22 traduzioni mancanti EN/PL scritte a mano | Claude | zero |
| 0.3 | Ricerca parole chiave mirata (ricette calabresi, singoli piatti, "trasferirsi in Calabria", radici, emigrazione) e revisione di titoli, descrizioni, H1 | Claude, OpenSEO entro i crediti residui | crediti già disponibili |
| 0.4 | IndexNow (Bing, Yandex) a ogni pubblicazione; `ItemList` sugli indici ricette/dispensa/Calabria; `sameAs` social nell'Organization | Claude, PR | zero |
| 0.5 | Fuori dal sito: profilo Google Business di uPakk a Cirò Marina; contatti con associazioni di calabresi all'estero, chef e produttori per link e citazioni; ogni contenuto nuovo rilanciato via newsletter e social | titolare + Claude (testi) | zero |

## Fase 1 — Core in produzione

Come da proposta precedente: inventario `backend/` vs `Trasys-it/fotovoltaico-pro`, `tps/core/`, collaudo su staging, installazione su www.upakk.com in `/backend/` (noindex, MFA, backup, database dedicato). Le pagine pubbliche non cambiano.

## Fase 2 — Plugin `tps-content-editor`

Nasce dal prototipo FVP (`feature/fvp-phase3-pages-editor`, PR #56) come previsto da ROADMAP #5, generalizzato per Astro.

**Database (MySQL del Core, prefisso `tps_ce_`)**
- `content`: id, tipo (ricetta, ingrediente, articolo, racconto), slug, stato (bozza, programmato, pubblicato), data di pubblicazione e aggiornamento, campi in JSON validati con lo stesso schema di `src/content.config.ts`, foto.
- `content_i18n`: traduzioni per lingua, con hash della versione italiana, flag macchina/revisionata.
- `revisions`: storico append-only di ogni salvataggio.
- `media`: manifesto foto con licenza, autore, fonte (oggi `src/data/foto.json`).
- `redirects`: vecchio indirizzo → nuovo (301) quando si rinomina uno slug, così nessuna pagina indicizzata va persa.

**Ruoli (RBAC del Core)**: autore, revisore, editore (pubblica), amministratore. Accesso con doppio fattore.

**Editor**: modulo per tipo generato dallo schema; anteprima; pannello SEO per singolo post (anteprima del risultato Google, lunghezza titolo/descrizione, alt delle foto, link interni, copertura lingue, traduzioni scadute).

**Collegamento con Astro**
1. Il plugin espone `GET /backend/api/content/export` (sola lettura, token dedicato): JSON con tutti i contenuti pubblicati, traduzioni e checksum.
2. Nel workflow di pubblicazione, prima della build, si scarica l'export; in `src/content.config.ts` il loader `glob` viene sostituito da un loader che legge l'export. Le viste non cambiano.
3. "Pubblica" nell'editor avvia il workflow GitHub (`repository_dispatch`, token con il solo permesso Actions sul repository). In alternativa senza token: controllo programmato che ricostruisce solo se il checksum è cambiato.
4. Ogni pubblicazione salva l'export anche nel repository (`content-snapshot/`): copia di sicurezza e storico, **non** più sorgente.

## Fase 3 — Trasferimento delle pagine esistenti nel database

1. Script `scripts/content-export-md.mjs`: converte Markdown e traduzioni nel formato dell'export.
2. Import idempotente nel plugin (per tipo + slug), prima su staging.
3. **Prova di non regressione**: build A dai Markdown attuali, build B dall'export del database. L'HTML deve risultare identico (a parte date di build). Solo con esito identico si cambia sorgente in produzione: è la garanzia che Google non veda differenze.
4. Passaggio: le attività programmate (ricetta il venerdì, tradizioni il mercoledì, luoghi la domenica) smettono di scrivere Markdown e creano i contenuti tramite API dell'editor. Durante il passaggio restano in pausa al massimo un ciclo.
5. I Markdown di `src/content/{ricette,dispensa,calabria}` vengono rimossi dal sorgente con una PR dedicata, dopo una settimana di funzionamento verificato.

## Fase 4 — Plugin `tps-seo-dashboard`

Pannello nel Core, sezione SEO:
- **Search Console** (API gratuita, account di servizio Google aggiunto come utente con permessi limitati): clic, impressioni, CTR, posizione media nel tempo; query e pagine principali; pagine non indicizzate.
- **Opportunità**: query in posizione 8–20 → suggerimento di aggiornare la pagina corrispondente, con link diretto all'editor.
- **Salute del sito** dai controlli già presenti in CI (`check-seo`, link rotti, pagine orfane) e copertura traduzioni per lingua.
- **Pubblico**: iscritti alla newsletter; visite da Matomo senza cookie (PR #6) se approvata.
- **Bing** tramite IndexNow e Bing Webmaster API (gratuiti).

Il plugin legge e mostra; non modifica i contenuti (lo fa l'editor).

## Autorizzazioni necessarie

| Cosa | Fase | Costo |
|---|---|---|
| Accesso Search Console / verifica DNS | 0 | zero |
| Database del portale su cPanel (produzione e staging) | 1 | zero |
| Accesso in lettura a `Trasys-it/fotovoltaico-pro` (Core e prototipo editor) | 1–2 | zero |
| Token GitHub con permesso Actions solo su `edomea/upakk`, conservato nella cartella privata del Core | 2 | zero |
| Account di servizio Google per l'API Search Console | 4 | zero |
| Installazioni in produzione e cambio sorgente dei contenuti | 1, 3 | zero; ciascuna con via esplicito |

Budget extra: zero. Tutto passa da PR, gate Master e collaudo su staging.
