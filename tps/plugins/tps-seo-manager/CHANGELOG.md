# Changelog — TPS SEO Manager

## 0.4.0 — 05/12/2026
- **Visite della squadra escluse** dal traffico. Chi apre il pannello (`/backend`) da un indirizzo, quel giorno non conta come visitatore da quell'indirizzo, su qualunque dispositivo.
  - L'indirizzo è conservato solo come impronta con il sale del giorno, come per i visitatori.
  - Alla prima lettura dopo l'aggiornamento i conteggi del traffico vengono ricalcolati rileggendo il log da capo.
- **Foglio di stile con l'impronta nell'indirizzo**: dopo un aggiornamento il browser non usa più la versione vecchia salvata.
- Asse dei grafici con tacche intere per i conteggi piccoli.

## 0.3.0 — 05/12/2026
- Nuovo aspetto del cruscotto, su richiesta del titolare:
  - testata sfumata con schede e periodo;
  - riquadri con colore e icona propri, variazioni in etichette colorate, tendenza come area sfumata;
  - grafici ad area con curve morbide;
  - anelli per salute SEO e pagine indicizzate;
  - canali, dispositivi e lingue con icona e barra colorata;
  - tabelle più ariose.
- Tutto resta SVG e CSS disegnati dal server (CSP del pannello rispettata), con colori validati in tema chiaro e scuro.

## 0.2.0 — 05/12/2026
- **Cruscotto grafico** in cima ad Analytics e alla Panoramica SEO:
  - riquadri con numero grande, variazione e tendenza;
  - barra segmentata per la provenienza delle visite e per la posizione delle parole chiave;
  - misure per dispositivi, lingue e paesi;
  - punteggio di salute SEO su 100 e pagine indicizzate, con stato (icona ed etichetta, mai il solo colore).
- Colori validati per daltonismo, in tema chiaro e scuro.
- Grafici a scala unica: clic e impressioni in due grafici separati. Bersagli più grandi per i tooltip.
- **Lavori avviati dal pannello limitati a 20 secondi**; dal pannello si controllano 8 pagine dell'indicizzazione, le altre le fa il cron.
  - Prima il controllo di 40 pagine durava circa 5 minuti: il server rispondeva 504 e la sessione restava bloccata fino alla fine.
- Timeout delle chiamate a Google ridotti (25 s, connessione 10 s).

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
