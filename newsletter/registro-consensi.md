# Registro dei testi del consenso alla newsletter

Ogni iscritto ha in `subscribers.consent_version` la versione del testo che ha accettato, con data (`consent_at`) e impronta IP.
Quando cambia il **contenuto** del consenso: nuova versione in `public/api/newsletter.php` (`consent_version` in `upakkNewsletterConfig()`, prima `NL_CONSENT_VERSION`) e nuova riga qui. Le versioni precedenti non si cancellano: sono la prova di cosa ha accettato chi si è iscritto prima.
Il testo mostrato sta in `src/i18n/locales/<lingua>.json` → `newsletter.consent`; la parola di `privacy` diventa il link all'informativa.

## 2026-12-03 (in uso)
Decisione del titolare del 03/12/2026: indicare la newsletter di uPakk.com (il titolare del trattamento resta uPakk – Aloisio sas, indicato nell'informativa).
- it: Acconsento a ricevere la newsletter di uPakk.com. Ho letto l'informativa privacy.
- en: I agree to receive the uPakk.com newsletter. I have read the privacy policy.
- pl: Wyrażam zgodę na otrzymywanie newslettera uPakk.com. Przeczytałem politykę prywatności.

## 2026-12-02
In uso dal 02/12/2026 al 03/12/2026. Il 03/12 (PR #36) corretto solo un punto in più ("l'.informativa"), stessa versione.
- it: Acconsento a ricevere la newsletter di uPakk – Aloisio sas. Ho letto l'informativa privacy.
- en: I agree to receive the uPakk – Aloisio sas newsletter. I have read the privacy policy.
- pl: Wyrażam zgodę na otrzymywanie newslettera uPakk – Aloisio sas. Przeczytałem politykę prywatności.
