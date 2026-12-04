# Editor del Core — fase 2: pagine generate dal Core

Stato: in corso dal 4 dicembre 2026 (regole TPS v1.2 §9). Decisione del titolare: pubblicazione dei contenuti senza GitHub, in pochi secondi. Il motore è del Core e vale per tutti i Template; si collauda prima sulle viste del tema base TPS (Pagine, Post, elenco del blog), poi sulle viste dei progetti (uPakk: Ricette, Dispensa, Articoli Calabria, elenchi, home).

## Principio
**Astro disegna, il Core riempie.** Il tema produce in build, oltre alle pagine, i **modelli** di ogni vista: la stessa pagina con segnaposto al posto dei dati. Il Core, al salvataggio, riempie il modello con i dati dell'archivio e scrive i file HTML statici. Il PHP non disegna nulla: tutto il markup viene da Astro. L'unica trasformazione fatta dal Core è il **Markdown** dei testi, e deve risultare identica ad Astro.

## Tappe
| # | Tappa | Stato |
|---|---|---|
| 1 | Markdown → HTML nel Core identico ad Astro (`backend/content/content-markdown.php`); prova su casi di prova e su tutti i testi dei contenuti, in CI | **fatto** (35 casi + 85 testi identici) |
| 2 | Modelli dal tema: rotta iniettata dall'integrazione TPS (`/_tps/modelli/…`), viste in "modo modello" con segnaposto; varianti per i componenti presenti (foto, video, blocchi), perché Astro include nella pagina solo gli stili e gli script dei componenti usati | da fare |
| 3 | Mappa degli indirizzi esportata dal tema (tipo × lingua → percorso, prefissi di lingua, hreflang): serve al Core per scrivere i file, la sitemap e i **redirect 301** | da fare |
| 4 | Generatore nel Core: riempie il modello, scrive i file in modo atomico, aggiorna le pagine collegate (traduzioni, elenco, sitemap), applica i redirect in un blocco dedicato del `.htaccess`, toglie le pagine in bozza | da fare |
| 5 | Prova "HTML identico" per vista: per ogni contenuto il Core genera la pagina e la confronta con quella di Astro; in CI a ogni PR | da fare |
| 6 | Interruttore per tipo: un tipo passa al Core solo con la prova verde; prima sullo staging, poi su www. I tipi passati non hanno più bisogno della pubblicazione via GitHub | da fare |
| 7 | Anteprima vera nell'editor (pagina generata in una cartella privata) | da fare |

## Segnaposto (proposta per la tappa 2)
- `⟦t:campo⟧` testo (il Core applica l'escape HTML), `⟦a:campo⟧` valore di attributo, `⟦h:campo⟧` HTML già pronto (corpo Markdown, blocchi, JSON-LD).
- Parti facoltative: `<!--tps:if campo-->…<!--tps:/if-->`; ripetizioni: `<!--tps:each lista-->…<!--tps:/each-->`.
- Componenti con più forme (foto con credito Wikimedia, foto propria, segnaposto; YouTube, Vimeo, video caricato): il modello contiene un **catalogo di frammenti**, uno per forma, prodotti da Astro con i loro attributi di stile; il Core sceglie il frammento e lo riempie.
- Varianti della pagina per l'insieme di componenti usati (stili e script inclusi da Astro): il Core sceglie la variante che corrisponde al contenuto.

## Regole
- Nessuna pagina indicizzata può sparire; un cambio di indirizzo vale solo quando il Core applica il redirect 301. Fino alla tappa 4 il **cambio di indirizzo è sospeso** (editor e richieste di Claude): l'archivio registrava i redirect ma il sito non li applicava.
- Un tipo di contenuto resta sulla pubblicazione via GitHub finché la sua prova "HTML identico" non è verde.
- Nessuna spesa in più: tutto gira sull'hosting attuale (PHP), Node solo su GitHub per i modelli quando cambia la grafica.
