# Sito di divulgazione (fase 1, dal 01/12/2026)

Decisione del titolare: prima di vendere, uPakk parte come sito di divulgazione della cucina calabrese. Obiettivo: andare online presto, fare traffico, tenere gli utenti sulle pagine. Lo shop resta su staging, raggiungibile solo dal footer.

## Pagine

| Pagina | URL (it) | Sorgente |
|---|---|---|
| Home | `/` | `src/views/Home.astro`, testi `hub` in `it.json` |
| Ricette | `/ricette/`, `/ricette/<slug>/` | `src/content/ricette/*.md` (schema in `src/content.config.ts`) |
| Dispensa | `/dispensa/`, `/dispensa/<slug>/` | `src/content/dispensa/*.md` |
| Il progetto | `/il-progetto/` | testi `project` in `it.json` |
| Crediti foto | `/crediti-foto/` | generata dai crediti delle foto |

Collegamenti interni: ogni ingrediente di una ricetta con `dispensa: <slug>` porta alla scheda; ogni scheda elenca le ricette che la usano; ogni ricetta propone 3 correlate (`correlate`, poi stesso tipo). Dati strutturati: `Recipe` + `BreadcrumbList` sulle ricette, `Article` sulle schede, `ItemList` sull'indice.

## Aggiungere una ricetta

Crea `src/content/ricette/<slug>.md` copiando una ricetta esistente. Regole: solo ingredienti a lunga conservazione; in `da_casa` al massimo acqua, sale e facoltativi freschi; `chef: "Nome, città"` solo dopo l'accordo scritto con lo chef.

## Foto

Manifesto `src/data/foto.json`: foto di Wikimedia Commons con licenza libera (CC0, pubblico dominio, CC BY, CC BY-SA). `scripts/fetch-photos.mjs` le scarica in build (CI e deploy) e legge autore e licenza dall'API: credito sotto ogni foto e pagina crediti. Senza foto compare un segnaposto. Per usare foto proprie: file in `public/foto/<id>.jpg` e `"own": true` nel manifesto.

## Lingue

Ricette e schede esistono solo in italiano: nelle pagine EN/PL il testo resta italiano (`lang="it"`) con canonical sulla versione italiana, finché non si estende la pipeline di traduzione.
