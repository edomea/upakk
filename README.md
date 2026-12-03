# UPAKK

Another e-commerce social integrated.

E-commerce di pacchi di prodotti calabresi ("u pacc") spediti con InPost locker-to-locker in Belgio, Lussemburgo, Spagna e Polonia. Sito in italiano, inglese, spagnolo, francese e polacco. Titolare: Trasys S.r.l.

Costruito sul **Trasys Web Core** (implementazione di riferimento: Fotovoltaico Pro), con dominio, percorsi e database resi configurabili.

| Parte | Tecnologia | Cartella |
|---|---|---|
| Frontend, blog, SEO | Astro 5 statico | `src/` |
| Core (regia tecnico-amministrativa): login MFA, ruoli, SMTP, backup, plugin | PHP 8.4 + MySQL 8 | `backend/` |
| Shop MVP: 4 pacchi predefiniti, ordini, PayPal | PHP, modulo nativo | `backend/commerce/`, `backend/shop/` |
| Catalogo pacchi (unica fonte di prezzi) | JSON | `backend/commerce/catalog.json` |
| Anagrafica prodotti, lotti e scadenze, ricette (dashboard) | PHP | `backend/catalog/` |
| Shop su misura `/shop`: ricette INT'UPAKK + prodotti singoli nello stesso pacco, capienza, ordine da carrello | Astro + PHP | `src/views/Shop.astro`, `src/lib/shop-quote.js`, `backend/commerce/shop.json`, `backend/commerce/shop-core.php` |
| Social Studio (campagne redazione) e landing campagne | Astro | `src/pages/studio/`, `src/pages/campagne/`, `src/social/` |
| Newsletter e connettore social (validazione + piano in dry-run) | Plugin TPS | `tps/plugins/tps-newsletter-social/` |
| Componenti del configuratore (FillMeter, scelta misura) | Astro/JS | `src/components/`, `src/lib/fillmeter.js` |
| Marchio e token condivisi | SVG master, CSS | `brand/`, `public/brand/`, `src/styles/tokens.css` |

## Sviluppo

```sh
npm install
npm run dev              # frontend su http://localhost:4321
npm run build            # build statica in dist/
npm run check:seo        # controlli SEO sulla build
npm run check:brand      # master SVG, palette e token sincronizzati
npm run test:fillmeter   # soglie del FillMeter del configuratore
npm run test:shop        # preventivo dello shop su misura (parità con il backend PHP)
npm run i18n:check       # traduzioni mancanti o da aggiornare
sh scripts/test-php.sh   # lint e test PHP senza database
```

I test `tests/*-mysql.php` girano in CI con MySQL 8 (`.github/workflows/ci.yml`).

## Regole del repository pubblico

- Nessun segreto, percorso dell'hosting, credenziale o nome utente cPanel nel codice. La CI lo verifica.
- Configurazione privata solo in `<home>/upakk-private/<ambiente>/config.php` (vedi `config.example.php`).
- Produzione disattivata in `backend/site.php` finché staging, privacy e condizioni di vendita non sono collaudati.

Documentazione: [`docs/architettura.md`](docs/architettura.md), [`docs/shop.md`](docs/shop.md), [`docs/anagrafica-prodotti.md`](docs/anagrafica-prodotti.md), [`docs/i18n.md`](docs/i18n.md), [`docs/ui-brand.md`](docs/ui-brand.md), [`docs/social-tool.md`](docs/social-tool.md), [`docs/configurazione.md`](docs/configurazione.md), [`docs/github-setup.md`](docs/github-setup.md). Documenti del Core in `docs/core/`.

## Specifica funzionale condivisa (vincolante per tutti i moduli e provider AI)

Leggere [`docs/upakk-modello-funzionale.md`](docs/upakk-modello-funzionale.md) prima di progettare o modificare qualsiasi modulo. UPAKK è il pacco fisico; INT’UPAKK è la ricetta acquistabile. Il modello definitivo consente ricette, prodotti singoli o mix nello stesso pacco, nel rispetto della capacità e delle protezioni. Le quattro offerte del MVP descritte sopra rappresentano lo stato tecnico precedente, non un limite del modello definitivo.
