# Editor del Core — fase 2: pagine generate dal Core

Stato: in corso dal 4 dicembre 2026 (regole TPS v1.2 §9). Decisione del titolare: pubblicazione dei contenuti senza GitHub, in pochi secondi. Il motore è del Core e vale per tutti i Template; si collauda prima sulle viste del tema base TPS (Pagine, Post, elenco del blog), poi sulle viste dei progetti (uPakk: Ricette, Dispensa, Articoli Calabria, elenchi, home).

## Principio
**Astro disegna, il Core riempie.** Il tema produce in build, oltre alle pagine, i **modelli** di ogni vista: la stessa pagina con segnaposto al posto dei dati. Il Core, al salvataggio, riempie il modello con i dati dell'archivio e scrive i file HTML statici. Il PHP non disegna nulla: tutto il markup viene da Astro. L'unica trasformazione fatta dal Core è il **Markdown** dei testi, e deve risultare identica ad Astro.

## Tappe
| # | Tappa | Stato |
|---|---|---|
| 1 | Markdown → HTML nel Core identico ad Astro (`backend/content/content-markdown.php`); prova su casi di prova e su tutti i testi dei contenuti, in CI | **fatto** (35 casi + 85 testi identici) |
| 2 | Modelli dal tema (`TPS_MODELS=1`): viste in "modo modello" con segnaposto e zone, resi **dalla rotta del progetto** (`modelPaths()` + `Model.astro`: Astro include gli stili di tutti i componenti importati dalla rotta, non solo di quelli usati); varianti solo dove cambia il markup fuori dalle zone (foto in testata, script del video, avviso di traduzione automatica, robots, lingue presenti); catalogo dei frammenti | **fatto** per Pagina e Post (progetto di partenza) |
| 3 | Mappa degli indirizzi esportata dal tema (`/_tps/modelli/index.json`: tipo × lingua → percorso, date, foto, origine dei media) | **fatto** per Pagina, Post, elenco del blog |
| 4 | Generatore nel Core (`backend/content/content-pages.php`): riempie il modello con l'escape di Astro per ogni punto, compone foto, blocchi e video dai frammenti (script del video dopo il primo uso). Da fare: scrittura dei file sul server, elenco del blog, sitemap, redirect nel `.htaccess`, rimozione delle pagine in bozza | **in corso**: rendering fatto |
| 5 | Prova "HTML identico" (`tests/e2e/pages-identity.mjs`, in CI): contenuti di prova ricchi sul progetto di partenza, ogni Pagina e Post del Core confrontati byte per byte con Astro | **fatto**: 12 pagine identiche, 6 assenze corrette. Da estendere a uPakk |
| 6 | Interruttore per tipo: un tipo passa al Core solo con la prova verde; prima sullo staging, poi su www. I tipi passati non hanno più bisogno della pubblicazione via GitHub | da fare |
| 7 | Anteprima vera nell'editor (pagina generata in una cartella privata) | da fare |

## Segnaposto (in uso)
- `⟦t:campo⟧` testo (il Core applica l'escape HTML), `⟦a:campo⟧` valore di attributo, `⟦h:campo⟧` HTML già pronto (corpo Markdown, blocchi, JSON-LD).
- Parti facoltative: `<!--tps:if campo-->…<!--tps:/if-->`; ripetizioni: `<!--tps:each lista-->…<!--tps:/each-->`.
- Componenti con più forme (foto con credito Wikimedia, foto propria, segnaposto; YouTube, Vimeo, video caricato): il modello contiene un **catalogo di frammenti**, uno per forma, prodotti da Astro con i loro attributi di stile; il Core sceglie il frammento e lo riempie.
- Stili: Astro include quelli di tutti i componenti importati dalla rotta, quindi i modelli escono dalla rotta del progetto. Script dei componenti (es. video): Astro li scrive una volta, dopo il primo uso; il Core fa lo stesso.
- Varianti della pagina solo per ciò che cambia fuori dalle zone: il Core sceglie la variante che corrisponde al contenuto.

## Regole
- Nessuna pagina indicizzata può sparire; un cambio di indirizzo vale solo quando il Core applica il redirect 301. Fino alla tappa 4 il **cambio di indirizzo è sospeso** (editor e richieste di Claude): l'archivio registrava i redirect ma il sito non li applicava.
- Un tipo di contenuto resta sulla pubblicazione via GitHub finché la sua prova "HTML identico" non è verde.
- Nessuna spesa in più: tutto gira sull'hosting attuale (PHP), Node solo su GitHub per i modelli quando cambia la grafica.
