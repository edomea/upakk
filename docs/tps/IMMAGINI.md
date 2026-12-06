# Foto leggere: contratto "images.variants" del TPS Core

Versione 1 — 06/12/2026. Vale per tutti i progetti TPS. Il plugin ufficiale che crea le varianti è
[`tps-image-optimizer`](../../tps/plugins/tps-image-optimizer/README.md).

## Convenzione dei nomi

Accanto a ogni foto originale `<cartella>/<nome>.<jpg|jpeg|png|webp>` le **varianti responsive** sono:

| File | Contenuto |
|---|---|
| `<nome>-<w>.webp` | WebP largo `<w>` px (da 2 a 4 cifre) |
| `<nome>-<w>.avif` | AVIF largo `<w>` px, solo se il server lo sa scrivere |

Regole delle varianti:
- sono sempre più strette dell'originale;
- **l'originale non si tocca mai**: se una compressione non va, si cancella la variante e si rigenera.

Chi le crea:
- **foto Wikimedia in `/foto/`**: la build (`scripts/fetch-photos.mjs`);
- **foto caricate nell'editor (`/media/`)** e **foto dei prodotti** (`<privato>/catalog/media/`): un plugin con la capacità `images.variants`.

## Cosa fa il Core (`backend/image-variants.php`)

- **Usa le varianti solo se**:
  - un plugin con la capacità `images.variants` è acceso (non spento, non in quarantena);
  - il file esiste, non è vuoto, non è un collegamento e non è più vecchio dell'originale.

  Un `<source>` che punta a un file inesistente rompe la foto, perché il browser non torna al JPG. Con il plugin spento il sito è identico a prima.
- **Export** (`TpsContentStore::mediaExport`): ogni foto dell'editor con le dimensioni porta `srcset` (WebP) e `avif`, con elementi `{w, src}`. I campi sono facoltativi e restano fuori dal checksum.
- **Pagine generate dal Core** (`TpsPageGenerator::photoForm`): le forme dei frammenti foto hanno le versioni:
  - `<forma>-ss`: `<picture>` con WebP;
  - `<forma>-ss-avif`: AVIF, poi WebP, poi l'`<img>` originale.

  Questo vale per le foto dell'editor e per quelle Wikimedia con `srcset` nel manifesto. I modelli nascono da `components/Photo.astro` (`lib/model.ts`, `PHOTO_FORMS`).
- **Shop**:
  - `api.php?action=catalog` aggiunge `img_variants` (`{file: [larghezze WebP]}`);
  - `api.php?action=img&f=<file>&w=<larghezza>` serve la variante WebP, ma solo se esiste ed è nell'elenco.
- **Dopo un caricamento** (editor, anagrafica prodotti): `TpsImageVariants::notify()` chiama il servizio `images.optimize` del plugin, così le varianti sono pronte prima della pubblicazione. Un errore non blocca il caricamento: ci riprova il cron.
- **Foto cancellata**: il Core cancella anche le sue varianti (`TpsImageVariants::remove`).

## Tema (`tps/themes/tps-base`)

- `Photo.astro` mette `<picture>` solo quando ci sono varianti WebP. L'ordine è:
  1. `<source type="image/avif">`, se presente;
  2. `<source type="image/webp">`;
  3. l'`<img>` originale con `width`, `height`, `loading` e `fetchpriority`.
- `photos.ts` passa `srcset`/`avif` dell'export per le foto dell'editor, con `mediaUrl()`: sullo staging le varianti seguono `PUBLIC_MEDIA_ORIGIN` come l'originale.

## Per un nuovo plugin che crea varianti

- Dichiarare la capacità `images.variants` nel manifest.
- Scrivere le varianti con questi nomi, in modo atomico: file temporaneo nella stessa cartella, poi `rename`. Data mai più vecchia dell'originale.
- Offrire il servizio `images.optimize`, cioè `fn(string $file): array`. Deve rispondere in pochi secondi e rifiutare i file fuori dalle cartelle che gestisce.
