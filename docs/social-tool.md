# Social Studio e connettore social (0.1)

> Dal 08/12/2026 il connettore social diventa il plugin **`tps-social-ads`** (Trasys Radar), con il CRM **`tps-crm`**: progetto e fasi in [tps/SOCIAL-ADS-CRM.md](tps/SOCIAL-ADS-CRM.md). Il dry-run qui sotto resta nel plugin Newsletter e Social finché la fase S1 non lo sposta.

Obiettivo: la redazione scrive una campagna **una sola volta** sul sito uPakk e da lì la porta su Instagram, Facebook, TikTok e WhatsApp, con controlli, approvazione e tracciamento UTM.

## Flusso

```
Editor (Social Studio /studio/)
  └─ scrive landing + varianti per canale, vede anteprime e controlli
  └─ "Invia in revisione"  ──►  file src/content/campagne/<slug>.md  (oggi: export .md → branch/PR)
                                 status: in_revisione
Amministratore
  └─ approva la revisione (status: approvata → pubblicata)
  └─ build Astro: nasce la landing /campagne/<slug>/ con OG, schema.org, sitemap
Distribuzione
  ├─ Fase 1 (attiva): kit manuale nello Studio — testi finali pronti, copia, condivisione Facebook e WhatsApp
  └─ Fase 2 (dry-run): pacchetto upakk.social-package/1 → tps/plugins/tps-newsletter-social/src/Social.php
                       valida, calcola revisione e chiavi idempotenti, produce il piano di richieste API
                       (nessuna chiamata di rete, nessun token)
```

Ruoli, in linea con `docs/core/backend-editorial-roadmap.md`: l'editor crea e invia in revisione; l'eventuale servizio AI propone ma non approva; solo l'amministratore approva e pubblica. Ogni modifica al pacchetto cambia l'hash di revisione e invalida l'approvazione.

## File

| File | Ruolo |
|---|---|
| `tps/plugins/tps-newsletter-social/channels.json` | Regole dei canali condivise da Studio e PHP: limiti tecnici (`hard_max`), consigli redazionali (`soft_max`), formati, parole vietate dalla voce del brand (`tone_lint`). |
| `src/content.config.ts` → `campagne` | Schema della campagna (stati, pacchi collegati, UTM, varianti per canale). La build fallisce se un testo supera il limite tecnico. |
| `src/content/campagne/*.md` | Campagne. `esempio-domenica-calabrese.md` è un esempio (`example: true`), mai pubblicato in produzione. |
| `src/social/campaign.ts` | Logica condivisa: UTM, testo finale per canale, controlli, export `.md` e pacchetto JSON. |
| `src/pages/studio/index.astro` | Social Studio (interno, `noindex`, escluso da robots e sitemap). |
| `src/pages/campagne/` | Elenco e landing pubbliche. In produzione solo stato `pubblicata`. |
| `tps/plugins/tps-newsletter-social/src/Social.php` | Validazione del pacchetto e piano di pubblicazione in dry-run (plugin **TPS Newsletter e Social**, sezione *Social* del pannello). Test: `tps/plugins/tps-newsletter-social/tests/SocialTest.php`. |

## Controlli dello Studio

- Errori bloccanti: titolo, sommario (diventa descrizione SEO e OG), slug/UTM, alt della copertina, testo vuoto o oltre il limite tecnico, troppi hashtag.
- Avvisi: oltre la lunghezza consigliata, media mancanti o non adatti all'API (Instagram: JPEG; video MP4/MOV), link in didascalia su canali dove non sono cliccabili, espressioni di urgenza o scarsità ("solo oggi", "ultimi pezzi"...): niente countdown finti né promesse non verificate (handover §9).
- UTM automatici per canale: `utm_source=<canale>`, `utm_medium=social|messaging`, `utm_campaign=<codice>`.

## Prerequisiti per la pubblicazione automatica (fase 2 → live)

Da verificare sulla documentazione ufficiale al momento dell'attivazione.

- **Instagram**: account professionale collegato, permesso `instagram_business_content_publish`, media su URL pubblico https (il server Meta li scarica). Flusso: contenitore `/{ig-user-id}/media` → stato `FINISHED` → `/{ig-user-id}/media_publish`. Esiste un limite di pubblicazioni per account consultabile su `/content_publishing_limit`.
- **Facebook**: token di Pagina con `pages_manage_posts`, post su `/{page-id}/feed` con link alla landing.
- **TikTok**: Content Posting API, Direct Post. Finché l'app non supera l'audit TikTok i contenuti sono solo privati (`SELF_ONLY`) e al massimo 5 utenti possono pubblicare in 24 ore: il connettore forza `SELF_ONLY` finché `tiktok_audited` non è vero. `PULL_FROM_URL` richiede la verifica del dominio dei media.
- **WhatsApp**: non esiste un'API ufficiale Meta per pubblicare sui Canali WhatsApp, quindi resta la condivisione manuale. Gli invii ai clienti sono possibili solo con template marketing approvati e consenso esplicito (Cloud API o Marketing Messages API), a pagamento per messaggio: valutare a parte, con informativa privacy aggiornata.

## Prima di attivare la pubblicazione reale

1. Azione autenticata del plugin `tps-newsletter-social` (oggi `social_dry_run` nel pannello) (sessione Core, ruolo editor/amministratore, CSRF, MFA recente per approvare), che riceva `{markdown, package}` dallo Studio. Variabile di build `PUBLIC_SOCIAL_API`.
2. Token solo nella configurazione privata `<home>/upakk-private/<ambiente>/config.php`, cifrati a riposo come le credenziali SMTP; mai nel browser né nel repository.
3. Tabella coda: una riga per canale con `idempotency_key` univoca, stato, tentativi, ID remoto, audit; nessun doppio post sui retry.
4. In staging: solo account di prova e TikTok privato. Produzione solo dopo autorizzazione esplicita del titolare.
5. Proteggere `/studio/` in produzione dietro il login del Core (oggi la pagina in produzione mostra solo un avviso, salvo `PUBLIC_STUDIO_ENABLED=1`).
