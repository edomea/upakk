# TPS Social & Ads (Trasys Radar) 0.2.0

Social Connector e Advertising Manager dei siti TPS. Progetto e fasi: [docs/tps/SOCIAL-ADS-CRM.md](../../../docs/tps/SOCIAL-ADS-CRM.md).

## Fase S0 (questa versione)
- Pannello operativo → **Social e Ads**: panoramica dei canali (Facebook, Instagram, Meta Lead Ads, WhatsApp, Meta Ads, TikTok, TikTok Ads, Pinterest, Threads, YouTube Shorts) con fase e stato, lead dal CRM, prerequisiti da preparare.
- **Collegamenti** (solo `social.connect`, password + Authenticator): ID degli account e token di un utente di sistema; il token è cifrato subito (chiave derivata dalla chiave d'istanza) e nel pannello si vedono solo le ultime 4 cifre.
- **Regole di spesa**: tetto mensile del Marketing, tetto per campagna, stop per costo del lead; l'Amministratore operativo non ha tetto. Servizio `social.spend.check` usato dalla fase S4.
- **Registro** dei collegamenti e delle modifiche ai tetti.

## Fase S1 — Post (0.2.0)
Social e Ads → **Post**: bozza (titolo, pagina del sito, foto, testi per Facebook e Instagram, codice campagna, data) → **Approva** (chi ha `social.publish`) → pubblicazione subito o all'ora scelta (cron orario, ritentativi). UTM automatici. Solo pagine del sito e contenuti propri.

## Fase S4 — Sponsorizzate (0.2.0)
Dal post pubblicato su Facebook → **Sponsorizza questo post**:
1. bozza con budget giornaliero, durata, paesi ammessi (oggi solo **Italia**), età, inizio;
2. **Crea su Meta in pausa**: campagna (traffico), gruppo, creatività che riusa il post, inserzione — nessuna spesa;
3. budget e pubblico **modificabili fino all'avvio** (anche su Meta);
4. **Approva la spesa e avvia** con password + Authenticator, entro i tetti del ruolo;
5. **Ferma subito** in qualsiasi momento; risultati (spesa, impressioni, click) aggiornati ogni giorno o a richiesta.

Ancora da fare: Lead Ads (S2), WhatsApp (S3), TikTok (S5), risultati unificati (S6).

## Servizi
| Servizio | Firma |
|---|---|
| `social.channels` | `fn(): array` — stato dei canali, senza token |
| `social.spend.check` | `fn(string $ruolo, bool $permesso, int $centesimi, int $giàApprovatiNelMese): array{ok, reason}` |

Usa `crm.stats` del plugin TPS CRM se acceso; senza CRM funziona lo stesso.

## Tabelle
`twc_p_tps_social_ads_connections|settings|audit` (nei backup del Core).
