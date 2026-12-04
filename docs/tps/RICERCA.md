# Ricerca nel sito (TPS Core + tema base)

Stato: attiva dal 4 dicembre 2026 su uPakk e sul progetto di partenza del tema. Vale per tutti i siti TPS.

## Per chi usa il sito
- Barra **Cerca** nella testata di ogni pagina (su telefono accanto al menu). Invio → pagina dei risultati (`/cerca/`, `/en/search/`, `/pl/szukaj/`…).
- Sulla pagina dei risultati la ricerca riparte mentre scrivi (dopo 2 lettere). L'indirizzo `?q=` si può condividere.
- Più parole: escono solo le pagine che le contengono **tutte** ("riso peperoncino" → le pagine con riso e peperoncino). Ogni parola vale come parola intera, con al più due lettere finali diverse (singolare/plurale, maschile/femminile: "peperoncino" trova "peperoncini", "riso" non trova "risorse"). Maiuscole e accenti non contano. Le parole di 1–3 caratteri valgono solo intere. Se non esce nulla, l'ultima parola vale come inizio di parola (si sta ancora scrivendo: "pepero" → peperoncino).
- Testo cercato: per le pagine di un contenuto (segno `data-tps-content`) solo il contenuto stesso, non le schede di altri contenuti (ricette correlate, "usata in"); per le altre pagine il testo di `<main>` senza schede e collegamenti. Così un elenco o una ricetta non escono per le parole delle schede che mostrano.
- Ordine: prima le pagine con le parole nel titolo, poi nella descrizione e nei sottotitoli, poi nel testo. Estratto con le parole evidenziate.
- Si cerca nella lingua della pagina in cui sei.

## Come funziona
- **Indice nel Core** (`backend/content/content-search.php`, `TpsSearch`), costruito dalle **pagine finite**: titolo (H1), descrizione, sottotitoli e testo di `<main>` senza menu, moduli e script. Così è ricercabile tutto ciò che sta sul sito, chiunque l'abbia generato (pagine, articoli, ricette, schede prodotto).
- Si aggiorna: a ogni pagina scritta o tolta dal Core (fase 2 dell'editor) e **dopo ogni deploy** (`content-run.php search`, www e staging). In produzione le pagine `noindex` (bozze) restano fuori; sullo staging ci sono anche loro.
- Risposta pubblica: `GET /backend/search.php?q=…&lang=…` (JSON). Solo lettura, nessun cookie né sessione, ricerche non registrate, massimo 60 ricerche al minuto per indirizzo.
- Tema: `lib/search.ts` (testi in it/en/pl/es/fr, sostituibili con la chiave `search` del dizionario del progetto), `views/Search.astro`, barra in `layouts/Base.astro`. La ricerca compare solo se il progetto ha la chiave di pagina `search` nei segmenti di `src/i18n/config.ts` e la riga `{view === 'search' && <Search lang={lang} />}` nella rotta.

## Prossimo
- E-commerce: ricerca dei soli prodotti con lo stesso motore (filtro sul tipo di pagina e campi del prodotto: codice, marca, prezzo, disponibilità).
