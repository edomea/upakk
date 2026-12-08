<?php
declare(strict_types=1);
/**
 * TPS Social & Ads (Trasys Radar) — Social Connector e Advertising Manager, entrypoint del TPS Plugin Runtime.
 * Fase S0: sezione operativa "Social e Ads" con canali, collegamenti cifrati (password + Authenticator), regole di spesa e registro;
 * servizi social.channels e social.spend.check. Pubblicazione (S1), lead (S2), WhatsApp (S3), campagne (S4), TikTok (S5) nelle fasi successive.
 * Progetto: docs/tps/SOCIAL-ADS-CRM.md. Il CRM è un plugin separato (tps-crm): qui si usa solo il suo servizio, se acceso.
 */
if (!class_exists('TpsSocialChannels', false)) require_once __DIR__ . '/Channels.php';
if (!class_exists('TpsSocialStore', false)) require_once __DIR__ . '/Store.php';
if (!function_exists('tpsSocOpRender')) require_once __DIR__ . '/operational.php';

return static function (TwcPluginApi $tps): void {
    $tps->migrate(1, static fn(PDO $db) => TpsSocialStore::migrate1($db, $tps->table(...)));

    $store = static function () use ($tps): TpsSocialStore {
        static $s = [];
        return $s[$tps->id] ??= new TpsSocialStore($tps->db(), $tps->table(...), $tps->secretKey('social.tokens'));
    };

    $tps->opSection('social', 'Social e Ads', static function (array $q, array $user) use ($tps, $store): string {
        $stats = $tps->lookup('crm.stats');
        return tpsSocOpRender($store(), $q, $user, is_callable($stats) ? $stats : null);
    });
    foreach (['p_soc_connect', 'p_soc_disconnect', 'p_soc_policy'] as $name) {
        $tps->opAction($name, ['social.connect'], static fn(array $post, array $files, array $user): array => tpsSocOpAction($store(), $name, $post, $user), true);
    }

    // Servizi per gli altri plugin e per le fasi successive (nessun token esce dal plugin).
    $tps->service('social.channels', static fn() => static fn(): array => $store()->channels());
    $tps->service('social.spend.check', static fn() => static fn(string $role, bool $hasPermission, int $amountCents, int $monthApprovedCents): array
        => TpsSocialStore::canApproveSpend($store()->policy(), $role, $hasPermission, $amountCents, $monthApprovedCents));
};
