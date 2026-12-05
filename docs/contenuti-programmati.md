# Contenuti programmati (autorizzazione del titolare, 02/12/2026)

Ogni settimana, fino a nuove istruzioni:

- **Mercoledì**: un articolo sulle **tradizioni calabresi** (`sezione: tradizioni`).
- **Venerdì**: una **ricetta** secondo i criteri uPakk.
- **Domenica**: un articolo su un **luogo da visitare in Calabria** (`sezione: luoghi`).

## Criteri comuni

- Dal 03/12/2026 i contenuti stanno nel **TPS Content Editor** (database di www.upakk.com). Si scrivono con una **richiesta all'editor** in `content-requests/`, non più con file Markdown (vedi Procedura). Firma `claude`.
- Italiano come sorgente, poi traduzioni **EN e PL** complete (operazioni `translation`: l'editor completa `kind/lang/source/source_hash`, `machine: true`, `reviewed: false`).
- **Niente doppioni**: controllare prima i contenuti esistenti. Elenco aggiornato: `php scripts/check-content-requests.php --out /tmp/c.json`, poi gli id in `/tmp/c.json`. Oppure `src/content/ricette/` e `src/content/calabria/` finché i Markdown restano.
- **Fatti verificabili**: date, nomi, luoghi e denominazioni (DOP/IGP) controllati su fonti affidabili. Nessuna invenzione di persone, citazioni, chef o produttori. Se un fatto non è certo, si toglie.
- Tono: caldo, concreto, divulgativo; 450–800 parole; titolo ≤ 70 caratteri (articoli ≤ 80), descrizione ≤ 160.
- Collegamenti interni ad almeno 2 pagine esistenti (ricette, schede della dispensa, articoli) con i percorsi della lingua giusta (`/ricette/…`, `/en/recipes/…`, `/pl/przepisy/…`; `/calabria/…`, `/en/calabria/…`, `/pl/kalabria/…`; dispensa `/dispensa/…`, `/en/pantry/…`, `/pl/spizarnia/…`).
- Campo `correlate` con 2–3 contenuti esistenti.
- **Dati strutturati (decisione del titolare, 04/12/2026, valida per tutti i contenuti futuri)**: li genera il tema dai campi dell'editor, non si scrivono a mano. Le ricette espongono `Recipe` con ogni passo `HowToStep` completo di `name`, `text` e `url` (`#passo-N`): ogni passo va scritto come frase autonoma, con un'azione chiara all'inizio, perché la prima frase diventa il suo nome. **Mai** valori inventati o stimati: niente `aggregateRating` o recensioni senza valutazioni reali di clienti, niente `nutrition` senza dati misurati, niente `video` senza un video vero collegato. `check-seo.mjs` blocca la pubblicazione se un passo è incompleto. Dopo una correzione segnalata da Search Console: "Convalida correzione" nel report.
- **Foto**: solo da Wikimedia Commons con licenza CC0, pubblico dominio, CC BY o CC BY-SA (mai NC/ND), aggiunte in `src/data/foto.json` con nome file esatto verificato; altrimenti una foto già presente adatta. Nessuna foto di persone riconoscibili, opere d'arte o loghi.

## Ricetta del venerdì

- Solo ingredienti **a lunga conservazione** (secchi, sottovuoto, in latta, sott'olio/sotto sale, pasta, farine, spezie); in `da_casa` al massimo acqua, sale e facoltativi freschi.
- Tradizione calabrese reale, zona indicata; `ingredienti` con `dispensa:` quando esiste la scheda.
- Corpo: storia, segreto/consigli, varianti, conservazione. Avvertenze per allergie o favismo quando servono.

## Articolo del mercoledì (tradizioni)

Una festa, un rito, un mestiere, una musica, una lingua o un'usanza della Calabria: origine, come si svolge oggi, dove e quando vederla, legame con la cucina se c'è. Rispetto per i riti religiosi.

## Articolo della domenica (luoghi)

Un borgo, una costa, un parco, un sito archeologico o un museo: perché andarci, storia in breve, cosa vedere, quando andare, come arrivare, un piatto o un prodotto tipico del posto (con link alla ricetta o alla scheda se esiste). Orari e prezzi solo se verificati, sempre con l'invito a controllare le fonti ufficiali.

## Rubrica "Percorsi e cucina" (sezione `percorsi`, dal 05/12/2026)

Percorsi enogastronomici richiesti dal titolare: un itinerario in tappe (borghi, vigne, mercati) con i piatti tipici di ogni zona, cosa assaggiare, cosa portare a casa e consigli pratici. Non è un appuntamento settimanale: si pubblica su richiesta.

- `sezione: percorsi` nel portale /calabria/ ("Percorsi e cucina", EN "Food & travel routes", PL "Szlaki i kuchnia").
- Collegamenti alle ricette e alle schede della dispensa della zona; nelle traduzioni EN/PL usare le ricette (slug uguale in tutte le lingue) o l'indice `/en/calabria/` e `/pl/kalabria/`.
- **Chef e ristoratori**: solo persone vere che hanno dato il consenso scritto (nome, foto, testi). Mai inventarli. Finché non ci sono contributi, ogni percorso chiude con l'invito a scrivere a info@upakk.com.
- Le foto dei piatti forniti dagli chef sono loro (`own: true` o caricamento nell'editor), con il credito indicato.

## Procedura (dal 03/12/2026, tramite il TPS Content Editor)

1. Branch `contenuti/AAAA-MM-GG-<slug>` da `main`. Se serve una foto nuova, aggiungerla in `src/data/foto.json` nello stesso branch.
2. Scrivere la richiesta `content-requests/AAAAMMGG-HHMM-<slug>.json` (formato nel [README](../content-requests/README.md)):
   - `"author": "claude"`, `"publish": true`;
   - un'operazione `save` con `data` secondo lo schema del tipo (`backend/content-schemas/<tipo>.schema.json`), `body` in Markdown e `"status": "published"`;
   - due operazioni `translation` (`en`, `pl`).
   Niente file in `src/content/`.
3. Prova e anteprima: `npm install`; `php scripts/check-content-requests.php --out /tmp/anteprima.json` (stesse regole del server); `TPS_CONTENT_SOURCE=export TPS_CONTENT_EXPORT=/tmp/anteprima.json npm run build && node scripts/check-seo.mjs`; poi lo stesso in vetrina, con `PUBLIC_DEPLOY_ENV=production PUBLIC_SITE_MODE=vetrina` davanti a entrambi i comandi. Tutto deve passare.
4. PR con riepilogo e fonti consultate; attendere la CI verde, che prova di nuovo la richiesta.
5. Merge su `main` (autorizzato per i soli contenuti). Il workflow **Contenuti - richieste all'editor** applica la richiesta sul server e avvia da solo la pubblicazione di staging e di www.upakk.com, backup compreso: attendere che entrambi finiscano con successo.
6. Controllare che la pagina risponda su www.upakk.com, che `content-requests/registro.md` riporti la richiesta e aggiornare `docs/HANDOVER.md` (sezione Contenuti pubblicati).

Se un passaggio fallisce o richiede un'autorizzazione non concessa, non forzare: lasciare la PR aperta e segnalarlo al titolare.
