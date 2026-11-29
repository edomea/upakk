# UPAKK — architettura e decisioni (0.1.0)

## Domini

- `upakk.com`: dominio principale dell'account cPanel (server dedicato a UPAKK, separato da Fotovoltaico Pro).
- `upakk.it`: redirect 301 verso `https://upakk.com`, mantenendo il percorso.
- `staging.upakk.com`: ambiente di prova.

## Moduli previsti

1. **Core (regia)** — Trasys Web Core: accessi, ruoli, MFA, SMTP, backup, plugin, in futuro SEO/analytics. Copiato da Fotovoltaico Pro e reso parametrico (`backend/site.php` + `backend/site-config.php`).
2. **Frontend Astro** — sito, pagine pacco, blog ("Racconti"), contenuti da riversare sui social. Ogni articolo ha un campo `social` per il testo di condivisione.
3. **Shop** — per l'MVP è un modulo nativo del Core (`backend/commerce/`). PrestaShop resta un'opzione per la fase del configuratore di pacchi personalizzati: si valuterà quando servirà l'anagrafica prodotti con dimensioni.
4. **Social Studio e connettore social** — la redazione compone le campagne in `/studio/` (landing + varianti per canale); distribuzione manuale assistita, connettore PHP in dry-run. Vedi `docs/social-tool.md`.
5. **Lead Hunter** — sezione Crescita della dashboard: radar dei temi per mercato e mappa delle community, solo da API ufficiali e dati aggregati, mai scraping né dati di persone. Vedi `docs/lead-hunter.md`.
6. **Tema PrestaShop** — child di Hummingbird in `prestashop/themes/upakk/`, stessi token e componenti `up-*` della vetrina.

## Perimetro del primo test

- Sito Astro con 4 pacchi predefiniti, non personalizzabili, prezzo fisso spedizione inclusa.
- Pagamento PayPal (Orders v2, redirect): nessun dato di carta sul nostro server.
- Ordine anche via WhatsApp (link `wa.me`, numero da variabile di build `PUBLIC_WHATSAPP`).
- Elenco ordini nel pannello operativo (sezione Commerce, permesso `commerce.manage`: Amministratore Operativo ed E-commerce Manager).

## Flusso di pagamento

1. Il modulo della pagina pacco invia a `/backend/shop/api.php?action=create` solo ID pacco, paese, locker, cellulare, accettazione condizioni.
2. Il server ricalcola prezzo e disponibilità dal catalogo, salva l'ordine (locker e cellulare cifrati) e crea l'ordine PayPal con `PayPal-Request-Id` idempotente.
3. Il cliente approva su PayPal e torna su `action=return`: il server cattura il pagamento e verifica che importo e valuta coincidano con l'ordine.
4. Il webhook (`action=webhook`, firma verificata via API PayPal) copre il cliente che chiude il browser, rimborsi e storni. Ogni evento è registrato una sola volta.

Controlli: origine della richiesta, limite di tentativi per IP (hash, mai in chiaro), sandbox obbligatoria in staging e live obbligatoria in produzione, pacchi con prezzo non confermato non vendibili in produzione.

## Da decidere / da fare

- Prezzi dei pacchi 2–4 sono provvisori (`price_confirmed: false`); composizione dei pacchi e produttori da definire.
- Testi di privacy e condizioni di vendita sono bozze: validazione legale (recesso alimentari, art. 59 Codice del Consumo; etichettatura e allergeni; vendita a distanza UE).
- Staging protetto da Directory Privacy: per ricevere i webhook PayPal la cartella `/backend/shop/` va esclusa dalla protezione, oppure in staging ci si affida al solo ritorno da PayPal.
- Tempi di consegna InPost per paese, selezione del locker con mappa (widget InPost).
- Notifica email dell'ordine al negozio e al cliente tramite SMTP del Core.
- Dashboard traffico/funnel/SEO (Search Console, Matomo).
- Pubblicazione automatica sui social: endpoint autenticato, coda idempotente, app Meta/TikTok approvate (vedi `docs/social-tool.md`).
- Deploy staging via FTPS (workflow separato, come Fotovoltaico Pro).
