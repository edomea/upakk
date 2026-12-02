<?php
declare(strict_types=1);
// TPS Security — ingresso per il TPS Plugin Runtime (twc-plugin-api-1, docs/tps/PLUGIN-RUNTIME.md).
// Finché il runtime non esiste, i Core che lo adottano includono direttamente src/TpsSecurity.php e src/admin.php
// (vedi README, "Integrazione senza runtime"). Questo file non fa nulla se il runtime non lo carica.
require_once __DIR__ . '/TpsSecurity.php';
require_once __DIR__ . '/admin.php';
return static function (object $tps): void {
    // Registrazione prevista: riquadro nella sezione Sicurezza e azioni con ri-autenticazione (password + TOTP).
    $tps->section('security', 'TPS Security — AntiSpam', 'security.manage', static fn() => require __DIR__ . '/admin-view.php');
    foreach (TPS_SECURITY_ACTIONS as $a) {
        $tps->action($a, 'security.manage', static fn(array $post, string $ip) => tpsSecurityAdminHandle(TpsSecurity::fromCore(WEB_CORE_ENVIRONMENT), $a, $post, $ip), reauth: true);
    }
    $tps->service('security.antispam', static fn(string $env) => TpsSecurity::fromCore($env));
};
