# Roadmap TPS dal punto di vista di uPakk (Developer Master)

Regole: [TPS Core Shared Rules v1.1](tps/TPS-CORE-SHARED-DEVELOPMENT-RULES.md). Tutto ciò che segue è **proposta o attività da svolgere**, salvo dove indicato come verificato.

## Priorità

| # | Attività | Dipende da | Stato |
|---|---|---|---|
| 1 | Inventario verificabile del Core in `backend/` e confronto commit per commit con `Trasys-it/fotovoltaico-pro` (regole §4, §13) | accesso in lettura ai repository Trasys-it | da fare |
| 2 | Classificazione definitiva Core / plugin / personalizzazioni (oggi solo preliminare in HANDOVER) | 1 | da fare |
| 3 | Sorgente ufficiale di Core e plugin in `edomea/upakk` (**deciso dal titolare il 02/12/2026**); definire la struttura delle cartelle e congelare le varianti | 1, 2 | struttura da approvare |
| 4 | **TPS Master Validator** (gate automatico, §14.2) | 3, permessi tra `edomea` e `Trasys-it` | progettato, non implementato |
| 5 | **Editor nel TPS Core** (regole v1.2): fase 1 archivio + Decap CMS nel pannello, plugin ritirato; fase 2 pagine generate dal Core sui modelli Astro (prima una scheda prodotto); fase 3 menu/categorie, ritiro dei workflow dei contenuti. Poi adozione in Fotovoltaico Pro — [guida](tps/EDITOR.md) | 3, 4 | **fase 1 fatta** (04/12/2026); fase 2: scrittura delle pagine dal Core fatta (tipi del tema base), uPakk ancora via GitHub; migrazione Staging → Live via API, eliminazione e anteprima nel sito fatte (04/12/2026) |
| 5a | **SEO del portale, fase 0** (Search Console, 22 traduzioni, parole chiave, IndexNow) — [piano](tps/PIANO-CONTENT-EDITOR-E-SEO.md) | accesso Search Console del titolare | da fare |
| 5i | **Tema base TPS** (`@edomea/tps-theme`, `tps/themes/tps-base`): contratto dei contenuti, layout, componenti, lingue, viste generiche, SEO; progetto di partenza `tps/themes/tps-starter`; estratto da uPakk con prova "HTML identico"; pacchetto su GitHub Packages | — | **fatto** (0.2.0, 03/12/2026): un nuovo progetto cambia solo stile e contenuti; prima pubblicazione del pacchetto col tag `tps-theme-v0.2.0` |
| 5b | **TPS Content Editor** con database dei post e trasferimento di ricette, dispensa e articoli Calabria; prova di non regressione HTML prima del cambio sorgente — [piano](tps/PIANO-CONTENT-EDITOR-E-SEO.md), [handover](HANDOVER-CONTENT-EDITOR.md) | 1, 3, 5, Core in produzione | **superato** (04/12/2026): la 1.0 è stata bocciata e il plugin eliminato; archivio e redazione sono nel Core (punto 5) |
| 5e | **TPS Core su www.upakk.com** (archivio utenti unico, e-commerce spento) | autorizzazione del titolare 02/12/2026 | **fatto** (online 756b71b) |
| 5f | **TPS Plugin Runtime** (esecuzione dei plugin firmati) — [progetto](tps/PLUGIN-RUNTIME.md) | — | **v1.1 fatta** (03/12/2026): sezioni e azioni dei plugin nel pannello operativo, file statici dei plugin |
| 5h | **TPS Security — AntiSpam 1.0.0** (plugin comune, Turnstile) — [README](../tps/plugins/tps-security/README.md) | — | **fatto**; adozione in Fotovoltaico Pro da fare (SMTP proposte FCC) |
| 5g | **TPS Accedi con Google** (plugin, per clienti e iscritti; staff sempre con password + TOTP; app Google per marchio) | 5f, area clienti | proposto, dopo il Content Editor |
| 5d | **TPS Backup** (nel Core, decisione 02/12/2026) su Google Drive (quotidiano con 7 copie, automatico prima di ogni aggiornamento, manuale): primo plugin da installare — [piano](tps/PIANO-CONTENT-EDITOR-E-SEO.md) | — | **attivo** su www.upakk.com (Drive collegato, verificato 02/12/2026) |
| 5c | **TPS SEO Manager** (controllo sito, Search Console, OpenSEO, autopilot AI) — [piano](tps/PIANO-CONTENT-EDITOR-E-SEO.md) | Core in produzione, account di servizio Google | proposto |
| 5j | **TPS Release** — pubblicazione in produzione e prima installazione dal pannello (handover di Fotovoltaico Pro) — [guida](tps/RELEASE.md) | 5e | aggiornamento fatto (04/12/2026); prima installazione dal pannello (sezione Staging) con collegamento Staging → Live automatico, collaudata su un sottodominio di prova poi cancellato (05/12/2026); ripristino automatico da fare. Passaggio alla nuova chat del Core: [HANDOVER-CORE](HANDOVER-CORE.md) (06/12/2026) |
| 6e | **TPS E-commerce** (base online del futuro TMP, decisioni 06/12/2026) — [roadmap](tps/ECOMMERCE-ROADMAP.md): F0 protezione dei dati → F1 ordini → F2 tasse e fatture → G1 controllo prima della vendita → F3–F6 → F7 plugin | — | da avviare (F0) |
| 6f | **Correlazioni sito ↔ shop** — [doc](shop-correlazioni.md): pagine prodotto/box/ingrediente, box Int' u Pakk dalle ricette, link nel testo, campi nell'anagrafica | — | fatto (staging) |
| 6g | **Anagrafica via GitHub** — contratto prodotti TPS v1, `catalog/`, caricamento nello staging, prodotti di prova delle 13 ricette nel carrello, [linea guida delle pubblicazioni](tps/PUBBLICAZIONI.md) | — | fatto (staging) |
| 6h | **Trasys Radar — Social Connector, Advertising Manager e TCRM** (plugin `tps-social-ads` e `tps-crm`, decisioni 08/12/2026) — [progetto](tps/SOCIAL-ADS-CRM.md): S0 base → C1 CRM → S1 FB+IG → S2 Lead Ads → S3 WhatsApp → S4 Ads Meta → S5 TikTok → S6 risultati e Radar → S7 canali extra → X estrazione | 5f (Runtime 1.3) | **S0 e C1 fatti** (08/12/2026, branch `tr-trasys-radar`); prossimo S1 (serve l'app Meta approvata) |
| 6 | Estrazione dei plugin nati in uPakk (E-commerce, Product, Configurator, Payment, Shipping, Social; Newsletter da valutare) | 3, 4, contratto plugin | da fare: è la fase F7 della [roadmap e-commerce](tps/ECOMMERCE-ROADMAP.md) |

## Piano di attuazione del gate (TPS Master Validator) — proposta

Requisito vincolante: approvazione tecnica **autonoma** di uPakk sulle modifiche condivise; nessun bypass; nessuna autoapprovazione da commento AI o da check modificabile dalla PR.

1. **Verifiche preliminari (nessun costo, nessuna modifica)**: quali repository esistono in `Trasys-it`; se `edomea` e `Trasys-it` possono condividere un'app GitHub; disponibilità di branch protection e required checks sui piani attuali; quote di minuti CI (repository pubblici vs privati).
2. **Contratto di report**: file JSON firmato legato allo SHA del candidato (esito APPROVATO/RESPINTO/BLOCCATO, versione delle regole, elenco controlli con evidenze, versioni delle dipendenze).
3. **Due livelli di job** nella sorgente comune:
   - *non privilegiato* (`pull_request`, nessun segreto, nessun token di scrittura): build, lint, test unitari e integrati, compatibilità Core/plugin, migrazioni su database sintetico, prova su un'istanza uPakk di test con dati sintetici e sugli altri Template interessati;
   - *attestazione* (identità attendibile del Master, es. GitHub App con permessi minimi `checks:write` + `contents:read`, regole del validator in un repository/branch non modificabile dai Contributor): legge gli artefatti del job non privilegiato, applica la policy ed emette il check obbligatorio.
4. **Protezioni**: required check del validator su `main` della sorgente comune; qualsiasi push sul candidato o sulla base invalida l'esito.
5. **Eccezioni**: sicurezza, identità, dati, contratti incompatibili, policy del validator, operazioni distruttive o spese → autorizzazione esplicita del titolare.
6. **Collaudo** del validator stesso con PR di prova (una da approvare, una da respingere, una con accessi insufficienti → BLOCCATO).

Autorizzazioni necessarie prima di attivarlo: creazione/scelta dei repository, installazione dell'app GitHub, modifica delle protezioni dei branch, eventuale uso di minuti CI a pagamento. **Budget extra zero** finché il titolare non decide diversamente.

## Core e plugin ufficiali nel repository uPakk — struttura proposta

Decisione del titolare (02/12/2026): il TPS Core originale e i plugin ufficiali stanno in `edomea/upakk`. Proposta di organizzazione, **da approvare prima di spostare qualsiasi file**:

```text
edomea/upakk
├── tps/                      ← sorgente ufficiale condivisa (gate Master obbligatorio)
│   ├── core/                 ← TPS Core (oggi la copia in backend/, da consolidare con FVP)
│   ├── plugins/<id>/         ← un plugin per cartella, con twc-plugin.json, test, changelog
│   ├── registry.json         ← versioni, compatibilità, checksum delle release
│   └── CHANGELOG.md
├── backend/, src/, public/   ← Template uPakk (installazione, personalizzazioni, contenuti)
└── tps-project.json          ← versioni di Core e plugin usate dal sito uPakk
```

Punti da gestire:

1. **Separazione netta**: il codice in `tps/` non deve dipendere da dominio, database, credenziali o testi di uPakk; il sito uPakk usa Core e plugin come qualunque altro Template, attraverso una release.
2. **Migrazione non distruttiva**: oggi il Core funzionante è in `backend/`. Prima l'inventario (#1), poi copia in `tps/core/` con storico, test e verifica su staging; `backend/` continua a funzionare finché la nuova strada non è collaudata.
3. **Gate sui percorsi**: le regole del Master (CODEOWNERS e/o ruleset sui percorsi `tps/**`, check obbligatorio del validator) si applicano solo a `tps/`; contenuti e frontend di uPakk continuano con il flusso attuale.
4. **Segreti**: le PR dei Contributor non devono mai accedere ai segreti di produzione di uPakk (environment `cpanel-upakk` protetto, nessun `pull_request_target` con checkout del codice proposto).
5. **Release**: tag dedicati (es. `tps-core-v1.0.0`, `tps-plugin-<id>-v1.0.0`) e pacchetti firmati per gli altri Template, separati dai deploy del sito.
6. **Accessi**: Fotovoltaico Pro e IperNatura (`Trasys-it`) devono poter leggere `edomea/upakk` e proporre PR (repository pubblico: lettura già possibile; scrittura via fork o collaboratori, da decidere).
7. **Testo delle regole**: chiedere al curatore di TPS una v1.2 che recepisca la decisione, per non lasciare in contraddizione §5 e §14.
