# Handover UPAKK

Ultimo aggiornamento: 02/12/2026. Regole: [AGENTS.md](../AGENTS.md) e [TPS Core Shared Rules](tps/TPS-CORE-SHARED-DEVELOPMENT-RULES.md).

## Stato

| Ambiente | URL | Come si aggiorna | Stato |
|---|---|---|---|
| Staging (tutto) | https://staging.upakk.com | automatico da `main` | attivo |
| Vetrina (divulgazione) | https://www.upakk.com | workflow "Pubblica sito vetrina" (`PUBBLICA`) | online dal 02/12/2026 |

upakk.com e upakk.it reindirizzano a www.upakk.com.

## Classificazione TPS preliminare (da verificare)

Classificazione fatta dai nomi dei file e dalla documentazione, **senza confronto riga per riga con il Core di Fotovoltaico Pro**: è il primo passo dell'inventario richiesto dalle regole TPS (§13), non un risultato verificato.

| Componente | Percorso | Classe proposta |
|---|---|---|
| Accessi, MFA, sessioni, RBAC, staff, recupero account | `backend/*auth*`, `rbac-core.php`, `staff-*.php`, `account-*.php`, `activation-*.php` | **TPS Core** (copia derivata da Fotovoltaico Pro) |
| Backup e ripristino | `backend/backup-*.php` | **TPS Core** |
| SMTP | `backend/smtp-core.php` | **TPS Core** |
| Plugin Manager | `backend/plugin-manager.php` | **TPS Core** |
| Configurazione installazione | `backend/site.php`, `site-config.php` | Core (contratto) + valori locali UPAKK |
| Shop, carrello, ordini, PayPal | `backend/shop`, `backend/commerce` | candidati **TPS E-commerce / Payment Plugin** |
| Anagrafica prodotti, lotti, scadenze, ricette | `backend/catalog` | candidato **TPS Product Plugin** |
| Configuratore del pacco | `backend/commerce` (calcoli volume/peso) | candidato **TPS Product Configurator Plugin** |
| Punti di ritiro InPost | `backend/pudo` | candidato **TPS Shipping Plugin** |
| Social Studio | `backend/social`, `src/social` | candidato **TPS Social Plugin** |
| Newsletter con doppio consenso | `public/api/newsletter.php`, `scripts/newsletter-digest.mjs` | personalizzazione locale oggi; candidato plugin (es. TPS Newsletter) da valutare con il Core (SMTP, RBAC) |
| Frontend Astro, contenuti, brand, ricette, portale Calabria | `src/` | **personalizzazione del Template** |

Attività residue TPS: confronto commit per commit con `Trasys-it/fotovoltaico-pro`, elenco delle differenze, proposta di migrazione non distruttiva. Nessuna modifica al Core fino ad allora.

## Contenuti

- Ricette: 13 (`src/content/ricette`), dispensa: 14 schede, portale Calabria: 7 articoli in 5 sezioni (tradizioni, luoghi, storia, calabresi nel mondo, vivere in Calabria).
- Calendario editoriale autorizzato: mercoledì tradizioni, venerdì ricetta, domenica luoghi ([procedura](contenuti-programmati.md)).

### Contenuti pubblicati in automatico

| Data | Tipo | Slug | PR |
|---|---|---|---|

## Newsletter

Doppio consenso, dati in `~/upakk-private/www/newsletter.sqlite`, invio con il workflow "Newsletter - invia le novità" (PROVA / INVIA; automatico il venerdì solo con la variabile `NEWSLETTER_AUTO=si`). Da attivare: SPF/DKIM per upakk.com in cPanel.

## Da fare (titolare)

- Partita IVA del titolare (variabile `PUBLIC_OWNER_VAT`) e ragione sociale esatta.
- Numero WhatsApp e link social (variabili `PUBLIC_WHATSAPP`, `PUBLIC_*_URL`).
- Secret `ANTHROPIC_API_KEY` per le traduzioni automatiche.
- Search Console per www.upakk.com.
