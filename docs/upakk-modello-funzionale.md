# UPAKK — Modello funzionale condiviso v1.0
Data: 2026-11-29. Decisione del titolare. Riferimento trasversale per tutti i moduli e provider AI.

## Terminologia e regole vincolanti
- UPAKK (uPakk): pacco fisico di spedizione, contenitore della selezione del cliente, non sinonimo di ricetta.
- INT’UPAKK: ricetta acquistabile, associata a una distinta di articoli fisici e relative quantità. La ricetta non è un secondo imballaggio obbligatorio.
- Prodotto singolo (sfuso nel senso commerciale): articolo acquistabile indipendentemente da una ricetta; non implica vendita senza confezione.
- Il cliente può comporre lo stesso UPAKK con sole ricette, ricette e prodotti singoli (mix), oppure soli prodotti singoli. Nessuna ricetta obbligatoria. Aggiunta/rimozione e quantità modificabili fino ai limiti fisici del pacco.
- Le offerte predefinite esistenti sono composizioni suggerite/test MVP, non un vincolo del modello definitivo.

## Esempio del titolare
INT’UPAKK — Frese integrali all’olio di oliva, pomodorini e origano.
Articoli inclusi: frese integrali del Panificio XY; origano della Sila; olio bio Exelien; Il Sale Dolce di Cervia ai Peperoncini di Calabria. Quantità/formati da definire. Pomodorini: inclusione da confermare; distinguere sempre ingredienti forniti e da procurare. Il cliente può aggiungere un’altra ricetta e/o una bottiglia di olio o altri articoli singoli, oppure acquistare solo articoli singoli.

## Capacità e protezione
Capienza utile = volume interno del pacco meno riserva necessaria per protezioni e altri materiali. Parametri configurabili, non fissare ora materiale, percentuale, dimensioni o tariffe. Misurare dimensioni esterne dei prodotti confezionati, peso lordo, orientamenti, fragilità, sovrapposizione, geometria e compatibilità. La somma dei volumi è una stima preliminare, non garanzia di inserimento. Validare con prove fisiche. Riserva protettiva parametrica e raffinabile per articolo/composizione, senza doppio conteggio.
Esempio puramente illustrativo: 30 L interni, 6 L riservati alla protezione, 24 L utili. Ricetta A 6 L + ricetta B 7 L + olio singolo 2 L = 15 L, residuo stimato 9 L. Nessun dato commerciale approvato in questo esempio.
Il backend è autorità per la verifica di capacità, scorte e prezzi; il frontend mostra FillMeter, residuo e motivi di incompatibilità. Impedire conferma di un collo non confezionabile. Se eccede, consentire correzione; eventuale misura alternativa o più colli secondo politica da approvare, mai addebiti o divisione impliciti.

## Impatto sui moduli
- Catalogo/PIM: SKU condivisi, produttore, formato, dimensioni, peso, fragilità, disponibilità, informazioni alimentari e traduzioni.
- Ricette: distinta base versionata con SKU e quantità di confezioni, dosi culinarie separate, preparazione e ingredienti inclusi/esclusi.
- Configuratore/carrello: righe ricetta e articolo singolo nello stesso carrello; espansione ricette in SKU fisici, aggregazione quantità senza eliminare prodotti acquistati due volte; mantenere provenienza delle righe. Aggiornamento capacità a ogni modifica.
- Magazzino/logistica: fabbisogno aggregato per SKU, lotti/scadenze, picking, verifica di confezionamento e protezioni.
- Ordini/checkout: snapshot di composizione, prezzi e regole; rivalidazione server prima del pagamento. Nessuna modifica silenziosa della composizione.
- Frontend/UX, SEO, social, traduzioni e assistenza: rispettare distinzione UPAKK/INT’UPAKK, comunicare libertà di composizione e ingredienti inclusi.
- Core e pagamenti: conservare architettura proprietaria Trasys Web Core e adapter esistenti; non introdurre PrestaShop. Prezzi di ricette, singoli articoli, spedizione e regole multi-collo da definire.

## Stato
Specifica funzionale, non implementazione. Il primo MVP a quattro offerte predefinite e PayPal rimane documentato come stato tecnico precedente; deve evolvere verso questo modello. Nessun cambio a codice, test, configurazione o deploy in questo aggiornamento. In caso di conflitto semantico prevale questa specifica per lo sviluppo futuro.
