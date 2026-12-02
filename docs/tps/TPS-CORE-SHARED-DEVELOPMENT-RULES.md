# TPS Core — Shared Development & Integration Rules

**Progetto:** Trasys Project Studio (TPS)  
**Versione documento:** 1.0  
**Data:** 2 dicembre 2026  
**Destinatari:** tutti i provider AI, sviluppatori e manutentori dei progetti TPS  
**Validità:** direttive comuni di sviluppo; le decisioni implementative ancora aperte sono esplicitamente indicate.

## 1. Mandato condiviso

TPS Core deve diventare un unico prodotto software, sviluppato in maniera collaborativa da tutti i provider AI coinvolti nei progetti Trasys e adottato in maniera comune da tutti i Template compatibili.

Le seguenti regole sono vincolanti per le attività future:

- Un'unica sorgente ufficiale del codice TPS Core.
- Tutti i plugin devono essere progettati e realizzati per integrarsi nel TPS Core.
- Ogni progetto contribuisce al miglioramento dei componenti comuni senza creare varianti permanenti del Core o dei plugin condivisi.
- Ogni installazione rimane autonoma, con database, utenti, credenziali, contenuti, configurazioni e backup propri.
- Le personalizzazioni del singolo progetto rimangono separate dal codice comune.
- Preservare il lavoro già svolto: consolidare, non ricostruire indiscriminatamente.

## 2. Architettura di riferimento

```text
Trasys Project Studio (TPS)
  ├── TPS Core — sorgente ufficiale, versioni e release
  ├── TPS Plugin Library — componenti riutilizzabili
  ├── TPS Plugin Registry — compatibilità e versioni
  └── Template indipendenti
       ├── Fotovoltaico Pro
       │    ├── TPS Core locale
       │    ├── Plugin compatibili
       │    ├── Frontend Astro
       │    └── Database e configurazione autonomi
       ├── UPAKK
       │    └── Stessa architettura, dati e configurazione propri
       └── IperNatura
            └── Stessa architettura, dati e configurazione propri
```

TPS Studio è la fabbrica e il centro di coordinamento dello sviluppo, non una dipendenza runtime obbligatoria dei siti installati. La condivisione riguarda il codice e le release, non i database dei clienti.

## 3. Responsabilità dei componenti

### TPS Core

Il Core è responsabile dei servizi tecnici condivisi: installazione, configurazione, autenticazione, MFA dell'Amministratore Tecnico secondo le policy vigenti, identità, sessioni, RBAC, gestione sicura dei segreti, Plugin Manager, audit, SMTP, backup e ripristino, staging, aggiornamenti e rollback.

Le funzionalità operative e specifiche di settore non devono essere incorporate nel Core se possono essere realizzate mediante plugin. Non duplicare autenticazione o servizi comuni nei plugin.

### TPS Plugin

Ogni plugin è un componente versionato, riutilizzabile e integrabile con le interfacce ufficiali del Core. Non deve dipendere dal dominio, dal database o dalle credenziali di un progetto particolare.

### Template e frontend

Il Template assembla Core, plugin, configurazione, contenuti, design system e frontend. Astro è il frontend di riferimento per i progetti web attuali. Le personalizzazioni grafiche, i testi, i cataloghi e le regole commerciali specifiche rimangono nel rispettivo progetto.

## 4. Situazione di partenza e recupero del codice

| Progetto | Repository noto | Situazione da consolidare |
|---|---|---|
| Project Studio | `Trasys-it/twc-project-studio` | Manuale architetturale, registro Template, specifiche della fabbrica |
| Fotovoltaico Pro | `Trasys-it/fotovoltaico-pro` | Core e backend operativo integrati, Plugin Manager, prototipo editoriale, FCC |
| UPAKK | `edomea/upakk` | Core derivato da Fotovoltaico Pro e parametrizzato; shop, catalogo, configuratore e social |
| IperNatura | `Trasys-it/template-ipernatura` | Progetto Core-first, integrazione Astro e installer; wishlist dei plugin |
| VenVia Core | `Trasys-it/venvia-core` | Ecosistema gestionale da valutare per eventuali componenti tecnici condivisibili, senza assimilare automaticamente il dominio ERP al TPS Core |
| Template ufficiale precedente | `Trasys-it/twc-template` | Riferimento da inventariare |

I nomi precedenti TWC, VenVia Project Studio e gli identificativi tecnici esistenti possono ancora comparire nei repository. La nomenclatura di destinazione è TPS. Non rinominare o migrare automaticamente URL, repository, namespace, identificativi di sicurezza o configurazioni.

Prima di modificare il Core:

1. Identificare i commit effettivi utilizzati dai progetti.
2. Inventariare codice, dipendenze, schemi dati, configurazioni e differenze.
3. Confrontare le implementazioni, recuperando le soluzioni migliori senza perdere funzionalità o protezioni di sicurezza.
4. Separare le componenti tecniche comuni dalle funzioni di business e dalle personalizzazioni.
5. Definire la baseline comune e documentare le incompatibilità e le migrazioni necessarie.
6. Verificare backup, ripristino e conservazione delle identità prima di sostituire installazioni esistenti.

Non presumere che la presenza del codice nel repository equivalga a una funzionalità collaudata o installata.

## 5. Organizzazione GitHub e sorgente ufficiale

L'organizzazione di riferimento proposta è `Trasys-it`.

| Repository di destinazione proposto | Responsabilità |
|---|---|
| `tps-studio` | Coordinamento dei progetti e dei provider AI |
| `tps-core` | Unica sorgente ufficiale del Core |
| `tps-plugin-registry` | Registro release, dipendenze e compatibilità |
| `tps-plugin-<id>` | Sorgente indipendente del singolo plugin |

Questi nomi sono proposte da confermare e non attestano l'esistenza dei repository. Verificare prima se esiste già una sorgente ufficiale equivalente, evitando duplicati. Conservare repository e storico Git esistenti. Non trasferire, rinominare, cancellare o creare repository pubblici/privati senza le autorizzazioni appropriate.

I Template possono contenere copie distribuite dei componenti per esigenze di installazione, ma non devono trattarle come sorgenti indipendenti da sviluppare. Una correzione comune deve risalire al repository ufficiale e tornare nei Template mediante una release identificabile. Sono vietate modifiche permanenti alle copie locali non riconciliate con la sorgente ufficiale.

## 6. Workflow collaborativo per tutti i provider AI

Quando un provider individua una nuova necessità durante lo sviluppo di un Template:

1. Classificare la richiesta: Core, plugin esistente, nuovo plugin o personalizzazione locale.
2. Consultare lo stato Git e la documentazione della sorgente ufficiale prima di intervenire.
3. Per una funzionalità comune, aprire un branch dedicato nel repository del componente ufficiale, non sviluppare una variante del Core nel Template.
4. Implementare la modifica con test, documentazione, migrazioni e compatibilità dichiarata.
5. Aprire una Pull Request e sottoporla a revisione e ai controlli richiesti dal progetto.
6. Collaudare su staging e verificare la riusabilità su almeno un secondo Template compatibile prima della promozione nella libreria condivisa.
7. Preparare una release versionata, firmata e documentata secondo il contratto Core.
8. I Template interessati adottano la nuova release mediante il processo di aggiornamento approvato dall'Amministratore Tecnico locale.

Se il repository ufficiale non è disponibile o il contratto comune non è ancora definito, documentare la necessità e conservare la modifica in un branch di lavoro isolato, senza presentarla come standard definitivo. Segnalare il blocco all'operatore.

### Coordinamento multi-provider

- GitHub costituisce il riferimento comune per il codice, le specifiche, lo stato e lo storico delle modifiche.
- Ogni provider deve leggere le direttive condivise e gli handover prima di intervenire.
- Non sovrascrivere il lavoro di altri provider; verificare il branch e il commit di partenza e rilevare conflitti prima delle scritture.
- Non modificare la stessa componente contemporaneamente senza coordinamento.
- Registrare decisioni, file modificati, commit, test effettivamente eseguiti, rischi e attività residue.
- Nessun merge, rilascio o deploy del codice non autorizzato.
- Budget aggiuntivo predefinito pari a zero; richiedere autorizzazione prima di operazioni a pagamento. Non presumere che un abbonamento AI includa il consumo API.

## 7. Contratto comune dei plugin

Tutti i plugin devono rispettare il contratto di integrazione del TPS Core, da verificare e consolidare sul codice effettivo.

Requisiti minimi:

- ID univoco, nome ufficiale, versione semantica, API supportata, compatibilità Core, dipendenze ed entrypoint.
- Manifest conforme al Plugin Manager ufficiale.
- Dichiarazione delle capacità e dei permessi richiesti; verifiche RBAC e proprietà dei dati lato server.
- Installazione, attivazione, disattivazione, aggiornamento e disinstallazione governati dal Core.
- Pacchetto verificabile tramite checksum e firma digitale; codice installato in area privata secondo il contratto di sicurezza.
- Migrazioni versionate, ripetibili in sicurezza e non distruttive per default.
- Configurazione per installazione, separata dal codice; nessun segreto o dato reale nei pacchetti condivisi.
- Riutilizzo dei servizi Core mediante interfacce documentate.
- Test unitari e di integrazione, changelog, documentazione e rollback.
- Disattivazione e disinstallazione non devono cancellare automaticamente i dati dell'utente.

### Compatibilità con il sistema esistente

Il Plugin Manager verificato in Fotovoltaico Pro riconosce attualmente `twc-plugin.json`, API `twc-plugin-api-1`, entrypoint PHP sotto `src/` e capacità dichiarate. Verifica pacchetti firmati e li installa in stato inattivo. L'attivazione e l'esecuzione effettiva dei plugin devono ancora essere completate e collaudate.

Non aggirare il Plugin Manager tramite un loader parallelo. Non dichiarare operative API, hook, dipendenze o interfacce ancora da implementare. L'evoluzione dello standard deve preservare la compatibilità oppure fornire una migrazione esplicita.

## 8. Inventario iniziale dei plugin candidati

I nomi, ad eccezione di TPS Editor Plugin, sono proposte organizzative. Le righe seguenti identificano funzionalità presenti o pianificate, non release già certificate.

| Componente | Origine | Stato indicativo |
|---|---|---|
| TPS Backend Plugin | Fotovoltaico Pro / UPAKK | Backend operativo presente, estrazione da completare |
| **TPS Editor Plugin** | Fotovoltaico Pro | Prototipo pagine; architettura plugin e Astro da implementare |
| TPS E-commerce Plugin | UPAKK | MVP shop, carrello e ordini |
| TPS Product Plugin | UPAKK | Anagrafica, ricette, lotti e scadenze |
| TPS Product Configurator Plugin | UPAKK | Composizione, volume, peso e capienza |
| TPS Payment Plugin | UPAKK | Integrazione PayPal presente nel codice |
| TPS Social Plugin | UPAKK | Studio campagne e connettore dry-run; pubblicazione API non operativa |
| TPS Shipping Plugin | UPAKK | Punti di ritiro e logica di spedizione parziali |
| TPS FCC Plugin | Fotovoltaico Pro | Simulatore commerciale FCC 0.3.20 sul branch dedicato |
| TPS SEO Plugin | IperNatura / altri | Pianificato |
| TPS Analytics Plugin | UPAKK / altri | Pianificato |
| TPS Warehouse Plugin | IperNatura / altri | Architettura da definire |

CMS Bridge e PrestaShop Bridge figurano inoltre nella wishlist di IperNatura; valutarne il perimetro e l'eventuale sovrapposizione con Editor ed E-commerce. Non creare automaticamente ulteriori plugin per ogni singola funzione: definire confini e dipendenze coerenti.

Nessuna release ufficiale firmata e collaudata su più Template è stata verificata per questi componenti al momento della redazione.

## 9. Primo caso applicativo: TPS Editor Plugin

Il nome ufficiale è **TPS Editor Plugin**. Il progetto pilota è Fotovoltaico Pro, seguito da UPAKK per la verifica di portabilità.

Branch di lavoro esistente: `Trasys-it/fotovoltaico-pro`, `feature/fvp-phase3-pages-editor`.

Documento di riferimento: `docs/FVP-PHASE3-PAGES.md` nel medesimo branch; PR #56.

Direttive:

- Integrare l'editor con TPS Core, riutilizzando account, RBAC e servizi condivisi.
- L'Editor può pubblicare autonomamente i propri contenuti, senza approvazione preventiva dell'Amministratore Operativo. Non estendere implicitamente questa regola alle autorizzazioni di pubblicazione del codice o di distribuzione sui social.
- Gestire pagine, post, anteprima, media, SEO e pubblicazione. Predisporre contenuti strutturati e blocchi per titoli, paragrafi, immagini, colonne, elenchi, tabelle, pulsanti e collegamenti.
- Astro deve rimanere il renderer pubblico; non introdurre un secondo frontend PHP come soluzione definitiva.
- Migrare la pagina Configuratore e gli otto approfondimenti di Fotovoltaico Pro; preservare contenuti, grafica, attribuzione, URL e collegamenti.
- Verificare che l'editor rappresenti tutte le strutture delle pagine esistenti; se necessario estendere i blocchi dell'editor anziché impoverire le pagine.
- FCC rimane un modulo applicativo separato. La pagina editoriale `/configuratore/` collega a `/fcc/`.
- Il contenuto introduttivo Configuratore è disponibile nel branch `feature/fcc-commercial-v01`, commit `2990f2c3231e6031944cde4c54aaf4a2a92d52e8`. Le modifiche homepage sono nel commit `98d71c84c82c143dce01f63334e4874d46448129`.
- La pubblicazione editoriale non deve richiedere commit Git manuali. Astro attualmente usa build statica: verificare la fattibilità di rendering on demand o rigenerazione automatica controllata, compatibile con l'hosting e senza spese extra non autorizzate.
- Non considerare già realizzati l'editor a blocchi, l'integrazione runtime del plugin o la migrazione delle pagine. Il prototipo esistente richiede anche la correzione dei permessi di pubblicazione.

## 10. Manifest dei Template e distribuzione

Ogni Template dovrà dichiarare le versioni effettivamente utilizzate, ad esempio in `tps-project.json`. Schema e identificativi definitivi da concordare con il Core.

Esempio puramente illustrativo:

```json
{
  "project": "upakk",
  "core": "1.0.0",
  "frontend": "astro",
  "plugins": {
    "tps-backend": "1.0.0",
    "tps-editor": "1.0.0",
    "tps-ecommerce": "1.0.0",
    "tps-product": "1.0.0"
  }
}
```

Le versioni riportate non sono versioni attualmente installate. Il manifest non deve contenere credenziali. Il registro deve distinguere versione richiesta, disponibile, installata e verificata per ciascun ambiente, con compatibilità, dipendenze e provenienza della release. Preferire versioni riproducibili e checksum verificabili.

TPS Studio pubblica o segnala gli aggiornamenti; l'Amministratore Tecnico di ogni Template autorizza l'installazione locale. Nessun aggiornamento forzato o silenzioso.

## 11. Roadmap di consolidamento

1. Inventario e confronto del codice dei Core nei diversi progetti.
2. Identificazione della sorgente ufficiale TPS Core e congelamento delle nuove varianti permanenti.
3. Consolidamento delle funzionalità comuni e separazione delle personalizzazioni.
4. Definizione e implementazione del contratto plugin e dei servizi condivisi mancanti.
5. Prima release comune TPS Core 1.0 da collaudare, senza dichiararla pronta prima dei test.
6. TPS Editor Plugin come prova di integrazione, prima su Fotovoltaico Pro e poi su UPAKK.
7. Migrazione progressiva e reversibile delle installazioni Fotovoltaico Pro, UPAKK e IperNatura; ordine definitivo subordinato alle dipendenze e ai rischi.
8. Estrazione e promozione nella libreria degli altri plugin, dopo collaudo.
9. Aggiornamento del registro e degli handover di tutti i Template.

Lo sviluppo dei singoli progetti può continuare, purché le nuove funzionalità comuni seguano il percorso di consolidamento. Non bloccare modifiche puramente locali e non sostituire sistemi funzionanti con prototipi non verificati.

## 12. Criteri di accettazione e sicurezza

Una release comune è promuovibile quando risultano verificati:

- build e test pertinenti; compatibilità con Core e dipendenze dichiarate;
- installazione, attivazione, aggiornamento e rollback;
- autorizzazioni, isolamento dati, gestione dei segreti, sessioni, CSRF e sanitizzazione;
- migrazioni senza perdita di dati o identità, backup e ripristino in ambiente isolato;
- funzionamento su almeno due Template compatibili per i plugin destinati alla libreria condivisa;
- autonomia del Template con TPS Studio offline;
- documentazione, firma, versione e autorizzazione al rilascio.

Test non eseguito significa non verificato. Non inventare risultati, commit o deployment. Nessun dato personale, segreto, chiave privata, backup reale o credenziale deve essere trasferito tra Template o pubblicato nei repository.

## 13. Istruzioni operative per il provider destinatario

Tratta questo documento come direttiva comune di progetto. Prima del prossimo intervento:

1. Leggi il codice e la documentazione attuale del tuo progetto.
2. Identifica le copie del Core e i moduli candidati a diventare plugin TPS.
3. Classifica ogni componente come Core, plugin condivisibile o personalizzazione del Template.
4. Documenta differenze, commit di riferimento, dipendenze, funzionalità già implementate e test realmente eseguiti.
5. Segnala quali miglioramenti possono essere recuperati nel Core comune e quali moduli possono essere estratti in plugin.
6. Proponi una migrazione non distruttiva con passi, rischi e criteri di verifica.
7. Non avviare trasferimenti, rinomine, sostituzioni di Core, merge, deploy o spese aggiuntive senza autorizzazione.
8. Mantieni un handover Markdown aggiornato nel repository e usa un `AGENTS.md` comune, o un riferimento versionato equivalente, per rendere queste regole disponibili a tutti i provider.

Il primo output richiesto al provider è un inventario verificabile e un piano di allineamento del proprio progetto al TPS Core unico. Distinguere chiaramente fatti verificati, proposte e attività ancora da svolgere.

## 14. Riferimenti GitHub

- Manuale architetturale esistente: https://github.com/Trasys-it/twc-project-studio/blob/main/docs/TWC-PROJECT-STUDIO-MANUALE-ARCHITETTURA-v1.md
- Piano di riassemblaggio FVP: https://github.com/Trasys-it/twc-project-studio/blob/main/docs/FVP-REASSEMBLY-PLAN.md
- Wishlist IperNatura: https://github.com/Trasys-it/twc-project-studio/blob/main/templates/ipernatura/wishlist.json
- Architettura UPAKK: https://github.com/edomea/upakk/blob/main/docs/architettura.md
- Specifica TPS Editor Plugin: https://github.com/Trasys-it/fotovoltaico-pro/blob/feature/fvp-phase3-pages-editor/docs/FVP-PHASE3-PAGES.md

---

**Principio finale: un solo TPS Core, una libreria di plugin interoperabili, più provider che contribuiscono alle sorgenti comuni e Template autonomi che adottano release compatibili e autorizzate.**
