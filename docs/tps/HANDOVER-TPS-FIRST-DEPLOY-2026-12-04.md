# HANDOVER — TPS Core: First Deploy & Production Release

> Copia dei requisiti ricevuti dal titolare il 04/12/2026; implementazione in [RELEASE.md](RELEASE.md).

**Data:** 4 dicembre 2026  
**Progetto richiedente:** Fotovoltaico Pro  
**Developer Master:** uPakk — `edomea/upakk`  
**Destinazione:** TPS Core ufficiale  
**Stato:** Proposta funzionale da approvare e implementare nel master

## 1. Obiettivo

Realizzare una funzionalità nativa del TPS Core che permetta all'amministratore tecnico di autorizzare, direttamente dal pannello di amministrazione, la prima installazione di un sito in produzione e le successive pubblicazioni software.

L'operazione deve avvenire attraverso GitHub Actions e le API HTTPS di cPanel, senza richiedere all'amministratore di accedere manualmente a GitHub, utilizzare FTP o trasferire file.

La funzionalità deve essere comune a tutti i siti TPS e non contenere riferimenti specifici a uPakk o Fotovoltaico Pro.

## 2. Principi architetturali

- uPakk rimane il Developer Master del TPS Core.
- GitHub rappresenta la sorgente ufficiale del codice software.
- TPS Core gestisce autorizzazione, configurazione, avvio e monitoraggio della pubblicazione.
- GitHub Actions esegue build, test e deploy.
- cPanel riceve e installa i file attraverso API HTTPS.
- Staging e produzione devono essere ambienti indipendenti.
- Nessun costo aggiuntivo è autorizzato per servizi esterni.

## 3. Interfaccia amministrativa

Nel pannello dell'Amministratore Tecnico, all'interno della sezione Staging/Produzione, introdurre le seguenti funzionalità:

### Prima installazione

Pulsante: **Installa sito in produzione**

Disponibile quando l'ambiente di produzione non è ancora inizializzato.

### Aggiornamenti successivi

Pulsante: **Pubblica aggiornamento in produzione**

Disponibile quando esiste già un'installazione TPS in produzione.

### Migrazione editoriale

Mantenere la funzionalità già sviluppata: **Migra contenuti in produzione**.

La pubblicazione software e la migrazione editoriale devono rimanere operazioni distinte.

## 4. Configurazione per progetto

Prevedere una configurazione parametrica contenente:

- Repository GitHub.
- Branch di sviluppo.
- Branch di produzione.
- Workflow autorizzato alla pubblicazione.
- Dominio staging.
- Dominio produzione.
- Document root staging.
- Document root produzione.
- Percorsi delle directory private.
- Configurazione database per ambiente.
- Riferimenti alle credenziali GitHub e cPanel.
- Stato dell'installazione in produzione.

Le credenziali e i token devono essere conservati esclusivamente in aree protette e nei GitHub Secrets, secondo le regole del TPS Core.

## 5. Flusso First Deploy

1. L'amministratore tecnico seleziona la prima installazione in produzione.
2. Il Core identifica il commit collaudato sullo staging.
3. Viene eseguito il preflight della configurazione.
4. Il pannello mostra origine, destinazione, versione e operazioni previste.
5. L'amministratore conferma tramite password e Authenticator.
6. Il Core avvia il workflow GitHub Actions autorizzato.
7. GitHub verifica la versione, esegue i test e compila il sito per l'ambiente di produzione.
8. Viene creato un backup preventivo dell'eventuale sito esistente.
9. GitHub trasferisce e installa il software attraverso le API cPanel.
10. Viene inizializzato il Core di produzione.
11. Vengono configurati o inizializzati database, directory private e servizi necessari.
12. Vengono importati i contenuti iniziali e i relativi media attraverso una procedura controllata.
13. Vengono eseguiti i controlli funzionali finali.
14. Il risultato viene registrato nel Core e mostrato all'amministratore.

L'indicizzazione del sito deve essere abilitata soltanto dopo il completamento positivo dei controlli previsti.

## 6. Flusso aggiornamento software

Per le installazioni già operative:

- Identificare la versione attualmente pubblicata.
- Mostrare la versione candidata e le modifiche previste.
- Verificare che il commit sia stato collaudato.
- Richiedere autorizzazione dell'amministratore tecnico.
- Eseguire backup, build e deploy.
- Applicare eventuali migrazioni database versionate.
- Preservare configurazioni, contenuti, media e account.
- Verificare il funzionamento dell'installazione.
- Registrare la nuova versione pubblicata.

Non deve essere necessario reinstallare l'intero ambiente di produzione a ogni aggiornamento.

## 7. Separazione degli ambienti

Staging e produzione devono disporre di:

- Database distinti.
- Credenziali database distinte.
- Chiavi crittografiche distinte.
- Directory private distinte.
- Sessioni indipendenti.
- Configurazioni SMTP per ambiente.
- Configurazioni TPS Security per ambiente.

Il database di staging non deve essere copiato integralmente in produzione.

Non trasferire automaticamente sessioni, credenziali, segreti, account di collaudo o dati temporanei.

La migrazione dei contenuti deve utilizzare il sistema Staging → Live del TPS Core, mantenendo separata l'eventuale procedura di importazione iniziale.

## 8. Sicurezza

La funzionalità deve prevedere:

- Accesso riservato all'Amministratore Tecnico.
- Permesso RBAC dedicato.
- Protezione CSRF.
- Conferma tramite password e TOTP.
- Autorizzazione riferita a uno specifico commit e ambiente.
- Workflow e destinazioni preventivamente autorizzati.
- Token con privilegi minimi indispensabili.
- Protezione da pubblicazioni simultanee.
- Registrazione delle operazioni nel Security Audit Log.
- Nessuna esposizione di credenziali nei log.
- Verifica rigorosa della document root di destinazione.

Valutare GitHub Environments come ulteriore protezione dell'ambiente production, mantenendo compatibilità con il piano GitHub utilizzato.

## 9. Backup e rollback

Prima di qualsiasi installazione o aggiornamento:

- Backup dei file esistenti.
- Backup del database interessato da eventuali migrazioni.
- Verifica della disponibilità del backup.
- Registrazione della versione precedente.

In caso di errore prevedere il ripristino automatico dei file, quando tecnicamente possibile.

Le migrazioni database devono avere una strategia di ripristino compatibile con la conservazione dei dati creati successivamente al backup.

Non dichiarare riuscita una pubblicazione prima del completamento dei controlli finali.

## 10. Monitoraggio dal TPS Core

Il pannello deve mostrare:

- Versione installata.
- Versione disponibile.
- Commit GitHub.
- Data dell'ultima pubblicazione.
- Utente che ha autorizzato l'operazione.
- Identificativo del workflow.
- Collegamento al workflow GitHub.
- Stato della pubblicazione.
- Eventuali errori.
- Esito del rollback.

Stati previsti:

- Da configurare.
- Pronto.
- Autorizzato.
- In compilazione.
- In pubblicazione.
- In verifica.
- Pubblicato.
- Errore.
- Ripristinato.

## 11. Compatibilità con TPS Theme ed Editor

Il TPS Theme deve rimanere il livello di presentazione del sito, personalizzabile indipendentemente dai contenuti.

La pubblicazione software non deve cancellare o sovrascrivere i contenuti modificati attraverso il TPS Editor.

Il sistema deve preservare:

- Post e pagine.
- Libreria media.
- Revisioni editoriali.
- Configurazioni SEO.
- Personalizzazioni grafiche.
- Configurazioni dei plugin.
- Account operativi.

## 12. Primo caso applicativo: Fotovoltaico Pro

**Repository:** `Trasys-it/fotovoltaico-pro`

Domini di staging e produzione: nel repository del progetto (qui omessi, per la regola del master sui riferimenti ai siti derivati).

Componenti:

- TPS Core.
- TPS Theme personalizzato.
- TPS Editor integrato con Decap CMS.
- TPS Security.
- FCC — Configuratore commerciale fotovoltaico.

Fotovoltaico Pro dovrà adottare la funzionalità direttamente dal master uPakk, senza svilupparne una variante autonoma.

## 13. Richiesta al Developer Master

Si richiede al Developer Master uPakk di:

1. Verificare l'architettura proposta rispetto all'ultima versione del TPS Core.
2. Riutilizzare i componenti di deploy, backup, sicurezza e migrazione già disponibili.
3. Definire il contratto di configurazione comune.
4. Implementare la funzionalità nel Core ufficiale.
5. Verificare la fattibilità della comunicazione Core → GitHub Actions → cPanel.
6. Predisporre la documentazione di installazione e adozione.
7. Collaudare prima installazione, aggiornamento e gestione degli errori.
8. Comunicare ai progetti derivati versione, commit e istruzioni di aggiornamento.

Prima dello sviluppo, verificare sempre l'ultimo commit disponibile del master.

## 14. Criterio di accettazione finale

L'amministratore tecnico, dopo aver collaudato il sito sullo staging, deve poter autorizzare la prima installazione o un successivo aggiornamento in produzione direttamente dal pannello TPS, senza dover intervenire manualmente su GitHub o cPanel durante la normale procedura di pubblicazione.

**Principio guida: un unico TPS Core, un unico sistema di pubblicazione, molteplici siti indipendenti.**

---

**Nota:** TPS First Deploy & Production Release è una denominazione provvisoria. La scelta definitiva del nome e dell'architettura implementativa spetta al master uPakk. Questo handover definisce i requisiti della funzionalità comune e non autorizza una pubblicazione reale.
