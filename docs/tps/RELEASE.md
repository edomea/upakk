# TPS Release — pubblicazione in produzione dal pannello

Funzione comune del TPS Core (requisiti: [HANDOVER-TPS-FIRST-DEPLOY-2026-12-04.md](HANDOVER-TPS-FIRST-DEPLOY-2026-12-04.md), da Fotovoltaico Pro). Prima versione del 04/12/2026 nel master uPakk.

## Cosa fa
L'Amministratore Tecnico, dopo aver collaudato una versione sullo **staging**, la pubblica in produzione dal pannello tecnico dello staging, sezione **Pubblicazione**, senza entrare in GitHub o cPanel.

- **Aggiornamento**: backup della produzione (TPS Backup), build, controlli (SEO, nessuna pagina persa, HTML), deploy via API cPanel, migrazioni del database (idempotenti, eseguite dal Core), verifica finale. Contenuti, media, revisioni, SEO, account e impostazioni di produzione restano com'erano: il deploy non tocca database, cartella privata, `/media/` e `.htaccess` della radice.
- **Prima installazione**: percorso previsto (ambiente, Core, verifica, indicizzazione solo dopo i controlli). **Non ancora abilitato**: va collaudato su un dominio di prova (vedi "Prossimi passi").
- **Contenuti**: non fanno parte della pubblicazione del software. Passano da "Pubblica su www" (migrazione Staging → Live, [EDITOR.md](EDITOR.md)).

## Come si usa
1. Una volta: crea su GitHub un token *fine-grained* (Settings → Developer settings → Fine-grained tokens) con **Repository access: Only select repositories** → il repository del sito, permessi **Actions: Read and write** e **Contents: Read-only**, scadenza a scelta. Incollalo nel pannello tecnico dello staging → Pubblicazione → *Collegamento con GitHub*. Si salva cifrato e non viene più mostrato.
2. Pubblica e collauda lo staging come sempre.
3. Pannello tecnico dello staging → **Pubblicazione**: si vedono versione in produzione, versione collaudata sullo staging e le modifiche fra le due. Spunta "Ho collaudato questa versione", inserisci password e codice Authenticator, premi **Pubblica aggiornamento in produzione**.
4. Lo stato si aggiorna nella pagina: Autorizzato → In compilazione → In pubblicazione → In verifica → **Pubblicato** (oppure Errore, con il passo non riuscito e il link al workflow).

## Regole di sicurezza
- Solo Amministratore Tecnico (permesso `updates.manage`), protezione CSRF, password + Authenticator per l'avvio, registro di sicurezza (`release_start_*`, `release_token_*`).
- Si pubblica solo il commit che è **l'ultimo del branch** e che **gira sullo staging** (`version.txt`): il pannello lo controlla prima, il workflow lo ricontrolla (`Controllo`). Se il branch va avanti fra il controllo e l'avvio, il workflow si ferma.
- Una pubblicazione alla volta (pannello e `concurrency` del workflow).
- Token GitHub con privilegi minimi, cifrato con la chiave d'istanza dello staging; il Core non conosce credenziali cPanel: stanno nei GitHub Secrets dell'ambiente protetto del progetto.
- Il Core dello staging non scrive mai sulla produzione: avvia il workflow e ne legge lo stato.

## Configurazione per progetto (`backend/site.php`)
```php
'release' => ['repository' => 'owner/repo', 'branch' => 'main', 'workflow' => 'tps-release.yml'],
'environments' => [
  'staging' => ['host' => 'staging.esempio.it', ...],
  'production' => ['host' => 'www.esempio.it', ...],
],
```
Il workflow comune `.github/workflows/tps-release.yml` legge da qui branch e domini; il job **Pubblicazione** chiama il workflow di deploy del progetto (`workflow_call`, input `conferma: PUBBLICA`). Per uPakk è `deploy-vetrina.yml`.

### Adozione in un progetto derivato (es. Fotovoltaico Pro)
1. Aggiornare il Core dal master (`backend/release/`, sezione "Pubblicazione" del pannello, permesso `updates.manage`).
2. Aggiungere `release` in `backend/site.php`.
3. Copiare `.github/workflows/tps-release.yml` e far puntare il job `pubblicazione` al workflow di deploy del progetto; a quel workflow aggiungere il trigger `workflow_call` con l'input `conferma` e usare `inputs.conferma` nelle condizioni.
4. Il deploy deve scrivere `version.txt` con il commit, in staging e in produzione.
5. Creare il token e incollarlo nel pannello dello staging.

## File
| Parte | File |
|---|---|
| Logica (token, GitHub, controllo, avvio, stato, storico) | `backend/release/release-core.php` (`TpsRelease`) |
| Pannello (sezione `updates`) | `backend/release/release-http.php`, `backend/index.php`, `backend/dashboard-view.php`, `backend/rbac-core.php` |
| Workflow comune | `.github/workflows/tps-release.yml` |
| Dati (staging) | `<privato>/release/github-token.enc`, `state.json`, `history.json` |
| Prove | `tests/release.php` |

## Prossimi passi
1. **Prima installazione** su un dominio di prova: database e utente via UAPI, cartella privata, `config.php` e `app.key`, solo l'Amministratore Tecnico con link di attivazione (nessun account dello staging), deploy, verifica, poi indicizzazione.
2. **Ripristino automatico dei file** se la verifica fallisce: copia della radice prima del deploy e ritorno alla copia (job `Ripristino`, stato "Ripristinato" già previsto dal pannello). Oggi c'è il backup completo prima di ogni aggiornamento (TPS Backup), da ripristinare a mano.
3. Adozione in Fotovoltaico Pro con il suo workflow di deploy.
