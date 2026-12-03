# Design token del tema TPS

Il progetto li definisce in `src/styles/tokens.css`. **Si cambiano i valori, mai i nomi**: tema, TPS Content Editor e plugin (newsletter, TPS Security, e-commerce) usano solo questi nomi, così si adattano a ogni progetto senza modifiche.

## Colori di marca (6)
| Token | Ruolo |
|---|---|
| `--paper` | sfondo della pagina |
| `--ink` | testo principale e titoli |
| `--peperoncino` | colore principale: pulsanti primari, evidenze, voce di menu attiva |
| `--kraft` | colore secondario caldo (sfondi di sezione, piè di pagina tramite `--kraft-soft`) |
| `--olive` | conferme, stati positivi |
| `--mare` | informazioni, contorno del focus da tastiera |

I nomi vengono dal primo progetto (uPakk) e restano per compatibilità: in un altro progetto `--peperoncino` può essere blu.

## Colori semantici
`--surface` (schede), `--surface-sunken`, `--line`, `--line-strong`, `--ink-muted` (testo secondario), `--on-peperoncino` (testo sui pulsanti primari), `--peperoncino-ink` (link), `--peperoncino-soft`, `--kraft-soft`, `--olive-soft`, `--mare-soft`, `--ambra` / `--ambra-soft` (avvisi), `--errore` / `--errore-soft`, `--shadow-card`, `--shadow-pop`.
Contrasto minimo richiesto: 4.5:1 per il testo su `--paper` e `--surface`, e tra `--on-peperoncino` e `--peperoncino`.

## Spaziature, raggi, layout
`--space-1…16` (4, 8, 12, 16, 24, 32, 48, 64 px), `--radius-sm|md|lg|pill`, `--container` (larghezza massima), `--gutter` (margine laterale, più ampio da 768px).

## Tipografia
`--font-heading` (H1–H4), `--font-sans` (testo, menu, moduli), `--font-display` (numeri e prezzi grandi), `--text-body`, `--leading-body`, `--text-sm`, `--text-xs`, `--h1`…`--h4` (scale fluide con `clamp()`).
Caratteri propri: importarli in `src/styles/theme.css` (es. pacchetti `@fontsource-variable/*`, ospitati sul sito, nessun servizio esterno) e indicarli in questi token.

## Tema scuro (facoltativo)
`[data-theme="dark"]` ridefinisce gli stessi token; il sito pubblico usa il tema chiaro.
