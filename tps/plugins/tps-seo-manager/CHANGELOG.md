# Changelog — TPS SEO Manager

## 0.1.0 — 05/12/2026
- Prima versione.
- **Analytics** (pannello operativo): traffico dai log di Apache del server.
  - Nessun cookie, nessuno script nelle pagine, nessun IP salvato.
  - Visitatori unici, pagine viste, canali e fonti (ricerca, AI, social, email, siti esterni), pagine, lingue, dispositivi.
  - Crawler dei motori e delle AI, pagine non trovate (404).
- **SEO** (pannello operativo): dati di Google Search Console con account di servizio.
  - Clic, impressioni, CTR e posizione media; ricerche e pagine principali.
  - Ranking delle parole chiave seguite, con i suggerimenti.
  - Opportunità: posizioni 4–20, CTR basso, pagine senza impressioni o non visitate da Googlebot, redirect da creare.
  - Stato di indicizzazione (URL Inspection API) e salute SEO delle pagine pubblicate.
  - Registro delle modifiche di SEO Autopilot e della redazione.
- **SEO Manager** (pannello tecnico): collegamento a Search Console, verifica del log, impostazioni, aggiornamento manuale dei dati.
- Cron: log ogni ora; salute del sito, Search Console e indicizzazione una volta al giorno.
