# Statistiche di visita: Matomo (scelta e configurazione)

## Scelta: Matomo, senza GA4

| | Matomo self-hosted | GA4 |
|---|---|---|
| Dove stanno i dati | sul nostro hosting cPanel | server Google (USA) |
| Cookie | nessuno (`disableCookies`) | sì, servono banner e consenso |
| Dati persi | solo chi si esclude o invia GPC/DNT | tutti quelli che rifiutano il banner, spesso la maggioranza da social |
| Campagne UTM e community | sì, `utm_campaign` + `utm_term` | sì |
| API per il Lead Hunter | Reporting API con token di sola lettura | Data API con service account |
| Costo | gratis (hosting già pagato) | gratis |

Per un marchio nuovo che vende in quattro paesi UE, con traffico che arriva soprattutto dai social, conta misurare **tutte** le visite senza un banner di consenso. Conta anche non avere trasferimenti extra UE da spiegare nell'informativa. GA4 si riconsidera solo se si attivano Google Ads, per importare le conversioni. Fino ad allora tenere due strumenti vorrebbe dire due numeri diversi per la stessa cosa.

Per SEO e query di ricerca resta **Search Console**, che non usa cookie sul sito.

## Come funziona sul sito

- `public/stats-v1.js` si carica solo se la build ha `PUBLIC_MATOMO_URL` (https, slash finale) e `PUBLIC_MATOMO_SITE_ID`. Senza queste variabili il sito resta com'è oggi e l'informativa non cambia.
- Niente cookie. Non misura nulla con Global Privacy Control, con Do Not Track o se il visitatore preme «Non misurare le mie visite» nel riquadro cookie. La scelta è salvata solo nel browser.
- L'URL registrato conserva solo i parametri di campagna (`utm_*`, `pk_*`): token PayPal, ID ordine e altri parametri non arrivano mai a Matomo. Del referrer resta solo il sito d'origine, es. `https://www.facebook.com/`. Social Studio e backend sono esclusi.
- Con Matomo attivo, banner e informativa privacy (5 lingue) mostrano il testo sulla misura anonima. Le traduzioni sono automatiche e vanno riviste insieme al resto dell'informativa.
- Test: `node scripts/test-stats.mjs`.

## Installazione (una volta, da cPanel)

1. Crea il sottodominio `stats.upakk.com` con SSL (AutoSSL) e installa Matomo da **Softaculous** in quella cartella, con un database dedicato.
2. Aggiungi il sito `https://upakk.com` (e, se serve, uno separato per `https://staging.upakk.com`). Annota l'ID sito.
3. In *Amministrazione → Privacy*:
   - Anonimizza dati: maschera **2 byte** dell'IP, sostituisci lo User ID con uno pseudonimo, non usare la geolocalizzazione con l'IP completo.
   - Supporta Do Not Track: attivo.
   - Elimina i log grezzi più vecchi di **13 mesi** e i report più vecchi di **25 mesi**.
   - *Privacy → Compliance*: lancia il controllo CNIL e applica le impostazioni proposte. L'esenzione dal consenso della CNIL richiede tra l'altro niente Visitor Log/Profile e niente e-commerce: gli ordini li contiamo dal nostro backend, non in Matomo.
4. *Amministrazione → Sistema → Impostazioni generali*: disattiva Visitor Log e Visitor Profile.
5. Crea l'utente `leadhunter-reader` con permesso **sola visualizzazione** sul sito e genera un token di autenticazione. Servirà al Lead Hunter.
6. Su GitHub:
   - **variabili del repository** (*Settings → Secrets and variables → Actions → Variables*, come `PUBLIC_WHATSAPP`): `PUBLIC_MATOMO_URL=https://stats.upakk.com/` e `PUBLIC_MATOMO_SITE_ID=<id>`. La build del sito non usa l'environment, quindi le variabili d'environment non le vedrebbe.
   - secret `MATOMO_TOKEN` nell'environment `cpanel-upakk` (il token del punto 5)

Al deploy successivo la misura parte.

## Da verificare prima della produzione

- Revisione legale dell'informativa per i quattro paesi. La base giuridica scelta è il legittimo interesse, con opposizione semplice. Le autorità UE non hanno posizioni identiche sulla misura senza consenso, e la stessa Matomo consiglia una verifica caso per caso.
- Registro dei trattamenti: aggiungere «statistiche di visita (Matomo, self-hosted)».
