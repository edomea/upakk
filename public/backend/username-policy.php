<?php
declare(strict_types=1);
// Regola unica per i nomi utente (stessa espressione dei controlli server: /^[A-Za-z0-9_.-]{3,64}$/D).
// te() arriva da i18n.php, caricato dalle pagine che disegnano i moduli (qui non va incluso: index.php lo carica con require).
const TWC_USERNAME_HTML_PATTERN='[A-Za-z0-9_.\-]{3,64}';
const TWC_USERNAME_RULE='Da 3 a 64 caratteri. Ammessi: lettere senza accenti (A-Z, a-z), numeri (0-9), punto (.), trattino (-) e underscore (_). Non ammessi: spazi, @ (quindi non l\'indirizzo email), lettere accentate e altri simboli. Esempi: techadmin, mario.rossi, store_manager-01.';
const TWC_USERNAME_TITLE='3-64 caratteri: lettere senza accenti, numeri, punto, trattino, underscore. No spazi, no @.';
const TWC_USERNAME_ERROR='Nome utente non valido. Da 3 a 64 caratteri: lettere senza accenti, numeri, punto, trattino e underscore. Non sono ammessi spazi, @ (non usare l\'email), lettere accentate e altri simboli.';

/** Attributi HTML per il campo nome utente (controllo nel browser identico a quello del server). */
function usernameInputAttrs(): string {
 return ' pattern="'.htmlspecialchars(TWC_USERNAME_HTML_PATTERN,ENT_QUOTES).'" minlength="3" maxlength="64" title="'.te(TWC_USERNAME_TITLE).'" aria-describedby="username-rules" spellcheck="false" autocapitalize="none"';
}
/** Testo delle regole mostrato sotto il campo. */
function usernameRulesHtml(): string {
 return '<small class="field-rules" id="username-rules">'.te(TWC_USERNAME_RULE).'</small>';
}
