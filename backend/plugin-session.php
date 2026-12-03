<?php
declare(strict_types=1);
/**
 * Sessione di gestione dei plugin (decisione del titolare, 03/12/2026).
 * Entrando nella sezione Plugin si chiedono password e codice Authenticator una sola volta; poi tutte le operazioni di
 * gestione (attiva, interruttori, aggiorna, quarantena, pacchetti) funzionano senza ripeterli. La sessione si chiude dopo
 * 15 minuti senza attività nella sezione (e comunque con la sessione del pannello: logout, scadenza, 8 ore).
 * Le azioni proprie dei plugin che chiedono la riautenticazione (es. cancellazione di un iscritto) restano invariate.
 */
const TWC_PLUGIN_SESSION_IDLE = 900;

function twcPluginSessionOpen(?int $now = null): bool
{
    $seen = $_SESSION['plugin_mgmt_seen'] ?? null;
    return is_int($seen) && $seen > ($now ?? time()) - TWC_PLUGIN_SESSION_IDLE;
}

/** Apre o prolunga la sessione (solo dopo password + TOTP corretti, o mentre è ancora aperta). */
function twcPluginSessionTouch(?int $now = null): void { $_SESSION['plugin_mgmt_seen'] = $now ?? time(); }

function twcPluginSessionClose(): void { unset($_SESSION['plugin_mgmt_seen'], $_SESSION['plugin_unlock_until']); }

/** Ora di chiusura se non si fa nulla (per il pannello). */
function twcPluginSessionUntil(): int { return (int)($_SESSION['plugin_mgmt_seen'] ?? 0) + TWC_PLUGIN_SESSION_IDLE; }
