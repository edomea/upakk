# TPS CRM (Trasys CRM System, TCRM) 0.1.0

Plugin comune del TPS Core (Runtime 1.3). Progetto: [docs/tps/SOCIAL-ADS-CRM.md](../../../docs/tps/SOCIAL-ADS-CRM.md).

## Cosa fa
- **Contatti**: nome, email e telefono cifrati (libsodium, chiave derivata dalla chiave d'istanza); impronta HMAC di email e telefono per deduplicare e cercare. Lingua, paese, `store_id`, `seller_id`, UUID.
- **Consensi** per finalità (newsletter, WhatsApp, offerte, profilazione) con data, fonte e versione del testo; lo storico resta, vale l'ultima riga.
- **Lead**: fonte (Meta Lead Ads, TikTok, Click-to-WhatsApp, sito, newsletter, negozio…), campagna e UTM, fase (Nuovo → Contattato → Qualificato → Cliente / Perso), assegnatario. Idempotenti su `(fonte, external_id)`; stessa email o telefono = stesso contatto, e una nuova richiesta si aggiunge al lead aperto.
- **Cronologia** (note, chiamate, messaggi, fasi, consensi, compiti) con testi cifrati; **compiti** con scadenza.
- **Privacy**: registro delle consultazioni delle schede; cancellazione su richiesta (password + Authenticator); ogni notte i contatti mai diventati clienti e fermi oltre il periodo di conservazione (predefinito 365 giorni, da confermare con il consulente privacy) diventano anonimi. Nessuna categoria particolare di dati.

## Pannello operativo → CRM
Lead (filtri per fase, fonte, email/telefono esatti; recapiti mascherati), scheda del lead, + Nuovo lead, Compiti, Privacy e impostazioni.
Chi ha solo `crm.leads` (Commerciale) vede e lavora solo i lead assegnati a sé.

## Servizi per gli altri plugin
| Servizio | Firma |
|---|---|
| `crm.lead.upsert` | `fn(array $in): array{lead, contact, lead_id, created}` |
| `crm.consent.check` | `fn(string $emailOTelefono, string $finalità): bool` |
| `crm.stats` | `fn(): array` — solo conteggi, nessun dato personale |

## Tabelle
`twc_p_tps_crm_contacts|consents|leads|activities|tasks|access_log|settings` (nei backup del Core).

## Rimozione d'emergenza
Cancellare `backend/plugins/tps-crm/`: Core e altri plugin continuano a funzionare; i dati restano nel database.
