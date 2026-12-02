# Test eseguiti — TPS Security 1.0.0

Data: 2026-12-02. Ambiente: PHP 8.3 locale (sodium, pdo_sqlite) e CI GitHub (PHP 8.4). Nessuna chiamata reale a Cloudflare: risposte simulate.

| Test | Esito |
|---|---|
| `tps/plugins/tps-security/tests/TpsSecurityTest.php` — senza configurazione nessun blocco; chiavi/domini/servizi non validi rifiutati; secret cifrata e file 0600; domini normalizzati | ✅ |
| attivazione: senza token, token non valido, dominio non autorizzato → nessuna attivazione; token valido → solo i servizi scelti | ✅ |
| validazione: token valido; riutilizzo bloccato localmente senza chiamare Cloudflare e da un altro processo; `timeout-or-duplicate` = riutilizzo; action di un altro servizio rifiutata; token mancante; servizio non attivo consentito | ✅ |
| stesse credenziali su un secondo dominio autorizzato | ✅ |
| Cloudflare irraggiungibile: login consentito (`unavailable`), SMTP bloccato | ✅ |
| widget: site key e action corrette, nessun secret; widget e site key pubblica solo per servizi attivi | ✅ |
| chiavi uguali mantengono le protezioni; chiavi nuove le spengono; domini vuoti = host dell'installazione | ✅ |
| azioni del pannello: attivazione, nessuna modifica senza token, disattivazione, azione sconosciuta | ✅ |
| ambienti indipendenti: lo staging non eredita né legge la configurazione della produzione | ✅ |
| `app.key` con permessi larghi rifiutata | ✅ |
| `tests/tps-security-panel.php` (uPakk) — stati del pannello, nessun secret in pagina, permesso `security.manage` solo all'Amministratore Tecnico | ✅ |
| `tests/login-render.php` (uPakk) — widget nel login e nel recupero password, avviso dopo controllo fallito, CSP, login senza token bloccato, azioni non protette ignorate | ✅ |
| Suite PHP completa `scripts/test-php.sh`, build vetrina, controlli SEO | ✅ (vedi CI della PR) |

Non verificato automaticamente: interazione reale con Cloudflare (richiede le chiavi del titolare) → collaudo manuale dopo l'inserimento delle chiavi: salvataggio, verifica nel pannello, login con widget, iscrizione newsletter.
