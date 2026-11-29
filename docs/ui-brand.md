# UI e marchio — stato dell'implementazione (29/11/2026)

Riferimenti: handover UI/UX 1.0 e manuale visivo del 29/11/2026. In caso di conflitto prevale la decisione del titolare.

## Decisioni applicate

| Tema | Decisione | Fonte |
|---|---|---|
| Logo | Master `upakk-logo.svg` e `upakk-icon.svg` copiati byte per byte (hash in `brand/ASSETS-SHA256.txt`, verificati da `npm run check:brand`). Usati come `<img>` esterni, proporzioni native. Favicon = icona master; apple-touch-icon, icone PWA e immagine OG sono render raster del master su Paper, senza ridisegno. | Handover §2 |
| Nome | "uPakk" in tutti i testi visibili. | Handover §2 |
| Palette | Sei colori vincolanti + token semantici in `src/styles/tokens.css`, copia identica nel tema PrestaShop. | Handover §3 |
| Titoli H1–H4 | **Myriad Variable Concept** (decisione del titolare del 29/11/2026, sostituisce Fraunces sui titoli). | Titolare |
| Prezzi | Fraunces, numeri tabulari. | Handover §4 |
| Testo, UI, form | Plus Jakarta Sans, self-hosted (OFL). Archivo rimosso. | Handover §4 |
| Varianti logo su fondo scuro | Non usate: header e footer su fondi chiari (Paper, Kraft soft). | Handover §2 |

## Myriad Variable Concept: cosa serve

È un font proprietario Adobe: non è incluso nel repository pubblico (`.gitignore` blocca i file). Per attivarlo serve una licenza d'uso web:

- **Adobe Fonts**: web project con il dominio, poi `PUBLIC_ADOBE_FONTS_KIT=<id>` nella build Astro e l'`@import` del kit in `prestashop/themes/upakk/assets/css/fonts-myriad.css`. Il kit è servito dai server Adobe: aggiornare l'informativa privacy.
- **Self-hosted**: woff2 con licenza webfont in `public/fonts/myriad-variable-concept.woff2` al deploy e `PUBLIC_MYRIAD_SELFHOSTED=1`.
- Il nome di famiglia del kit Adobe è dichiarato come `myriad-variable-concept` in `--font-heading`: verificarlo nel CSS del kit.

Senza font i titoli ricadono su Myriad Pro (se installato) e poi Plus Jakarta Sans: nessuna pagina si rompe.

## Vetrina Astro

Header sticky con logo master, menu mobile accessibile (pulsante con `aria-expanded`, Esc, senza JS il menu resta visibile), WhatsApp nel menu se configurato. Homepage nella sequenza dell'handover: hero, vantaggi, pacchi pronti (PackCard 4:5, un badge, una CTA primaria), come funziona, anteprima configuratore (etichettata come illustrativa), ricette e racconti, WhatsApp, footer. Sezione produttori rimandata: non ci sono ancora dati reali.

Le illustrazioni dei pacchi vengono dalla demo Kimi (non sono il logo): segnaposto finché non arrivano foto reali autorizzate.

## Da approvare

- Myriad anche su titoli dei pacchi nelle card (oggi sì, perché sono H2/H3).
- Lingua e carrello nell'header: non introdotti finché lingue e carrello multi-prodotto non esistono.
- Griglia pacchi: 1 colonna su mobile, 2 da 600px, 4 da 1100px.
