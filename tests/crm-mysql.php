<?php
declare(strict_types=1);
// TPS CRM e TPS Social & Ads su MySQL (CI: servizio mysql:8.4): migrazioni ripetibili, indici unici, lead idempotenti,
// ON DUPLICATE KEY delle impostazioni e dei collegamenti, ordinamenti dei compiti, anonimizzazione con CASE.
$p = dirname(__DIR__) . '/tps/plugins';
require "$p/tps-crm/src/Crm.php";
require "$p/tps-social-ads/src/Channels.php";
require "$p/tps-social-ads/src/Store.php";
set_error_handler(static function (int $no, string $msg, string $file, int $line): never { throw new ErrorException($msg, 0, $no, $file, $line); });
function ok(bool $v, string $why): void { if (!$v) throw new RuntimeException('FAIL: ' . $why); }

$pdo = new PDO('mysql:host=127.0.0.1;dbname=twc_ci;charset=utf8mb4', 'twc_ci', 'ci-only-password', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
$ct = static fn(string $n): string => 'twc_p_tps_crm_' . $n;
$st = static fn(string $n): string => 'twc_p_tps_social_ads_' . $n;
foreach (['contacts', 'consents', 'leads', 'activities', 'tasks', 'access_log', 'settings'] as $n) $pdo->exec('DROP TABLE IF EXISTS ' . $ct($n));
foreach (['connections', 'settings', 'audit'] as $n) $pdo->exec('DROP TABLE IF EXISTS ' . $st($n));
TpsCrm::migrate1($pdo, $ct); TpsCrm::migrate1($pdo, $ct); // ripetibile
TpsSocialStore::migrate1($pdo, $st); TpsSocialStore::migrate1($pdo, $st);

$crm = new TpsCrm($pdo, $ct, random_bytes(32));
$a = $crm->upsertLead(['source' => 'meta_lead_ads', 'external_id' => 'lg-1', 'email' => 'Ewa@Example.pl', 'name' => 'Ewa', 'consents' => ['marketing' => true]]);
ok($crm->upsertLead(['source' => 'meta_lead_ads', 'external_id' => 'lg-1', 'email' => 'ewa@example.pl'])['lead'] === $a['lead'], 'idempotenza (source, external_id)');
$dupBlocked = false;
try { $pdo->exec("INSERT INTO twc_p_tps_crm_leads (uuid, contact_id, source, external_id, created_at, updated_at, last_activity_at) VALUES ('x', 1, 'meta_lead_ads', 'lg-1', NOW(), NOW(), NOW())"); } catch (PDOException) { $dupBlocked = true; }
ok($dupBlocked, 'indice unico su (source, external_id)');
$b = $crm->upsertLead(['source' => 'site_form', 'email' => 'ewa@example.pl', 'note' => 'Pacco grande']);
ok($b['lead'] === $a['lead'] && $b['created'] === false, 'stesso contatto, lead aperto riusato');
$id = (int)$crm->leadIdByUuid($a['lead']);
$crm->addTask($id, 'Senza scadenza', null, 1, 1);
$crm->addTask($id, 'Con scadenza', '2026-12-20', 1, 1);
ok($crm->openTasks()[0]['title'] === 'Con scadenza' && count($crm->tasksOf($id)) === 2, 'ordinamento dei compiti (scadenze prima)');
$crm->setSetting('retention_days', '90'); $crm->setSetting('retention_days', '120');
ok($crm->retentionDays() === 120, 'impostazioni ON DUPLICATE KEY');
ok($crm->hasConsent('ewa@example.pl', 'marketing') && count($crm->leads(['stage' => 'open'])) === 1 && $crm->stats()['open'] === 1, 'letture');
$crm->anonymizeContact($crm->contactIdOfLead($id), 1, 'richiesta');
$l = $crm->lead($id);
ok($l['stage'] === 'lost' && $l['lost_reason'] === 'anonimizzato' && $l['contact']['email'] === '' && !$crm->hasConsent('ewa@example.pl', 'marketing'), 'anonimizzazione (ordine delle assegnazioni in MySQL): ' . $l['stage'] . '/' . $l['lost_reason']);
ok($crm->anonymizeStale() === 0, 'conservazione: nulla da fare');

$s = new TpsSocialStore($pdo, $st, random_bytes(32));
$s->connect('facebook', ['page_id' => '1234567'], 'test_' . str_repeat('x', 30), 1);
$s->connect('facebook', ['page_id' => '7654321'], 'test_' . str_repeat('y', 30), 1);
ok($s->channels()['facebook']['fields']['page_id'] === '7654321' && $s->token('facebook') === 'test_' . str_repeat('y', 30), 'collegamento aggiornato (ON DUPLICATE KEY)');
$s->setPolicy(20000, 5000, 300, 1); $s->setPolicy(30000, 5000, 0, 1);
ok($s->policy()['marketing_month_cents'] === 30000 && count($s->auditLog()) === 4, 'regole di spesa e registro');
foreach (['contacts', 'consents', 'leads', 'activities', 'tasks', 'access_log', 'settings'] as $n) $pdo->exec('DROP TABLE IF EXISTS ' . $ct($n));
foreach (['connections', 'settings', 'audit'] as $n) $pdo->exec('DROP TABLE IF EXISTS ' . $st($n));
echo "TPS CRM e TPS Social & Ads su MySQL — OK\n";
