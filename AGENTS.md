# AGENTS.md — regole comuni per tutte le chat e tutti i provider AI che lavorano su UPAKK

Valide dal 02/12/2026 per decisione del titolare. Leggere prima di ogni intervento.

## 1. Regole TPS (vincolanti)

UPAKK è un Template del **Trasys Project Studio (TPS)**. Si applicano le direttive comuni in
[`docs/tps/TPS-CORE-SHARED-DEVELOPMENT-RULES.md`](docs/tps/TPS-CORE-SHARED-DEVELOPMENT-RULES.md) (v1.0, 02/12/2026). In sintesi:

- **Un solo TPS Core**: la copia del Core in `backend/` (derivata da Fotovoltaico Pro, "Trasys Web Core") non va sviluppata come variante permanente. Le correzioni comuni risalgono al repository ufficiale del Core e tornano qui con una release identificabile.
- **Tutto ciò che è riutilizzabile diventa plugin** con il contratto del Plugin Manager (`twc-plugin.json`, API `twc-plugin-api-1`); niente loader paralleli.
- **Prima di toccare il Core o un modulo condivisibile**: classificare la richiesta (Core / plugin esistente / nuovo plugin / personalizzazione locale), leggere stato Git e handover, lavorare su branch dedicato, documentare.
- **Dati, utenti, credenziali, contenuti e backup di UPAKK restano di UPAKK**: mai nei pacchetti condivisi né in altri Template.
- **Nessun merge, rilascio o deploy di codice non autorizzato**; budget aggiuntivo zero senza autorizzazione.
- **Test non eseguito = non verificato.** Non inventare risultati, commit o deploy.
- **Editor**: il TPS Editor Plugin è in progettazione (pilota Fotovoltaico Pro, poi UPAKK). Astro resta il renderer pubblico. Non creare un editor locale alternativo in UPAKK.
- Nomi esistenti (TWC, `twc-*`, percorsi, namespace) **non si rinominano** automaticamente.

## 2. Regole di lavoro UPAKK

- Il codice va sempre nel repository `edomea/upakk` (branch + PR), poi pubblicato; mai consegnato come file in chat.
- Due siti dallo stesso codice: `staging.upakk.com` (tutto, deploy automatico da `main`) e `www.upakk.com` (vetrina di divulgazione, workflow **Pubblica sito vetrina** con conferma `PUBBLICA`). Dettagli: [`docs/divulgazione.md`](docs/divulgazione.md).
- Lingue attive: italiano (sorgente), inglese, polacco. Ogni pagina pubblicata deve avere EN e PL (`src/content/translations/...`, pipeline [`docs/i18n.md`](docs/i18n.md)).
- Titolare del sito: **uPakk – Aloisio sas**, Via Togliatti 19, 88811 Cirò Marina (KR). Trasys S.r.l. solo come sviluppatore.

## 3. Pubblicazione autonoma dei contenuti (autorizzata dal titolare il 02/12/2026)

Claude è autorizzato a pubblicare **contenuti editoriali** su upakk.com in autonomia (merge della PR di contenuto + workflow Pubblica sito vetrina), con questo calendario, fino a nuove istruzioni:

| Giorno | Contenuto | Dove |
|---|---|---|
| Mercoledì | Articolo sulle tradizioni calabresi | `src/content/calabria/` con `sezione: tradizioni` |
| Venerdì | Nuova ricetta secondo i criteri uPakk | `src/content/ricette/` |
| Domenica | Articolo su un luogo da visitare in Calabria | `src/content/calabria/` con `sezione: luoghi` |

Criteri e procedura: [`docs/contenuti-programmati.md`](docs/contenuti-programmati.md). L'autorizzazione riguarda **solo i contenuti** (Markdown, traduzioni, voci foto): modifiche al codice, al Core o ai plugin seguono la sezione 1 e richiedono autorizzazione.

## 4. Handover

Stato del progetto, componenti e classificazione TPS: [`docs/HANDOVER.md`](docs/HANDOVER.md). Aggiornarlo a fine di ogni intervento rilevante (decisioni, file, commit, test eseguiti, rischi, attività residue).
