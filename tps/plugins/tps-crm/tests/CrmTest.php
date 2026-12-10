<?php
declare(strict_types=1);
// TPS CRM: attivazione nel runtime, chiave derivata (Runtime 1.3), lead idempotenti e deduplicati, cifratura, consensi,
// fasi, compiti, visibilità per ruolo, sezione e azioni operative, servizi per gli altri plugin, anonimizzazione.
$repo = dirname(__DIR__, 4);
require $repo . '/backend/plugin-runtime.php';
require $repo . '/backend/rbac-core.php';
set_error_handler(static function (int $no, string $msg, string $file, int $line): never { throw new ErrorException($msg, 0, $no, $file, $line); });
function cok(bool $v, string $why): void { if (!$v) throw new RuntimeException('FAIL: ' . $why); }
function cfails(callable $f, string $why, string $contains = ''): void {
    try { $f(); } catch (Throwable $e) { if ($contains === '' || str_contains($e->getMessage(), $contains)) return; throw new RuntimeException("FAIL: $why (motivo diverso: {$e->getMessage()})"); }
    throw new RuntimeException('FAIL (accettato): ' . $why);
}

cok(trim((string)file_get_contents(dirname(__DIR__) . '/.htaccess')) === 'Require all denied', 'cartella del plugin mai raggiungibile dal web');
$home = sys_get_temp_dir() . '/tps-crm-' . bin2hex(random_bytes(4));
$priv = "$home/private"; $core = "$home/site/backend/plugins";
mkdir($priv, 0700, true); mkdir($core, 0755, true);
file_put_contents("$priv/app.key", base64_encode(random_bytes(32)));
$src = dirname(__DIR__); $dst = "$core/tps-crm";
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $f) {
    $rel = substr($f->getPathname(), strlen($src) + 1);
    if (str_starts_with($rel, 'tests') || str_ends_with($rel, '.md')) continue;
    $t = "$dst/$rel"; $f->isDir() ? mkdir($t, 0755, true) : (is_dir(dirname($t)) || mkdir(dirname($t), 0755, true)) && copy($f->getPathname(), $t);
}
file_put_contents("$dst/.twc-files.json", json_encode(['files' => TwcRuntime::hashTree($dst)]));
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
// anagrafica dello staff del Core (Runtime 1.4): unica fonte di operatori, commerciali e agenti
$pdo->exec('CREATE TABLE twc_pending_accounts (id INTEGER PRIMARY KEY, username TEXT NOT NULL, email TEXT NOT NULL, role_id TEXT NOT NULL, created_at TEXT NOT NULL)');
$pdo->exec('CREATE TABLE twc_staff_state (account_id INTEGER PRIMARY KEY, status TEXT NOT NULL)');
foreach ([[2, 'antonio', 'operational_admin'], [7, 'paola', 'operational_admin'], [9, 'giulia', 'marketing'], [21, 'marco', 'salesperson'], [31, 'rocco', 'sales_agent'], [32, 'nino', 'sales_agent'], [40, 'eva', 'editor']] as [$i, $u, $r])
    $pdo->exec("INSERT INTO twc_pending_accounts VALUES ($i, '$u', '$u@example.it', '$r', '2026-12-01 00:00:00')");
$pdo->exec("INSERT INTO twc_staff_state VALUES (32, 'suspended')");
$rt = fn() => new TwcRuntime($priv, $core, $pdo, '0.2.0', ['login', 'logout']);

try {
    $r = $rt(); $r->boot();
    cok($r->plugins['tps-crm']['status'] === 'disabled' && $r->compatibility($r->plugins['tps-crm']['manifest']) === '', 'installato spento e compatibile (capacità secrets riconosciuta)');
    $r->activate('tps-crm');
    $r = $rt(); cok($r->boot() === [], 'caricato senza problemi');
    cok(isset($r->opSections['crm'], $r->opActions['p_crm_new'], $r->opActions['p_crm_erase']), 'sezione e azioni operative');
    cok($r->opActions['p_crm_erase']['reauth'] === true && $r->opActions['p_crm_settings']['reauth'] === true && $r->opActions['p_crm_note']['reauth'] === false, 'password + Authenticator solo per cancellazione e impostazioni');

    $upsert = $r->resolve('crm.lead.upsert');
    $check = $r->resolve('crm.consent.check');
    $stats = $r->resolve('crm.stats');
    cok(is_callable($upsert) && is_callable($check) && is_callable($stats), 'servizi per gli altri plugin');

    // ---------------------------------------------------------------- lead
    $a = $upsert(['source' => 'meta_lead_ads', 'external_id' => 'lg-1001', 'name' => 'Anna Kowalska', 'email' => ' Anna.K@Example.PL ', 'phone' => '0048 600 100 200',
        'lang' => 'PL', 'country' => 'pl', 'campaign' => 'Pacco XL Natale', 'consents' => ['marketing' => true, 'profiling' => false], 'consent_version' => 'meta-2026-12']);
    cok($a['created'] === true && preg_match('/^[0-9a-f-]{36}$/', $a['lead']) === 1, 'lead creato con UUID');
    $again = $upsert(['source' => 'meta_lead_ads', 'external_id' => 'lg-1001', 'email' => 'anna.k@example.pl']);
    cok($again['created'] === false && $again['lead'] === $a['lead'], 'webhook ripetuto: nessun doppione');
    $b = $upsert(['source' => 'ctwa', 'phone' => '+48600100200', 'note' => 'Vorrei il pacco con i legumi']);
    cok($b['created'] === false && $b['lead'] === $a['lead'] && $b['contact'] === $a['contact'], 'stesso telefono: richiesta aggiunta al lead aperto');
    cfails(fn() => $upsert(['source' => 'site_form', 'name' => 'Senza recapiti']), 'serve email o telefono', 'almeno');
    cfails(fn() => $upsert(['source' => 'piccione', 'email' => 'x@y.it']), 'fonte sconosciuta', 'fonte');
    cfails(fn() => $upsert(['source' => 'site_form', 'email' => 'non-una-email']), 'email non valida', 'email');
    cfails(fn() => $upsert(['source' => 'site_form', 'email' => 'x@y.it', 'consents' => ['salute' => true]]), 'finalità non prevista', 'finalità');

    // cifratura: niente dati personali in chiaro nel database
    $dump = '';
    foreach (['contacts', 'activities', 'leads', 'consents'] as $t) foreach ($pdo->query('SELECT * FROM twc_p_tps_crm_' . $t)->fetchAll(PDO::FETCH_ASSOC) as $row) $dump .= json_encode($row);
    foreach (['Kowalska', 'example.pl', '600100200', 'legumi'] as $pii) cok(!str_contains(strtolower($dump), strtolower($pii)), "dato in chiaro nel database: $pii");

    $crmKey = (new TwcPluginApi('tps-crm', ['capabilities' => ['secrets']], null, "$priv/plugin-data"))->secretKey('crm.pii');
    $crm = new TpsCrm($pdo, fn(string $n) => 'twc_p_tps_crm_' . $n, $crmKey);
    $other = new TwcPluginApi('tps-social-ads', ['capabilities' => ['secrets']], null, "$priv/plugin-data");
    cok(strlen($crmKey) === 32 && $crmKey === (new TwcPluginApi('tps-crm', ['capabilities' => ['secrets']], null, "$priv/plugin-data"))->secretKey('crm.pii'), 'chiave di 32 byte, stabile');
    cok($other->secretKey('crm.pii') !== $crmKey && $other->secretKey('a1') !== $other->secretKey('a2'), 'plugin e scopi diversi, chiavi diverse');
    cfails(fn() => (new TwcPluginApi('x', ['capabilities' => []], null, "$priv/plugin-data"))->secretKey('a1'), 'capacità secrets obbligatoria', 'capacità');
    $leadId = $crm->leadIdByUuid($a['lead']);
    $lead = $crm->lead($leadId);
    cok($lead['contact']['email'] === 'anna.k@example.pl' && $lead['contact']['phone'] === '+48600100200' && $lead['contact']['name'] === 'Anna Kowalska' && $lead['contact']['country'] === 'PL', 'decifratura e normalizzazione');
    cok(TpsCrm::maskEmail('anna.k@example.pl') === 'a•••@example.pl' && str_ends_with(TpsCrm::maskPhone('+48600100200'), '200'), 'mascheramento');

    // consensi
    cok($check('anna.k@example.pl', 'marketing') === true && $check('+48 600 100 200', 'marketing') === true, 'consenso marketing (email e telefono)');
    cok($check('anna.k@example.pl', 'profiling') === false && $check('anna.k@example.pl', 'whatsapp') === false && $check('nessuno@x.it', 'marketing') === false, 'consensi negati o mai chiesti');
    $crm->setConsent($lead['contact']['id'], 'marketing', false, 'manual', '2026-12-08', 7);
    cok($check('anna.k@example.pl', 'marketing') === false, 'revoca: vale la riga più recente');
    cok(count($pdo->query("SELECT * FROM twc_p_tps_crm_consents WHERE purpose='marketing'")->fetchAll()) === 2, 'storico dei consensi conservato');

    // fasi, note, compiti
    $crm->setStage($leadId, 'contacted', 7);
    $crm->addNote($leadId, 'Chiamata: preferisce il locker di Varsavia', 7, 'call');
    $task = $crm->addTask($leadId, 'Inviare il link del pacco', '2026-12-10T10:30', 7, 7);
    cok($crm->openTasks()[0]['due_at'] === '2026-12-10 09:30:00', 'scadenza da ora di Roma a UTC');
    cfails(fn() => $crm->setStage($leadId, 'vinto', 7), 'fase sconosciuta', 'fase');
    cfails(fn() => $crm->addNote($leadId, '   ', 7), 'nota vuota', 'vuota');
    cok($crm->completeTask($task, 7) === $leadId && $crm->openTasks() === [], 'compito completato');
    $kinds = array_column($crm->timeline($leadId), 'kind');
    foreach (['system', 'message', 'stage', 'call', 'task', 'consent'] as $k) cok(in_array($k, $kinds, true), "cronologia: $k");
    $crm->setStage($leadId, 'customer', 7);
    cok($crm->lead($leadId)['closed_at'] !== null, 'cliente: lead chiuso');
    $c = $upsert(['source' => 'site_form', 'email' => 'anna.k@example.pl']);
    cok($c['created'] === true && $c['contact'] === $a['contact'], 'nuova richiesta dopo la chiusura: nuovo lead, stesso contatto');

    // visibilità per ruolo
    $can = static fn(string $role) => static fn(string $p): bool => roleAllows($role, $p);
    $sales = ['id' => 21, 'username' => 'marco', 'role' => 'salesperson', 'csrf' => 'x', 'can' => $can('salesperson')];
    $mkt = ['id' => 9, 'username' => 'giulia', 'role' => 'marketing', 'csrf' => 'x', 'can' => $can('marketing')];
    $leadC = $crm->leadIdByUuid($c['lead']);
    cok(TpsCrm::canSee($crm->lead($leadC), $mkt) && !TpsCrm::canSee($crm->lead($leadC), $sales), 'commerciale: non vede i lead non suoi');
    $crm->assign($leadC, 21, 9);
    cok(TpsCrm::canSee($crm->lead($leadC), $sales), 'commerciale: vede i lead assegnati');
    cok(operationalSectionAllowed('marketing', 'crm') && operationalSectionAllowed('salesperson', 'crm') && operationalSectionAllowed('operational_admin', 'crm') && !operationalSectionAllowed('editor', 'crm') && !operationalSectionAllowed('cashier', 'crm'), 'chi apre la sezione CRM');

    // sezione e azioni operative
    $html = $r->run('tps-crm', $r->opSections['crm']['render'], ['tab' => 'lead'], $mkt);
    cok(str_contains($html, 'a•••@example.pl') && !str_contains($html, 'anna.k@example.pl'), 'elenco con recapiti mascherati');
    $html = $r->run('tps-crm', $r->opSections['crm']['render'], ['tab' => 'lead', 'id' => (string)$leadC], $mkt);
    cok(str_contains($html, 'anna.k@example.pl') && str_contains($html, 'Cronologia'), 'scheda con dati in chiaro');
    cok((int)$pdo->query("SELECT COUNT(*) FROM twc_p_tps_crm_access_log WHERE action='view' AND user_id=9")->fetchColumn() === 1, 'apertura della scheda registrata');
    $html = $r->run('tps-crm', $r->opSections['crm']['render'], ['tab' => 'lead'], $sales);
    cok(str_contains($html, 'Vedi solo i lead assegnati a te') && substr_count($html, '?section=crm&amp;tab=lead&amp;id=') === 1, 'commerciale: elenco dei soli lead assegnati');
    $html = $r->run('tps-crm', $r->opSections['crm']['render'], ['tab' => 'lead', 'id' => (string)$leadId], $sales);
    cok(str_contains($html, 'non è assegnato a te') && !str_contains($html, 'anna.k@example.pl'), 'commerciale: niente scheda di lead non suoi');
    $act = fn(string $name, array $post, array $u) => $r->run('tps-crm', $r->opActions[$name]['handler'], $post, [], $u);
    cfails(fn() => $act('p_crm_note', ['lead' => (string)$leadId, 'text' => 'x'], $sales), 'azione su lead non assegnato', 'non assegnato');
    $res = $act('p_crm_new', ['kind' => 'person', 'r1_name' => 'Luca', 'r1_phone' => '+39 333 1234567', 'source' => 'store', 'consent_whatsapp' => '1', 'consent_version' => 'negozio-1', 'assign_me' => '1', 'lang' => 'it', 'country' => 'it'], $sales);
    cok(str_contains($res['notice'], 'creato') && str_starts_with($res['query'], 'tab=lead&id='), 'nuovo lead dal pannello');
    $newId = (int)substr($res['query'], strlen('tab=lead&id='));
    cok((int)$crm->lead($newId)['owner_id'] === 21 && $check('+393331234567', 'whatsapp'), 'assegnato al commerciale, consenso WhatsApp registrato');
    $act('p_crm_stage', ['lead' => (string)$newId, 'stage' => 'lost', 'reason' => 'Prezzo'], $sales);
    cok($crm->lead($newId)['stage'] === 'lost' && $crm->lead($newId)['lost_reason'] === 'Prezzo', 'fase dal pannello');
    cfails(fn() => $act('p_crm_settings', ['retention_days' => '5'], $mkt), 'conservazione minima 30 giorni', 'periodo');
    $act('p_crm_settings', ['retention_days' => '400'], $mkt);
    cok($crm->retentionDays() === 400, 'impostazione salvata');

    $s = $stats();
    cok($s['stages']['customer'] === 1 && $s['stages']['lost'] === 1 && $s['open'] === 1 && !str_contains(json_encode($s), 'example'), 'statistiche senza dati personali: ' . json_encode($s));

    // cancellazione su richiesta e conservazione
    $act('p_crm_erase', ['lead' => (string)$newId, 'confirm' => 'yes'], $mkt);
    $gone = $crm->lead($newId);
    cok($gone['contact']['anonymized_at'] !== null && $gone['contact']['phone'] === '' && !$check('+393331234567', 'whatsapp'), 'contatto cancellato su richiesta');
    cok(implode('', array_column($crm->timeline($newId), 'body')) === '', 'testi della cronologia cancellati');
    $later = new TpsCrm($pdo, fn(string $n) => 'twc_p_tps_crm_' . $n, $crmKey, fn(): int => time() + 401 * 86400);
    $d = $later->upsertLead(['source' => 'newsletter', 'email' => 'fresco@example.it']);
    cok($later->anonymizeStale() === 0, 'contatto con un lead cliente o recente: conservato');
    $pdo->exec("UPDATE twc_p_tps_crm_leads SET stage='customer' WHERE stage<>'customer' AND id=" . (int)$later->leadIdByUuid($d['lead']));
    $pdo->exec("UPDATE twc_p_tps_crm_contacts SET updated_at='2020-01-01 00:00:00'");
    $pdo->exec("UPDATE twc_p_tps_crm_leads SET last_activity_at='2020-01-01 00:00:00' WHERE contact_id=(SELECT contact_id FROM twc_p_tps_crm_leads WHERE id=$leadC) ");
    cok($later->anonymizeStale() === 0, 'Anna è stata cliente: conservata');
    $pdo->exec("UPDATE twc_p_tps_crm_leads SET stage='lost', last_activity_at='2020-01-01 00:00:00' WHERE id=" . (int)$later->leadIdByUuid($d['lead']));
    cok($later->anonymizeStale() === 1, 'lead non convertito e fermo oltre la conservazione: anonimo');

    // lookup tra plugin: servizio assente = null, mai un errore
    $api = $r->plugins['tps-crm']['api'];
    cok($api->lookup('crm.stats') !== null && $api->lookup('non.esiste') === null && $api->lookup('NO!') === null, 'lookup dei servizi');

    $r->deactivate('tps-crm');
    $r = $rt(); $r->boot();
    cok(!isset($r->opSections['crm']) && $r->resolve('crm.lead.upsert') === null, 'plugin spento: sezione e servizi spariscono');
    echo "TPS CRM: lead, cifratura, consensi, fasi, compiti, ruoli, pannello, servizi e conservazione — OK\n";
} finally {
    exec('rm -rf ' . escapeshellarg($home));
}
