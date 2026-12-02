# TPS Backup su Google Drive — configurazione (una volta sola)

Pannello: `https://www.upakk.com/backend/` → **Backup & Recovery**. Ogni operazione chiede password e codice Authenticator.

## 1. Chiave di ripristino
"Genera e scarica la chiave di ripristino" scarica `UPAKK-Produzione-Backup-Recovery.txt`.
Il server conserva solo la parte pubblica: **senza questo file i backup non si aprono**. Conservarlo offline, separato dalle credenziali Google.

## 2. App Google Cloud (gratuita)
1. https://console.cloud.google.com → nuovo progetto, es. "uPakk backup".
2. *API e servizi → Libreria* → abilitare **Google Drive API**.
3. *Schermata consenso OAuth* → tipo **Esterno**; nome app "uPakk backup"; email di assistenza; ambito `.../auth/drive.file` (non sensibile).
4. **Pubblicare l'app ("In produzione")**: in modalità test Google revoca l'accesso dopo 7 giorni e i backup si fermerebbero. Con il solo ambito `drive.file` non serve la verifica di Google.
5. *Credenziali → Crea credenziali → ID client OAuth* → tipo **Applicazione web** → URI di reindirizzamento autorizzato:
   `https://www.upakk.com/backend/backup/oauth-callback.php`
6. Copiare **Client ID** e **Client secret** nel pannello e salvare.

## 3. Collegamento
"Collega Google Drive" → link "Apri Google e autorizza" → scegliere l'account → consenso. Il pannello crea la cartella *uPakk backup - www.upakk.com* e vede solo i file che crea lui.

## Funzionamento
- **Quotidiano**: cron di cPanel alle 02:17 (ora del server), installato dal workflow *cPanel - portale www.upakk.com* (azione `setup`).
- **Prima di ogni aggiornamento**: il workflow *Pubblica sito vetrina* esegue il backup e **annulla la pubblicazione se il backup non riesce** (finché il backup non è configurato pubblica con un avviso).
- **Manuale**: "Backup ora" con il motivo, prima di ogni intervento tecnico.
- Ultime **7 copie per tipo** su Drive, ultime 2 in locale (`~/upakk-private/production/backups`, 0700).
- Verifica: l'impronta MD5 del file su Drive deve coincidere con l'originale, altrimenti il backup è segnato come fallito.
- Avviso email all'amministratore in caso di errore (usa la configurazione SMTP del Core).
- Contenuto: tabelle `twc_*` del Core, `config.php`, `app.key`, `smtp.enc`, `backup.enc`, iscritti newsletter (copia coerente SQLite) e relativa chiave.

## Limiti attuali
- Verifica e anteprima del contenuto con la chiave di ripristino: disponibili nel motore (`twcBackupVerify`, `twcRestoreInspect`); pagina dedicata nel pannello da aggiungere.
- Ripristino automatico del database: non ancora implementato; si esegue con assistenza tecnica.
- Archivi fino a 256 MB (invio in un'unica richiesta); oltre serve l'invio a blocchi.

## Credenziali dell'app dai segreti GitHub (siti TPS successivi)
Segreti `TPS_GDRIVE_CLIENT_ID` e `TPS_GDRIVE_CLIENT_SECRET` (environment `cpanel-upakk` o repository): il workflow *cPanel - portale* → `setup` li scrive in `~/upakk-private/production/tps-gdrive-client.json` (0600). Il pannello li usa se non ha credenziali proprie e non li salva mai in `backup.enc`; le credenziali inserite nel pannello hanno la precedenza. Resta da fare in ogni sito solo "Collega Google Drive".
