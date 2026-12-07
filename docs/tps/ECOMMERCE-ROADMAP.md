# TPS E-commerce — Roadmap

Versione 1.0 · 06/12/2026 · Base `main` @ `eeb5d13`. Decisioni: [decisioni del 06/12/2026](#0-decisioni-di-partenza). Stato: **proposta approvata nelle linee guida, fasi da avviare una alla volta**.

TPS E-commerce è l'e-commerce comune dei siti TPS: PHP sul TPS Core, su cPanel, come plugin. Il primo sito è uPakk. In futuro diventerà la parte online di **TMP** (Trasys Market Place, derivato da EMP, licenza AGPL-3.0). Oggi non si realizzano né TMP vendor né TMP multivendor: si fanno solo le scelte che evitano di rifare il lavoro dopo.

---

## 0. Decisioni di partenza

- Scartati Medusa (server Node, PostgreSQL e Redis fuori da cPanel) e PrestaShop (secondo tema, secondo pannello, logiche uPakk da riscrivere).
- I Core non si uniscono: EMP Core (negozio, LAN, offline) e TPS Core (web, cPanel) restano separati.
- `edomea/upakk` è il repository master. Dopo uPakk si apre il progetto di migrazione di Edomea su TPS e TMP (negozi, casse, scontrini, magazzino).
- Il configuratore del pacco, le spedizioni InPost con la mappa dei punti di ritiro, l'anagrafica con lotti e scadenze e il pagamento PayPal ci sono già: il resto si costruisce sopra.

## 1. Principi validi in ogni fase

**Predisposizione per TMP**
1. Ogni ordine, giacenza e documento porta il punto vendita (`store_id`; `0` = non identificato, mai attribuito a un negozio reale), il venditore (`seller_id`, oggi sempre il titolare del sito) e il canale (online, negozio, social, WhatsApp).
2. Identificativi globali (UUID) per clienti, ordini, resi e documenti, oltre ai codici leggibili.
3. Tracciabilità di ogni modifica: chi, quando, valore prima e dopo. Nessuna modifica anonima.
4. Scambi con altri sistemi solo via API, con operazioni idempotenti. Nessun modulo scrive nelle tabelle di un altro.
5. Un solo "padrone" del catalogo per installazione. Su uPakk è l'anagrafica TPS.

**Catalogo e sito (decisione del titolare, 06/12/2026, vale per tutti i siti TPS)**
1. **Editor degli articoli dell'e-commerce**: un prodotto creato senza foto (con l'icona al posto dell'immagine) si completa dopo dall'editor. Elenco dei prodotti "senza foto", foto caricate o scelte dalla stessa galleria dell'editor dei contenuti (testo alternativo, autore, permesso di pubblicazione), varianti create dall'Image Optimizer.
2. **Loop sito ↔ shop**: ogni modifica di un prodotto (foto, nome, varianti, disponibilità) si propaga da sola alla scheda, all'elenco dello shop, ai box e a ricette e articoli collegati, senza ripubblicare tutto il sito. Il collegamento è nel Core e nell'e-commerce comune, non nel tema del singolo sito ([correlazioni sito ↔ shop](../shop-correlazioni.md), PR #121). Stato 07/12/2026: motore comune nel tema TPS (`commerce/`), contratto prodotti uguale per tutti i siti con campi aggiuntivi per sito (`site.json`), prezzi e disponibilità letti dal vivo.
3. **Due modalità di inserimento** (07/12/2026): via GitHub (normale: chat e provider pubblicano file `catalog/` e richieste all'editor, regole tassative in [PUBBLICAZIONI.md](PUBBLICAZIONI.md)) e manuale dagli editor (solo emergenza, da riportare nel repository).

**Sicurezza e protezione dei dati dei clienti** (dettaglio in §3)
1. Si raccoglie solo ciò che serve: ogni campo ha uno scopo scritto e un tempo di conservazione.
2. I dati personali sono cifrati nel database, mai nei log, mai nel repository pubblico, mai sullo staging.
3. Le categorie particolari di dati (salute, religione e simili, art. 9 GDPR) **non si raccolgono**.
4. Le carte di pagamento non passano mai dal nostro server: le gestisce PayPal.
5. Lo staff vede i dati dei clienti solo per il proprio ruolo, con password e Authenticator, e ogni consultazione resta registrata.

---

## 2. Fasi

Le stime sono giorni di lavoro effettivo, sviluppo e test compresi. Si aggiungono i collaudi del titolare su staging. Ogni fase è una o più PR con CI verde, merge commit e pubblicazione; poi DEVELOPMENT-LOG, HANDOVER e ROADMAP aggiornati.

| Fase | Contenuto | Stima | Dipende da |
|---|---|---|---|
| **F0** | Fondamenta: protezione dei dati e modello dati predisposto per TMP | 4–5 gg | — |
| **F1** | Ordini completi | 5–7 gg | F0 |
| **F2** | Tasse, ricevute e fatture | 7–10 gg | F1, commercialista |
| **G1** | **Controllo prima della vendita reale** di uPakk | 2 gg | F0–F2 |
| **F3** | Resi e rimborsi | 3–4 gg | F1 |
| **F4** | Account cliente | 5–6 gg | F0 |
| **F5** | Sconti | 3–4 gg | F1 |
| **F6** | Valute (złoty) | 1–2 gg | F2 |
| **F7** | Estrazione del plugin `tps-commerce` (ROADMAP #6) | 4–6 gg | F1–F6 |

Totale **34–46 giorni di lavoro, circa 7–9 settimane**. Prima vendita reale di uPakk dopo **F0 + F1 + F2 + G1: circa 4 settimane**.

### F0 — Fondamenta (protezione dei dati e modello)
- **Inventario dei dati personali**: ogni campo con scopo, base giuridica, chi lo vede e quanto si conserva. Va in `docs/tps/ECOMMERCE-DATI-PERSONALI.md` e serve anche per il registro dei trattamenti del titolare.
- **Cassaforte dei dati**: un unico servizio di cifratura per campo, con chiave dedicata all'e-commerce, separata da `app.key`, versionata per poterla ruotare. Per cercare (ordini di un cliente) si usa un'impronta con chiave segreta (HMAC dell'email normalizzata), mai il dato in chiaro. Gli ordini già esistenti si migrano alla nuova chiave senza perdite.
- **Registro degli accessi ai dati**: chi ha aperto quale ordine o cliente, quando e perché (export, stampa, assistenza).
- **Ruoli**: nuovi permessi `commerce.orders.view`, `commerce.customers.view`, `commerce.customers.export`, `commerce.refund`, assegnati ai ruoli esistenti. Le azioni più delicate (export, rimborsi, cancellazione di dati) richiedono di nuovo il codice Authenticator.
- **Log puliti**: nei log solo identificativi, mai email, telefono, indirizzi o nomi. Un controllo nei test cerca dati personali nei messaggi di log.
- **Staging senza dati reali**: lo Staging → Live non copia mai le tabelle dell'e-commerce. Lo staging usa solo clienti di prova; un controllo blocca indirizzi email reali fuori da un elenco di prova.
- **Modello dati predisposto per TMP**: `store_id`, `seller_id`, `channel`, UUID su ordini, righe, clienti e documenti.
- Test: cifratura e decifratura, rotazione della chiave, impronte, permessi, assenza di dati personali nei log, migrazione degli ordini esistenti.

### F1 — Ordini completi
- **Ordine a passaggi con annullamento**: prenotazione dei lotti (in ordine di scadenza), pagamento, conferma, creazione della spedizione. Se un passaggio fallisce, si annullano i precedenti: si liberano i lotti e si annulla o rimborsa il pagamento.
- **Registro dei passaggi** in dashboard, con stato, errore e pulsante "Riprova". Notifica allo staff se un ordine resta bloccato.
- **Nessun doppione**: chiave di idempotenza su creazione ordine, webhook PayPal e spedizione InPost.
- **Stati**: creato, pagato, in preparazione, spedito, pronto al ritiro, consegnato, annullato, rimborsato. Le transizioni sono controllate e tracciate.
- **Email al cliente** in 5 lingue: conferma, spedizione, pronto al ritiro. Senza dati superflui (niente telefono completo né indirizzo del punto ripetuti oltre il necessario).
- **Schermata ordini** per lo staff: elenco filtrabile, scheda ordine con dati in chiaro solo per chi ha il permesso, packing list e scarico dei lotti.
- Coordinamento con la chat Logistica per InPost.

### F2 — Tasse, ricevute e fatture
- **IVA**: aliquota per prodotto dall'anagrafica, IVA scorporata in carrello, ordine e documenti. Per le vendite a distanza nell'UE si applica il regime indicato dal commercialista (soglia OSS, aliquote del paese del cliente): le regole sono una configurazione, non codice fisso.
- **Ricevuta d'ordine** in PDF nella lingua del cliente.
- **Fattura elettronica su richiesta**: dati fiscali raccolti solo se il cliente la chiede (codice fiscale o partita IVA, codice SDI o PEC), cifrati. Emissione tramite il programma di fatturazione scelto, via API. Registro dei corrispettivi.
- Conservazione dei documenti fiscali per il periodo previsto dalla legge (da confermare con il commercialista).
- **Decisioni del titolare**: regime IVA per l'estero, programma di fatturazione, chi emette i documenti.

### G1 — Controllo prima della vendita reale (uPakk)
Senza tutte le voci la produzione resta spenta:
1. Test automatici e collaudo manuale di un ordine completo (pagamento, spedizione, annullamento, rimborso) in sandbox.
2. Controllo di sicurezza: intestazioni HTTP, CSRF, limiti di richieste, AntiSpam, permessi, cifratura, log puliti, backup cifrato verificato con ripristino di prova.
3. Testi legali nelle lingue attive: informativa privacy, condizioni di vendita, diritto di recesso, cookie. Revisione di un professionista.
4. Nomine dei fornitori che trattano dati per conto del titolare (hosting, email, programma di fatturazione) e verifica dei titolari autonomi (PayPal, InPost).
5. Procedura per le violazioni di dati: chi avvisare e come, entro 72 ore.
6. PayPal e InPost in produzione, credenziali solo nella cartella privata del server.

### F3 — Resi e rimborsi
- Richiesta di reso dal link nell'email o dall'account, con motivo; approvazione o rifiuto dallo staff.
- Rimborso totale o parziale via PayPal dalla dashboard, con conferma Authenticator. Le eccezioni al recesso per gli alimentari si applicano secondo le condizioni di vendita.
- Merce rientrata: di nuovo in giacenza oppure scartata, con movimento sul lotto.
- Nota di credito collegata alla fattura, se c'era.

### F4 — Account cliente
- Registrazione facoltativa: l'acquisto senza account resta possibile.
- Accesso con password (Argon2id, regole minime, blocco dopo troppi tentativi) oppure link via email. "Accedi con Google" più avanti (ROADMAP 5g).
- Area cliente: ordini, documenti, resi, punto di ritiro preferito, lingua.
- **Diritti GDPR self-service**: scaricare i propri dati (JSON e PDF), correggerli, cancellare l'account. Gli ordini restano solo per gli obblighi fiscali, separati dal profilo, e i dati non necessari si cancellano o si rendono anonimi.
- Consensi separati e registrati con data e testo: newsletter, profilazione (spenta di default). Revoca con un clic.
- Sessioni sicure: cookie `HttpOnly`, `Secure`, `SameSite`; scadenza; chiusura di tutte le sessioni al cambio password.
- I clienti sono separati dallo staff, ma nell'archivio utenti unico del Core.

### F5 — Sconti
- Codici sconto in percentuale, a importo fisso o con spedizione gratis; validità, limiti d'uso totali e per cliente, minimo d'ordine.
- Sconto di benvenuto per gli iscritti alla newsletter, senza collegare il codice all'email in chiaro.
- Protezione dai tentativi di indovinare i codici (limiti di richieste).

### F6 — Valute
- Prezzi indicativi in złoty con il cambio BCE del giorno; incasso in euro. L'incasso in złoty è un'opzione successiva, +2 giorni.

### F7 — Plugin `tps-commerce`
- Estrazione in `tps/plugins/` di `tps-commerce`, `tps-catalog`, `tps-configurator`, `tps-shipping`, `tps-payment`, con manifest, test, changelog e `.htaccess`.
- Installabile su un altro Core TPS dal pannello. uPakk passa a usare i plugin come qualunque sito.
- Contratto API documentato (catalogo, giacenze per punto vendita, ordini, clienti) come base per il futuro collegamento con EMP e TMP.

---

## 3. Protezione dei dati dei clienti — riferimento

> Indicazioni tecniche, non parere legale. Base giuridica, tempi di conservazione e testi vanno confermati con un consulente privacy e con il commercialista.

### Cosa si raccoglie e cosa no
| Dato | Perché | Come è protetto | Conservazione (proposta) |
|---|---|---|---|
| Nome, email, telefono | ordine, avvisi del corriere | cifrati; email anche come impronta per la ricerca | durata dell'account, poi quanto serve agli obblighi fiscali |
| Punto di ritiro o indirizzo | consegna | cifrato | come l'ordine |
| Dati di fatturazione (CF/P.IVA, SDI/PEC) | solo se il cliente chiede la fattura | cifrati | periodo legale dei documenti fiscali |
| Storico ordini | contratto, obblighi fiscali, assistenza | dati personali cifrati, importi in chiaro | periodo legale; poi anonimizzato |
| Consensi | prova del consenso | testo, data e versione | finché vale il consenso più il periodo di prova |
| Dati di pagamento | — | **mai raccolti** (PayPal) | — |
| Allergie, intolleranze, esigenze religiose | — | **mai raccolti**: le informazioni sugli allergeni stanno sulle schede prodotto, non sul cliente | — |
| Note libere dell'ordine | — | **non previste**. Se servissero: campo breve con avviso di non scrivere dati personali | — |

### Misure tecniche
- **Cifratura**: libsodium (già in uso negli ordini); chiave dell'e-commerce nella cartella privata (0600), fuori dal web e dal repository, inclusa nel backup cifrato.
- **Backup**: cifrati con chiave pubblica; la chiave di ripristino è offline presso il titolare (già attivo per www). Prova di ripristino prima del lancio e poi periodica.
- **Accessi dello staff**: password e Authenticator, permessi minimi, registro delle consultazioni, export solo con conferma e motivazione.
- **Applicazione**: HTTPS, CSRF, controllo dell'origine, limiti di richieste, AntiSpam (Turnstile), intestazioni di sicurezza, nessun dato personale negli URL.
- **Fornitori**: elenco di chi riceve dati e perché, con il relativo accordo; minimizzazione dei dati inviati a PayPal, InPost e programma di fatturazione.
- **Ambienti**: nessun dato reale su staging, in CI, nei test o nella documentazione. La CI controlla già segreti e domini; si aggiunge il controllo sui dati personali.
- **Incidenti**: procedura scritta, registro delle violazioni, notifica al Garante entro 72 ore quando dovuta.

### Diritti degli interessati
Accesso ed esportazione, rettifica, cancellazione (con le eccezioni degli obblighi fiscali), opposizione al marketing, revoca dei consensi: dall'area cliente o su richiesta a info@upakk.com, con risposta entro un mese.

---

## 4. Decisioni aperte del titolare
1. Regime IVA per le vendite all'estero e programma di fatturazione (commercialista).
2. Consulente privacy per i testi legali e i tempi di conservazione.
3. Se dopo F2 lanciare uPakk subito (ordini senza account) o aspettare l'account cliente (F4).
