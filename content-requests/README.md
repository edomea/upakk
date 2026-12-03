# Richieste al TPS Content Editor

Canale con cui **Claude** (redazione: articoli programmati, traduzioni) e **SEO Autopilot** (campi SEO, dati di visibilità) scrivono nell'editor senza toccare i Markdown.

1. Si aggiunge un file `content-requests/AAAAMMGG-HHMM-<descrizione>.json` su `main` (commit o PR).
2. Il workflow **Contenuti - richieste all'editor** lo applica sul server (cPanel, nessun indirizzo pubblico) in un'unica transazione: un errore = nessuna modifica, e il file resta per la correzione.
3. Se la richiesta riesce il file viene rimosso e l'esito resta nel registro `content-requests/registro.log`. Con `"publish": true` riparte la pubblicazione di staging e di www.upakk.com (backup compreso).

```json
{
  "author": "claude",
  "note": "Venerdì: nuova ricetta",
  "publish": true,
  "ops": [
    {"op": "save", "type": "ricette", "slug": "...", "data": {...}, "body": "markdown", "status": "published"},
    {"op": "translation", "type": "ricette", "slug": "...", "lang": "en", "data": {"title": "...", "description": "..."}, "body": "..."},
    {"op": "seo", "type": "ricette", "slug": "...", "lang": "en", "fields": {"title": "...", "description": "..."}},
    {"op": "observe", "type": "ricette", "slug": "...", "lang": "it", "kind": "ranking", "source": "openseo", "on": "2026-12-04", "metrics": {"query": "...", "position": 7.2}},
    {"op": "rename", "type": "ricette", "from": "...", "to": "..."},
    {"op": "rollback", "type": "ricette", "slug": "...", "revision": 3}
  ]
}
```

- `data` segue lo schema del tipo (`backend/content-schemas/<tipo>.schema.json`); corpo solo Markdown, niente HTML.
- Stati: `draft` (visibile solo sullo staging, anteprima), `published`, `scheduled` + `publish_at` (ora UTC; il cron del Core la pubblica, poi serve una pubblicazione del sito).
- Traduzioni: `kind`, `lang`, `source` e `source_hash` li completa l'editor con l'impronta corrente dell'originale. `machine` vale `true` di default, `reviewed` `false`.
- SEO Autopilot (`"author": "autopilot"`) può usare solo `seo`, `observe` e `rollback`.
- Ogni operazione diventa una revisione firmata e annullabile (`rollback`).
