# Changelog — Tema base TPS

## 0.2.1 — 2026-12-03
- `NewsletterForm`: il link all'informativa sostituisce la parola nel testo del consenso, senza punto in più ("Ho letto l'informativa privacy."; prima "l'.informativa"). Cambia l'HTML delle pagine con il modulo (voluto).

## 0.2.0 — 2026-12-03
Tema riutilizzabile: un nuovo progetto cambia solo stile e contenuti.
- Nome del pacchetto `@edomea/tps-theme` (lo scope coincide con il proprietario del repository, richiesto da GitHub Packages).
- Integrazione Astro (`integration.mjs`) con alias `@project/...` verso `src/` del progetto; configurazione `defineTheme()` (`config.ts`).
- Motore lingue `createI18n()` (`i18n/`): lingue attive, indirizzi localizzati, dizionari con ripiego, formattazione.
- Spostati nel tema da uPakk: layout `Base` (marchio, menu e piè di pagina ora da configurazione), `Photo`, `Icon`, `NewsletterForm`, `lib/photos`, stili di base; viste `Blog`, `Post`, `Newsletter`, `Credits`.
- Nuovi: viste `Landing`, `TextPage` (con slot `intro`), `NotFound`; `lib/content` (racconti tradotti), `lib/seo` (robots.txt, sitemap multilingua).
- `TOKENS.md`: design token documentati.
- Progetto di partenza `tps/themes/tps-starter` compilato in CI; workflow `tps-theme.yml` con pubblicazione su GitHub Packages da tag.
- uPakk: pagine identiche (prova "HTML identico", vetrina e staging).

## 0.1.0 — 2026-12-02
- Pacchetto creato nel repository master; contratto dei contenuti 1.0.0 (mattoni comuni, blog, traduzioni, `tpsType()`).
- uPakk usa il contratto in `src/content.config.ts` (nessuna differenza nelle pagine, verificato con la prova "HTML identico").
