# Anagrafica prodotti via GitHub

Prodotti (`products/<id>.json`), box (`boxes/<id>.json`) e foto (`images/<id>-<n>.jpg`) del sito, nel **contratto prodotti TPS v1**.

**Prima di toccare questi file leggi la linea guida tassativa: [docs/tps/PUBBLICAZIONI.md](../docs/tps/PUBBLICAZIONI.md).** Le regole più importanti:
- Repository pubblico: mai costi, fornitori, note interne, lotti o dati personali. Quei dati si inseriscono solo dalla dashboard.
- I dati veri si copiano dall'etichetta. I dati di fantasia sono ammessi solo con `"demo": true`, che vale solo sullo staging.
- Un id non cambia mai.

Controllo locale: `php backend/tools/catalog-run.php check catalog`. Dopo il merge, il deploy di staging carica i file nell'anagrafica e aggiorna lo shop.

I file attuali sono **dati di prova** (07/12/2026): 46 prodotti e 14 box, uno per ogni ricetta del sito più un aperitivo, per provare carrello e collegamenti sito ↔ shop.
