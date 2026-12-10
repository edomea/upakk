# Changelog — TPS CRM

## 0.2.0 — 10/12/2026
- **Aziende e referenti**: ragione sociale, P.IVA, settore, recapiti, indirizzo, note interne cifrate; più referenti per azienda con ruolo e referente principale; deduplica per P.IVA o nome + città, e dei referenti senza recapiti per nome.
- **Fonti** configurabili: web, Facebook, Instagram, Meta Lead Ads, TikTok, Click-to-WhatsApp, messaggi, **cold call**, **agente**, segnalazione, fiera, telefonata, negozio… più fonti proprie; dettaglio della fonte.
- **Fasi** configurabili (Acquisito, Agente assegnato, Contattato, Appuntamento fissato, Qualificato, Offerta inviata, Cliente, Perso) con fasi proprie; avanzamento automatico all'assegnazione dell'agente e all'appuntamento.
- **Agente assegnato** e **responsabile interno** scelti dall'anagrafica unica dello staff del Core (Runtime 1.4, nuovo ruolo **Agente**): gli agenti vedono solo i propri lead e appuntamenti.
- **Appuntamenti** (in sede, presso il cliente, telefono, video) con esito; scheda Appuntamenti.
- **Impostazioni di inserimento** (fasi, fonti, settori) e pagina Operatori e agenti.
- Migrazione 2 (`companies`, `appointments`, colonne nuove su contatti e lead, impostazioni in TEXT su MySQL).

## 0.1.0 — 08/12/2026
- Prima versione (fase C1 di Trasys Radar): contatti cifrati e deduplicati, consensi con storico, lead idempotenti, pipeline, cronologia, compiti, visibilità per ruolo, cancellazione su richiesta, conservazione automatica, registro delle consultazioni.
- Servizi `crm.lead.upsert`, `crm.consent.check`, `crm.stats`. Richiede il Runtime 1.3 (capacità `secrets`, reauth nelle azioni operative, sezione `crm`).
