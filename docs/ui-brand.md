# UI e marchio — stato dell'implementazione (29/11/2026)

Riferimenti: handover UI/UX 1.0 e manuale visivo del 29/11/2026. In caso di conflitto prevale la decisione del titolare.

## Decisioni applicate

| Tema | Decisione | Fonte |
|---|---|---|
| Logo | Master `upakk-logo.svg` e `upakk-icon.svg` copiati byte per byte (hash in `brand/ASSETS-SHA256.txt`, verificati da `npm run check:brand`). Usati come `<img>` esterni, proporzioni native. Favicon = icona master; apple-touch-icon, icone PWA e immagine OG sono render raster del master su Paper, senza ridisegno. | Handover §2 |
| Nome | "uPakk" in tutti i testi visibili. | Handover §2 |
| Nome linea pacchi ricette | **Int'uPakk** (es. "Calabria Int'uPakk — tutti gli ingredienti per 7 ricette"), con tre grafie: Int'uPakk / Int uPakk / intupakk. Dettagli in [`naming.md`](naming.md). | Titolare, 29/11/2026 |
| Lingue | Italiano, spagnolo, inglese, francese, polacco. Polonia aggiunta ai mercati. | Titolare, 29/11/2026 |
| Palette | Sei colori vincolanti + token semantici in `src/styles/tokens.css`, copia identica nel tema PrestaShop. | Handover §3 |
| Titoli H1–H4 | **Roboto** variabile, self-hosted, SIL OFL (decisione del titolare del 29/11/2026: prima Myriad Variable Concept, poi sostituito da Roboto). Sostituisce Fraunces sui titoli. | Titolare |
| Prezzi | Fraunces, numeri tabulari. | Handover §4 |
| Testo, UI, form | Plus Jakarta Sans, self-hosted (OFL). Archivo rimosso. | Handover §4 |
| Varianti logo su fondo scuro | Non usate: header e footer su fondi chiari (Paper, Kraft soft). | Handover §2 |

## Vetrina Astro

Header sticky con logo master, menu mobile accessibile (pulsante con `aria-expanded`, Esc, senza JS il menu resta visibile), WhatsApp nel menu se configurato. Homepage nella sequenza dell'handover: hero, vantaggi, pacchi pronti (PackCard 4:5, un badge, una CTA primaria), come funziona, anteprima configuratore (etichettata come illustrativa), ricette e racconti, WhatsApp, footer. Sezione produttori rimandata: non ci sono ancora dati reali.

Le illustrazioni dei pacchi vengono dalla demo Kimi (non sono il logo): segnaposto finché non arrivano foto reali autorizzate.

## Da approvare

- Roboto anche sui titoli dei pacchi nelle card (oggi sì, perché sono H2/H3).
- Lingua e carrello nell'header: non introdotti finché lingue e carrello multi-prodotto non esistono.
- Griglia pacchi: 1 colonna su mobile, 2 da 600px, 4 da 1100px.
