<?php
declare(strict_types=1);
/**
 * TPS CRM (Trasys CRM System, TCRM) — entrypoint del TPS Plugin Runtime.
 * Sezione operativa "CRM" (lead, cronologia, compiti, consensi, privacy), servizi per gli altri plugin
 * (crm.lead.upsert, crm.consent.check, crm.stats) e cron giornaliero di fine conservazione.
 * Progetto: docs/tps/SOCIAL-ADS-CRM.md. I dati personali sono cifrati con una chiave derivata dalla chiave d'istanza (capacità "secrets").
 */
if (!class_exists('TpsCrm', false)) require_once __DIR__ . '/Crm.php';
if (!function_exists('tpsCrmOpRender')) require_once __DIR__ . '/operational.php';

return static function (TwcPluginApi $tps): void {
    $tps->migrate(1, static fn(PDO $db) => TpsCrm::migrate1($db, $tps->table(...)));
    $tps->migrate(2, static fn(PDO $db) => TpsCrm::migrate2($db, $tps->table(...)));
    $tps->migrate(3, static fn(PDO $db) => TpsCrm::migrate3($db, $tps->table(...)));

    $store = static function () use ($tps): TpsCrm {
        static $crm = [];
        if (!isset($crm[$tps->id])) {
            $crm[$tps->id] = new TpsCrm($tps->db(), $tps->table(...), $tps->secretKey('crm.pii'));
            // anagrafica unica dello staff: operatori, commerciali e agenti dal Core (Runtime 1.4)
            $crm[$tps->id]->staff = static fn(array $anyPermission): array => $tps->staff($anyPermission);
        }
        return $crm[$tps->id];
    };

    $tps->opSection('crm', 'CRM', static fn(array $q, array $user): string => tpsCrmOpRender($store(), $q, $user));
    $all = ['crm.view', 'crm.manage', 'crm.leads'];
    $acts = [
        'p_crm_new' => [['crm.manage', 'crm.leads'], false],
        'p_crm_stage' => [$all, false], 'p_crm_note' => [$all, false], 'p_crm_task' => [$all, false], 'p_crm_task_done' => [$all, false],
        'p_crm_appointment' => [$all, false], 'p_crm_appointment_outcome' => [$all, false],
        'p_crm_assign' => [['crm.manage'], false], 'p_crm_agent' => [['crm.manage'], false], 'p_crm_consent' => [['crm.manage'], false],
        'p_crm_company_save' => [['crm.manage'], false], 'p_crm_referent' => [['crm.manage'], false], 'p_crm_config' => [['crm.manage'], false],
        'p_crm_deal' => [$all, false], 'p_crm_tags' => [$all, false], 'p_crm_import' => [['crm.manage'], false],
        'p_crm_erase' => [['crm.manage'], true], 'p_crm_settings' => [['crm.manage'], true], 'p_crm_export' => [['crm.export'], true],
    ];
    foreach ($acts as $name => [$perms, $reauth]) {
        $tps->opAction($name, $perms, static fn(array $post, array $files, array $user): array => tpsCrmOpAction($store(), $name, $post, $user, $files), $reauth);
    }

    // Servizi per gli altri plugin (Social & Ads, Newsletter, E-commerce): nessun accesso diretto alle tabelle del CRM.
    $tps->service('crm.lead.upsert', static fn() => static fn(array $in): array => $store()->upsertLead($in));
    $tps->service('crm.consent.check', static fn() => static fn(string $contact, string $purpose): bool => $store()->hasConsent($contact, $purpose));
    $tps->service('crm.stats', static fn() => static fn(): array => $store()->stats());

    // Ogni notte: i lead non convertiti e fermi oltre il periodo di conservazione diventano anonimi.
    $tps->cron('retention', 'daily', static function () use ($store): void { $store()->anonymizeStale(); });
    // Ogni giorno: i lead fermi oltre i giorni massimi della fase generano un compito per l'agente (una volta per fase).
    $tps->cron('stale', 'daily', static function () use ($store): void { $store()->notifyStale(); });
};
