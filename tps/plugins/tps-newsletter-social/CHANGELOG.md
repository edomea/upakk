# Changelog — TPS Newsletter e Social

## 0.1.0 — 03/12/2026
- Prima versione. Riunisce i pezzi sparsi di uPakk: API newsletter (`public/api/newsletter.php`, ora adattatore), connettore social (`backend/social/social-core.php`), regole dei canali (`backend/social/channels.json`), test social.
- Newsletter: stesso archivio SQLite, stessi link, stessi stati e stessa versione del consenso (nessuna migrazione dei dati).
- Pannello: sezioni Newsletter e Social, cancellazione su richiesta (password + TOTP), verifica dry-run dei pacchetti, servizio `newsletter.stats`.
