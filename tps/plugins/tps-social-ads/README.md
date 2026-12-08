# TPS Social & Ads (Trasys Radar) 0.1.0

Social Connector e Advertising Manager dei siti TPS. Progetto e fasi: [docs/tps/SOCIAL-ADS-CRM.md](../../../docs/tps/SOCIAL-ADS-CRM.md).

## Fase S0 (questa versione)
- Pannello operativo → **Social e Ads**: panoramica dei canali (Facebook, Instagram, Meta Lead Ads, WhatsApp, Meta Ads, TikTok, TikTok Ads, Pinterest, Threads, YouTube Shorts) con fase e stato, lead dal CRM, prerequisiti da preparare.
- **Collegamenti** (solo `social.connect`, password + Authenticator): ID degli account e token di un utente di sistema; il token è cifrato subito (chiave derivata dalla chiave d'istanza) e nel pannello si vedono solo le ultime 4 cifre.
- **Regole di spesa**: tetto mensile del Marketing, tetto per campagna, stop per costo del lead; l'Amministratore operativo non ha tetto. Servizio `social.spend.check` usato dalla fase S4.
- **Registro** dei collegamenti e delle modifiche ai tetti.

Nessuna chiamata alle API dei social in questa versione: pubblicazione (S1), lead (S2), WhatsApp (S3), campagne (S4), TikTok (S5).

## Servizi
| Servizio | Firma |
|---|---|
| `social.channels` | `fn(): array` — stato dei canali, senza token |
| `social.spend.check` | `fn(string $ruolo, bool $permesso, int $centesimi, int $giàApprovatiNelMese): array{ok, reason}` |

Usa `crm.stats` del plugin TPS CRM se acceso; senza CRM funziona lo stesso.

## Tabelle
`twc_p_tps_social_ads_connections|settings|audit` (nei backup del Core).
