# Tema base TPS (`@trasys/tps-theme`) — v0.1.0

Tema base per i siti TPS realizzati con Astro. Sorgente master: `edomea/upakk`, cartella `tps/themes/tps-base/` (decisione del titolare, 02/12/2026). Distribuzione prevista: pacchetto con versione su GitHub Packages (gratuito per repository pubblici).

## Principio
Editor e plugin producono **dati**, il tema produce **pagine**. Nessun componente del tema interpreta HTML scritto nell'editor; nessun plugin ha stili propri fissi: usa le variabili di design del tema. Così ogni tema TPS funziona con l'editor e con tutti i plugin, e cambiare tema non tocca il database.

## Contenuto (avanzamento)
| Parte | Stato |
|---|---|
| `contract/` — contratto dei contenuti (mattoni comuni, blog, traduzioni, `tpsType()` per i tipi del progetto, `CONTRACT_VERSION`) | **0.1.0** |
| layout base, componenti generici, motore lingue (alias `@project/...` per le parti del progetto) | prossimo passo |
| componenti dei plugin (newsletter, TPS Security) con variabili di design | prossimo passo |
| variabili di design documentate (colori, caratteri, spaziature) | prossimo passo |
| pubblicazione del pacchetto (workflow) | dopo l'estrazione |

## Regola di sviluppo: "HTML identico"
Ogni passo dell'estrazione deve produrre per uPakk esattamente le pagine di prima: `scripts/html-identity.mjs` confronta due build (normalizzando solo gli identificatori di stile generati dal percorso dei file e i nomi con hash degli asset). In CI il controllo gira su ogni PR che tocca il sito o il tema.

## Uso in un progetto
```ts
// src/content.config.ts
import { blogSchema, translationSchema, tpsType, seo, publication, photo, related } from '@trasys/tps-theme/contract';
const ricette = defineCollection({ loader: ..., schema: tpsType('ricette', z.object({ ...seo, ...publication, foto: photo.optional(), ... }), { label: 'Ricetta', translatable: ['title', 'description', 'passi'] }) });
```
