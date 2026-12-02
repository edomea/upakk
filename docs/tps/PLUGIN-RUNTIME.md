# TPS Plugin Runtime — progetto (twc-plugin-api-1)

Stato: **progetto** del 02/12/2026 (chat UPAKK, Developer Master). Da implementare nel Core.
Oggi il Plugin Manager (`backend/plugin-manager.php`) verifica la firma, installa i pacchetti in stato inattivo e li rimuove, ma **non esegue mai codice dei plugin**. Questo documento definisce come eseguirli.

## Decisioni

- **Backup resta nel Core** (decisione del titolare 02/12/2026, 17:12). È infrastruttura: deve proteggere anche gli aggiornamenti dei plugin e del Core stesso, quindi non può dipendere da un plugin. La chiave di ripristino, le impostazioni (`backup.enc`) e il formato degli archivi non cambiano.
- Primo plugin eseguito: **TPS Content Editor**. Poi SEO Manager.
- Onestà sul modello di sicurezza: i plugin PHP girano con gli stessi privilegi del Core (PHP non offre una sandbox affidabile). La sicurezza viene da: **firma** del pacchetto, **gate del Developer Master** prima della firma, **capacità dichiarate** approvate dall'amministratore, **isolamento degli errori**, **quarantena automatica**. Nessun plugin di terzi non firmato.

## Ciclo di vita

```
pacchetto firmato ─► installato (disabled/) ─► attivato (packages/) ─► caricato a ogni richiesta del pannello
                                          ▲                │
                                          └── disattivato ◄┘  (o quarantena automatica dopo un crash)
```

- **Attivazione / disattivazione**: azioni del pannello con password + TOTP; la schermata mostra le capacità richieste dal manifest e l'amministratore le approva. Audit in `twc_security_audit`.
- **Integrità**: all'installazione si registra lo SHA-256 di ogni file in `.twc-state.json`; prima del caricamento il runtime ricontrolla i file (con cache per mtime/dimensione). File alterati → plugin non caricato, avviso nel pannello.
- **Quarantena automatica**: prima di includere l'entrypoint il runtime scrive un marcatore `loading-<id>`; se la richiesta muore (errore fatale), alla richiesta successiva trova il marcatore e disattiva il plugin (`quarantined`), mostrando l'avviso. Eccezioni ed errori catturabili (`Throwable`, `ParseError`) vengono isolati per plugin senza fermare il pannello.
- **Compatibilità**: manifest con `api: twc-plugin-api-1` e `requires_core: ">=0.2.0"`; versione non compatibile → non attivabile.

## Contratto (manifest `twc-plugin.json`)

```json
{
  "id": "tps-content-editor",
  "name": "TPS Content Editor",
  "version": "0.1.0",
  "api": "twc-plugin-api-1",
  "requires_core": ">=0.2.0",
  "entrypoint": "src/plugin.php",
  "capabilities": ["db.own-tables", "panel.section", "panel.action", "cron", "http.outbound", "export.public"],
  "permissions": {"content.edit": "Modificare contenuti", "content.publish": "Pubblicare"}
}
```

L'entrypoint restituisce una funzione che riceve l'API del Core:

```php
<?php
return static function (TwcPluginApi $tps): void {
    $tps->section('content', 'Contenuti', 'content.edit', fn(TwcPluginView $v) => /* render */);
    $tps->action('content_save', 'content.edit', fn(TwcPluginRequest $r) => /* ... */, reauth: false);
    $tps->action('content_publish', 'content.publish', fn(TwcPluginRequest $r) => /* ... */, reauth: true);
    $tps->cron('daily', fn() => /* ... */);
    $tps->migrate(1, fn(PDO $db) => $db->exec('CREATE TABLE IF NOT EXISTS ' . $tps->table('content') . ' (...)'));
};
```

## API del Core verso i plugin (`TwcPluginApi`)

| Metodo | Capacità | Note |
|---|---|---|
| `section(id, label, permission, render)` | `panel.section` | voce di menu nel pannello; il Core applica RBAC, CSRF, layout e CSP |
| `action(name, permission, handler, reauth)` | `panel.action` | POST gestito dal Core: CSRF sempre, password + TOTP se `reauth` |
| `table(name)` | `db.own-tables` | restituisce `twc_p_<id>_<name>`; i plugin usano solo tabelle col proprio prefisso (controllato dal gate, incluso nei backup del Core perché inizia con `twc_`) |
| `migrate(version, fn)` | `db.own-tables` | migrazioni numerate, eseguite una volta, prima di un backup automatico |
| `db()` | `db.own-tables` | PDO del Core |
| `settings()` | — | impostazioni cifrate con la chiave d'istanza (`plugins/data/<id>.enc`) |
| `cron(name, fn)` | `cron` | eseguito dal dispatcher unico `tools/cron.php` (una sola riga di cron per tutti i plugin) |
| `http()` | `http.outbound` | client HTTPS del Core (solo https, timeout, niente redirect) |
| `mail(to, subject, text)` | `mail` | SMTP del Core |
| `audit(event, outcome)` | — | registro di sicurezza del Core |
| `asset(path)` | — | URL di un file in `assets/` servito da `backend/plugin-asset.php` (estensioni ammesse, `nosniff`, cache con hash) |
| `export(name, fn)` | `export.public` | dati letti dalla build Astro tramite endpoint con token (es. contenuti pubblicati) |
| `hook(event, fn)` | — | eventi del Core: `before_update`, `after_publish`, `user_disabled` |

Permessi nuovi dichiarati dal plugin entrano nel catalogo RBAC del Core; il Core decide quali ruoli li ricevono (editor, autore, revisore…).

## Distribuzione dei plugin ufficiali

- Sorgente: `tps/plugins/<id>/` nel repository (decisione del titolare: Core e plugin custoditi in edomea/upakk).
- Workflow **"TPS - rilascio plugin"**: test del plugin, test di compatibilità col Core, pacchetto zip, firma Ed25519 con chiave privata conservata come segreto GitHub (mai nel repository), pubblicazione come artefatto/release.
- Installazione sul portale: dal pannello (caricamento zip + firma) oppure dal workflow di pubblicazione, che copia i pacchetti firmati nella cartella privata e li fa verificare al Plugin Manager. In entrambi i casi la firma è verificata con `plugins-signing-public.key`.
- Prima di ogni attivazione, aggiornamento o migrazione di un plugin: **backup automatico del Core** (se configurato e fallisce, l'operazione si ferma).

## Piano di implementazione

1. `backend/plugin-runtime.php`: caricamento dei plugin attivi, integrità, marcatori di crash, isolamento errori, registro di sezioni/azioni/cron/hook.
2. Plugin Manager: hash per file all'installazione, attivazione/disattivazione/quarantena, migrazioni.
3. Pannello: elenco con stato, capacità, attiva/disattiva (password + TOTP), avvisi di quarantena; voci di menu dei plugin.
4. `tools/cron.php` dispatcher + riga cron unica (workflow del portale).
5. `plugin-asset.php`.
6. Workflow di rilascio firmato + chiave di firma (segreto GitHub da creare; chiave pubblica nella cartella privata).
7. Plugin di prova `tps-hello` (sezione, azione, tabella, cron) per i test di integrazione; poi TPS Content Editor.
8. Test: caricamento, firma alterata, file alterato dopo l'installazione, crash → quarantena, eccezione isolata, permessi RBAC, CSRF/reauth, migrazioni idempotenti, cron.
