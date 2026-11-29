# Tema PrestaShop uPakk (child di Hummingbird)

Tema figlio per PrestaShop 9.1+ con Hummingbird come genitore. Cambia solo marchio, token, font e componenti condivisi `up-*`; template e logica restano quelli di Hummingbird, aggiornabili.

## Contenuto

| Percorso | Cosa fa |
|---|---|
| `config/theme.yml` | `parent: hummingbird`, asset caricati dopo quelli del genitore. |
| `templates/_partials/helpers.tpl` | `renderLogo` usa il master `upakk-logo.svg` (non il logo caricato da Back Office). |
| `templates/_partials/head.tpl` | Favicon SVG dal master, apple-touch-icon, theme-color Paper. |
| `assets/css/tokens.css` | Copia identica di `src/styles/tokens.css` (controllata da `npm run check:brand`). |
| `assets/css/upakk.css` | Variabili Bootstrap 5.3 → token uPakk, H1–H4 in Roboto, PackCard, checkout, SizeSelector, FillMeter, riepilogo. |
| `assets/fonts/` | Roboto, Plus Jakarta Sans e Fraunces (SIL OFL, licenze incluse), serviti in locale. |
| `assets/js/upakk.js` | FillMeter (soglie 80/100%) e SizeSelector accessibile. Nessun prezzo o capacità nel codice. |

## Installazione (staging)

1. Hummingbird compatibile con la versione di PrestaShop installata deve essere presente in `/themes/hummingbird`.
2. Copiare questa cartella in `/themes/upakk`.
3. Back Office → Aspetto → Tema e logo: attivare **uPakk**. Svuotare la cache.
4. Verificare in staging: header con logo master, titoli in Roboto (DevTools → Computed → font), pulsanti Peperoncino, focus Mare, schede prodotto, checkout. Da verificare in particolare che con `use_parent_assets: true` gli asset dichiarati vengano serviti dalla cartella del figlio.

## Lingue e paesi

Il tema non contiene testi fissi oltre ai messaggi del configuratore, già tradotti in italiano, inglese, spagnolo, francese e polacco (`assets/js/upakk.js`, scelti dall'attributo `lang` della pagina). Per il negozio multilingua:

1. Back Office → Internazionale → Localizzazione: importare i pacchetti di lingua **Italiano, English, Español, Français, Polski** e attivarli. Italiano lingua predefinita.
2. Internazionale → Traduzioni: verificare le traduzioni del tema `upakk` e dei moduli (le stringhe di Hummingbird sono già tradotte dai pacchetti ufficiali).
3. Prodotti e categorie: i testi dei pacchi in EN/ES/FR/PL sono già pronti in `src/i18n/locales/*.json` (chiave `catalog`) e vanno importati nei campi per lingua.
4. Internazionale → Località → Paesi: attivare **Belgio, Lussemburgo, Spagna, Polonia** e associarli alla zona del vettore InPost. Le tariffe e i tempi per la Polonia vanno verificati con InPost prima della vendita.

## Configuratore

Il markup del configuratore arriverà dal modulo (da sviluppare). Contratto per lo stile:

```html
<div class="up-sizes" role="radiogroup" aria-label="Misura del pacco">
  <button type="button" class="up-size" role="radio" aria-checked="false" data-size="regular">Regular</button>
  <button type="button" class="up-size" role="radio" aria-checked="false" data-size="medium">Medium</button>
  <button type="button" class="up-size" role="radio" aria-checked="true" data-size="xl">XL</button>
</div>
<div class="up-meter" data-up-meter data-fill="62" data-packs="1">
  <div class="up-meter-head"><span>Spazio nel pacco</span><span data-up-meter-value></span></div>
  <div class="up-meter-track"><div class="up-meter-fill"></div></div>
  <p class="up-meter-msg"></p>
</div>
```

Dopo ogni modifica al carrello il modulo chiama `upakk.meter.update(el, percentuale, colli)` con valori calcolati dal backend. L'evento `upakk:size` segnala la misura scelta.
