# Roadmap TPS dal punto di vista di uPakk (Developer Master)

Regole: [TPS Core Shared Rules v1.1](tps/TPS-CORE-SHARED-DEVELOPMENT-RULES.md). Tutto ciò che segue è **proposta o attività da svolgere**, salvo dove indicato come verificato.

## Priorità

| # | Attività | Dipende da | Stato |
|---|---|---|---|
| 1 | Inventario verificabile del Core in `backend/` e confronto commit per commit con `Trasys-it/fotovoltaico-pro` (regole §4, §13) | accesso in lettura ai repository Trasys-it | da fare |
| 2 | Classificazione definitiva Core / plugin / personalizzazioni (oggi solo preliminare in HANDOVER) | 1 | da fare |
| 3 | Decisione sulla sorgente ufficiale del Core (`tps-core` proposto) e congelamento delle varianti | 1, 2, titolare | da decidere |
| 4 | **TPS Master Validator** (gate automatico, §14.2) | 3, permessi tra `edomea` e `Trasys-it` | progettato, non implementato |
| 5 | TPS Editor Plugin: validazione su uPakk del prototipo FVP (`feature/fvp-phase3-pages-editor`, PR #56) | 3, 4 | da fare |
| 6 | Estrazione dei plugin nati in uPakk (E-commerce, Product, Configurator, Payment, Shipping, Social; Newsletter da valutare) | 3, 4, contratto plugin | da fare |

## Piano di attuazione del gate (TPS Master Validator) — proposta

Requisito vincolante: approvazione tecnica **autonoma** di uPakk sulle modifiche condivise; nessun bypass; nessuna autoapprovazione da commento AI o da check modificabile dalla PR.

1. **Verifiche preliminari (nessun costo, nessuna modifica)**: quali repository esistono in `Trasys-it`; se `edomea` e `Trasys-it` possono condividere un'app GitHub; disponibilità di branch protection e required checks sui piani attuali; quote di minuti CI (repository pubblici vs privati).
2. **Contratto di report**: file JSON firmato legato allo SHA del candidato (esito APPROVATO/RESPINTO/BLOCCATO, versione delle regole, elenco controlli con evidenze, versioni delle dipendenze).
3. **Due livelli di job** nella sorgente comune:
   - *non privilegiato* (`pull_request`, nessun segreto, nessun token di scrittura): build, lint, test unitari e integrati, compatibilità Core/plugin, migrazioni su database sintetico, prova su un'istanza uPakk di test con dati sintetici e sugli altri Template interessati;
   - *attestazione* (identità attendibile del Master, es. GitHub App con permessi minimi `checks:write` + `contents:read`, regole del validator in un repository/branch non modificabile dai Contributor): legge gli artefatti del job non privilegiato, applica la policy ed emette il check obbligatorio.
4. **Protezioni**: required check del validator su `main` della sorgente comune; qualsiasi push sul candidato o sulla base invalida l'esito.
5. **Eccezioni**: sicurezza, identità, dati, contratti incompatibili, policy del validator, operazioni distruttive o spese → autorizzazione esplicita del titolare.
6. **Collaudo** del validator stesso con PR di prova (una da approvare, una da respingere, una con accessi insufficienti → BLOCCATO).

Autorizzazioni necessarie prima di attivarlo: creazione/scelta dei repository, installazione dell'app GitHub, modifica delle protezioni dei branch, eventuale uso di minuti CI a pagamento. **Budget extra zero** finché il titolare non decide diversamente.
