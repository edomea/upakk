# TPS CRM (Trasys CRM System, TCRM) 0.4.0

Plugin comune del TPS Core (Runtime 1.6). Progetto: [docs/tps/SOCIAL-ADS-CRM.md](../../../docs/tps/SOCIAL-ADS-CRM.md).

## Cosa fa
- **Contatti**: nome, email e telefono cifrati (libsodium, chiave derivata dalla chiave d'istanza); impronta HMAC di email e telefono per deduplicare e cercare. Lingua, paese, `store_id`, `seller_id`, UUID.
- **Consensi** per finalità (newsletter, WhatsApp, offerte, profilazione) con data, fonte e versione del testo; lo storico resta, vale l'ultima riga.
- **Lead**: fonte (Meta Lead Ads, TikTok, Click-to-WhatsApp, sito, newsletter, negozio…), campagna e UTM, fase (Nuovo → Contattato → Qualificato → Cliente / Perso), assegnatario. Idempotenti su `(fonte, external_id)`; stessa email o telefono = stesso contatto, e una nuova richiesta si aggiunge al lead aperto.
- **Cronologia** (note, chiamate, messaggi, fasi, consensi, compiti) con testi cifrati; **compiti** con scadenza.
- **Privacy**: registro delle consultazioni delle schede; cancellazione su richiesta (password + Authenticator); ogni notte i contatti mai diventati clienti e fermi oltre il periodo di conservazione (predefinito 365 giorni, da confermare con il consulente privacy) diventano anonimi. Nessuna categoria particolare di dati.

## Pannello operativo → CRM
- **Lead**: filtri per fase, fonte, etichetta, "solo fermi", azienda/P.IVA/email/telefono; recapiti mascherati; giorni nella fase, valore e chiusura prevista. In testa: valore in trattativa, previsione pesata, vinto, lead fermi.
- **Bacheca**: colonne per fase con valore e probabilità, schede trascinabili (bordo rosso = fermo).
- **Import / export**: CSV in entrata (crm.manage) e in uscita (crm.export, password + Authenticator e motivo).
- **Aziende**: elenco e scheda con referenti e lead; modifica e nuovi referenti.
- **+ Nuovo lead**: persona o azienda (fino a 3 referenti), fonte e dettaglio, fase iniziale, agente, appuntamento, consensi.
- **Appuntamenti**, **Compiti**.
- **Opzioni** (crm.manage): notifiche email di nuovi lead e cambi di fase a un indirizzo (SMTP del Core), email di prova, stato della coda.
- **Impostazioni** (crm.manage): fasi (con probabilità % e giorni massimi), fonti, settori; operatori e agenti (dal Core); conservazione; registro delle consultazioni.
Chi ha solo `crm.leads` (Commerciale, Agente) vede e lavora solo i lead di cui è agente o responsabile.

## Operatori e agenti
Anagrafica unica del **Core** (Utenti): ruoli Agente, Commerciale, Marketing, Amministratore operativo. Il CRM li legge con `$tps->staff()` (Runtime 1.4) e non ne censisce di propri.

## Servizi per gli altri plugin
| Servizio | Firma |
|---|---|
| `crm.lead.upsert` | `fn(array $in): array{lead, contact, lead_id, created}` |
| `crm.consent.check` | `fn(string $emailOTelefono, string $finalità): bool` |
| `crm.stats` | `fn(): array` — solo conteggi, nessun dato personale |

## Tabelle
`twc_p_tps_crm_contacts|consents|leads|activities|tasks|access_log|settings|companies|appointments|tags|outbox` (nei backup del Core).

## Rimozione d'emergenza
Cancellare `backend/plugins/tps-crm/`: Core e altri plugin continuano a funzionare; i dati restano nel database.
