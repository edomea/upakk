# Rapporti SEO mensili (importati nel plugin TPS SEO Manager)

I file `*.json` di questa cartella vengono copiati dal workflow **"SEO - importa rapporti"** nella cartella privata del plugin, `~/upakk-private/production/plugin-data/tps-seo-manager/imports/`. Il pannello SEO li mostra nella scheda *AI e backlink*.

| File | Contenuto | Chi lo aggiorna |
|---|---|---|
| `backlinks.json` | Siti e link verso upakk.com (OpenSEO, circa 50–80 crediti al mese) | Attività programmata mensile di Claude |
| `ai-visibility.json` | Citazioni di uPakk nelle risposte delle AI (OpenSEO, circa 3.500 crediti a controllo) | Solo su decisione del titolare |

Formato `backlinks.json`:
`{generated_at, source, summary:{referring_domains, backlinks, prev_referring_domains}, top:[{domain,url,anchor,first_seen}], new:[…], lost:[…]}`

Formato `ai-visibility.json`:
`{generated_at, summary:{mention_rate}, prompts:[{prompt, engines:{chatgpt:{mentioned,cited}, …}}], competitors:[{domain,mentions}]}`

Nei rapporti non si mettono dati personali né segreti.
