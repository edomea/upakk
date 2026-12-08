# Changelog — TPS CRM

## 0.1.0 — 08/12/2026
- Prima versione (fase C1 di Trasys Radar): contatti cifrati e deduplicati, consensi con storico, lead idempotenti, pipeline, cronologia, compiti, visibilità per ruolo, cancellazione su richiesta, conservazione automatica, registro delle consultazioni.
- Servizi `crm.lead.upsert`, `crm.consent.check`, `crm.stats`. Richiede il Runtime 1.3 (capacità `secrets`, reauth nelle azioni operative, sezione `crm`).
