# Trasys Radar — Social Connector, Advertising Manager e Trasys CRM (TCRM)

Versione 1.0 · 08/12/2026 · Developer Master: uPakk. Plugin: [`tps-social-ads`](../../tps/plugins/tps-social-ads/README.md), [`tps-crm`](../../tps/plugins/tps-crm/README.md). Runtime richiesto: **1.3** ([PLUGIN-RUNTIME.md](PLUGIN-RUNTIME.md)).

## 1. Obiettivo

Dalla dashboard operativa (Amministratore operativo e profilo **Marketing**):
**prodotto o pagina → post → pubblicazione sui social → promozione a pagamento → risultati → lead nel TCRM → cliente.**
Si sviluppa su uPakk e si riusa su ogni sito TPS (Fotovoltaico Pro, IperNatura, Edomea/TMP).

## 2. Decisioni del titolare (08/12/2026)

1. App Meta e TikTok intestate a **Trasys S.r.l.**, fornitore unico multi-tenant: ogni sito collega i propri asset (Pagina, Instagram, WhatsApp, account pubblicitario).
2. **Due plugin**: `tps-social-ads` e `tps-crm`. La parte social esce da `tps-newsletter-social` alla fase S1 (l'ID del plugin newsletter non si rinomina).
3. Campagne create **in pausa**; la spesa parte solo dopo l'approvazione con password + Authenticator. Il profilo Marketing approva entro un tetto mensile e per campagna; oltre serve l'Amministratore operativo. Tetti iniziali 100 €/mese e 50 €/campagna, modificabili (da confermare dal titolare).
4. Canali: Facebook, Instagram, WhatsApp Business, TikTok; proposti in S7 Pinterest (primo), Threads, YouTube Shorts; Google Business Profile per i negozi Edomea.
5. Branch di sviluppo: `tr-trasys-radar` ("TR Trasys Radar").
6. Valgono le regole già in vigore: niente scraping e niente dati di persone senza consenso (Lead Hunter, 29/11/2026), budget extra zero, dati reali mai su staging.

## 3. Architettura

```
TPS Core (utenti, RBAC, MFA, editor, catalogo, SMTP, backup) — Runtime 1.3
 ├─ tps-social-ads   Connessioni · Composer · Coda · Ads · Inbox · Risultati · Radar
 ├─ tps-crm          Contatti · Consensi · Lead · Pipeline · Attività · Compiti · Privacy
 ├─ tps-newsletter-social   newsletter (la parte social migra in tps-social-ads)
 └─ tps-commerce (F7)       ordini → eventi di conversione e storico cliente nel TCRM
```

- I plugin parlano solo con i **servizi** (`$tps->lookup()`): `crm.lead.upsert`, `crm.consent.check`, `crm.stats`, `social.channels`, `social.spend.check`. Nessun plugin scrive nelle tabelle di un altro.
- Ogni plugin funziona anche se l'altro è spento (sezione e servizi spariscono, nessun errore).
- Dati personali e token cifrati con chiavi derivate dalla chiave d'istanza (capacità `secrets`).
- Predisposizione TMP: `store_id`, `seller_id`, canale e UUID su contatti e lead.

## 4. Ruoli e permessi

| Permesso | Amm. operativo | Marketing | Editor | Commerciale |
|---|---|---|---|---|
| `social.connect` (collegare account, tetti di spesa) | sì | — | — | — |
| `social.compose` / `social.publish` | sì | sì | solo compose | — |
| `ads.draft` / `ads.spend.approve` | sì (senza tetto) | sì (entro i tetti) | — | — |
| `inbox.reply` | sì | sì | — | sì |
| `crm.view` / `crm.manage` | sì | sì | — | — |
| `crm.leads` (solo i lead assegnati) | — | — | — | sì |
| `crm.export` | sì | — | — | — |

## 5. Fasi e stato

| Fase | Contenuto | Stato |
|---|---|---|
| **S0** | Runtime 1.3 (sezioni Social e CRM, reauth nelle azioni operative, chiavi derivate, servizi tra plugin); plugin `tps-social-ads` 0.1.0: canali, collegamenti con token cifrati, regole di spesa, registro | **fatto** 08/12/2026 |
| **C1** | Plugin `tps-crm` 0.1.0: contatti cifrati e deduplicati, consensi con storico, lead idempotenti, pipeline, cronologia, compiti, visibilità per ruolo, cancellazione su richiesta, conservazione automatica, registro delle consultazioni | **fatto** 08/12/2026 |
| **C1b** | CRM 0.2: aziende e referenti, fonti configurabili (web, social, cold call, agente, fiera…), fasi configurabili, agente e responsabile dall'anagrafica unica del Core (ruolo Agente), appuntamenti, impostazioni di inserimento | **fatto** 10/12/2026 |
| **C1c** | CRM 0.3 (primo blocco ispirato a Krayin): lead fermi con giorni massimi per fase e compito all'agente, valore / chiusura prevista / probabilità e previsione pesata, bacheca con trascinamento, etichette, import ed export CSV (Runtime 1.5) | **fatto** 10/12/2026. Rimandati (secondo blocco): preventivi e prodotti, moduli web del CRM, regole di automazione |
| **C1d** | CRM 0.4: Opzioni → notifiche email (nuovi lead da ogni canale, nuove richieste, cambi di fase, riepilogo import) a un indirizzo unico, coda con ritentativi (Runtime 1.6 `mail`). Futuro: ogni email a chi è di competenza | **fatto** 10/12/2026 |
| S1 | Pubblicazione organica Facebook + Instagram da una pagina del sito, coda idempotente, programmazione, ritentativi, verifica dei collegamenti | **codice fatto** 08/12/2026 (0.2.0, provato con Meta simulato); prova reale quando i collegamenti Meta sono pronti. Da fare: scelta della pagina/prodotto da un elenco, migrazione del dry-run |
| S2 | Meta Lead Ads → TCRM (webhook + recupero periodico); endpoint pubblico del webhook nel Template | da fare |
| S3 | WhatsApp Cloud API: inbox, template, Click-to-WhatsApp → lead | da fare |
| S4 | Advertising Manager Meta: "Sponsorizza", campagne in pausa, budget modificabile fino all'avvio, solo Italia, approvazione spesa con Authenticator, stop, risultati | **codice fatto** 08/12/2026 (0.2.0, provato con Meta simulato). Da fare: stop automatico per costo del lead (con S2), Conversions API |
| S5 | TikTok: pubblicazione (dopo l'audit), Lead Generation, campagne | da fare |
| S6 | Risultati unificati, attribuzione degli ordini, Radar (ex Lead Hunter) | da fare |
| S7 | Canali aggiuntivi (Pinterest per primo) | da fare |
| X | Rilascio come plugin firmati installabili su altri Core | da fare |
| C2 | Iscrizioni alla newsletter e moduli del sito → lead (con consenso); export con Authenticator | da fare |

## 6. Primo test reale (decisione del 08/12/2026: solo Italia)

1. Su www, Social e Ads → **Collegamenti**: Pagina Facebook, Instagram, account pubblicitario (token dell'utente di sistema) → **Verifica con Meta** su ciascuno.
2. **Post**: una ricetta già online su www (es. una pagina di `/ricette/`), testo e foto propri → Approva → controllare il post sulla Pagina.
3. **Sponsorizza questo post**: 5 € al giorno, 1 giorno, Italia, 25–65 anni → **Crea su Meta in pausa** → controllare in Gestione inserzioni.
4. **Approva la spesa e avvia** (password + Authenticator). Il giorno dopo: **Aggiorna i risultati**; se serve, **Ferma subito**.

Post e annunci di prova solo con contenuti di uPakk (o di fantasia, pubblicati dalla Pagina uPakk): mai prodotti, marchi o foto di altre aziende.

## 6b. Prerequisiti fuori dal codice (tempi di attesa)

- Meta Business Manager di Trasys S.r.l. con **verifica dell'azienda**; Pagina Facebook e Instagram professionale del sito collegati.
- App Meta di Trasys: App Review per pubblicazione su Pagine e Instagram, `leads_retrieval`, `ads_management`, messaggi WhatsApp/Instagram; livello di accesso alla Marketing API.
- Utente di sistema nel Business Manager con accesso agli asset: il suo token è quello che si incolla in **Social e Ads → Collegamenti**.
- Account pubblicitario con metodo di pagamento e limite di spesa dell'account.
- WhatsApp Business Account con numero dedicato, nome visualizzato approvato, template.
- TikTok for Developers (Login Kit + Content Posting API) con **audit**; TikTok Ads Manager con accesso API.
- Versione delle API Meta: si sviluppa su v26.0; ricontrollare a ogni fase.

## 7. Attivazione (titolare)

1. Unire la PR e attendere il deploy di staging (i plugin arrivano **spenti**).
2. Pannello tecnico dello staging → **Plugin** → attivare prima **TPS CRM**, poi **TPS Social & Ads** (approvazione delle capacità, backup automatico).
3. Pannello operativo → **CRM** e **Social e Ads** compaiono per Amministratore operativo, Marketing, Commerciale (CRM) ed Editor (Social, sola lettura).
4. Su www, stessi passi quando si decide di portarli in produzione.
