<?php
declare(strict_types=1);
// TPS CRM 0.3 — pipeline: lead fermi (giorni massimi per fase, compito all'agente), valore / probabilità / chiusura prevista
// e previsione pesata, bacheca con trascinamento, etichette, import CSV ed export CSV (password + Authenticator, motivo, registro).
$repo = dirname(__DIR__, 4);
require $repo . '/backend/plugin-runtime.php';
require $repo . '/backend/rbac-core.php';
set_error_handler(static function (int $no, string $msg, string $file, int $line): never { throw new ErrorException($msg, 0, $no, $file, $line); });
function pok(bool $v, string $why): void { if (!$v) throw new RuntimeException('FAIL: ' . $why); }
function pfails(callable $f, string $why, string $contains = ''): void {
    try { $f(); } catch (Throwable $e) { if ($contains === '' || str_contains($e->getMessage(), $contains)) return; throw new RuntimeException("FAIL: $why (motivo diverso: {$e->getMessage()})"); }
    throw new RuntimeException('FAIL (accettato): ' . $why);
}

$home = sys_get_temp_dir() . '/tps-crm-pipe-' . bin2hex(random_bytes(4));
$priv = "$home/private"; $core = "$home/site/backend/plugins";
mkdir($priv, 0700, true); mkdir($core, 0755, true);
file_put_contents("$priv/app.key", random_bytes(32));
$src = dirname(__DIR__); $dst = "$core/tps-crm";
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $f) {
    $rel = substr($f->getPathname(), strlen($src) + 1);
    if (str_starts_with($rel, 'tests') || str_ends_with($rel, '.md')) continue;
    $t = "$dst/$rel"; $f->isDir() ? mkdir($t, 0755, true) : (is_dir(dirname($t)) || mkdir(dirname($t), 0755, true)) && copy($f->getPathname(), $t);
}
file_put_contents("$dst/.twc-files.json", json_encode(['files' => TwcRuntime::hashTree($dst)]));
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE twc_pending_accounts (id INTEGER PRIMARY KEY, username TEXT NOT NULL, email TEXT NOT NULL, role_id TEXT NOT NULL, created_at TEXT NOT NULL)');
$pdo->exec('CREATE TABLE twc_staff_state (account_id INTEGER PRIMARY KEY, status TEXT NOT NULL)');
foreach ([[2, 'antonio', 'operational_admin'], [9, 'giulia', 'marketing'], [31, 'rocco', 'sales_agent']] as [$i, $u, $r])
    $pdo->exec("INSERT INTO twc_pending_accounts VALUES ($i, '$u', '$u@example.it', '$r', '2026-12-01 00:00:00')");
$rt = fn() => new TwcRuntime($priv, $core, $pdo, '0.2.0', ['login', 'logout']);
$can = static fn(string $role) => static fn(string $p): bool => roleAllows($role, $p);
$u = static fn(int $id, string $name, string $role) => ['id' => $id, 'username' => $name, 'role' => $role, 'csrf' => 'c', 'can' => $can($role)];
$admin = $u(2, 'antonio', 'operational_admin'); $mkt = $u(9, 'giulia', 'marketing'); $rocco = $u(31, 'rocco', 'sales_agent');
define('TPS_CRM_TEST_UPLOADS', true);

try {
    $r = $rt(); $r->boot(); $r->activate('tps-crm');
    $r = $rt(); pok($r->boot() === [], 'CRM 0.3 caricato (migrazioni 1, 2 e 3)');
    $act = fn(string $name, array $post, array $usr, array $files = []) => $r->run('tps-crm', $r->opActions[$name]['handler'], $post, $files, $usr);
    $render = fn(array $q, array $usr) => $r->run('tps-crm', $r->opSections['crm']['render'], $q, $usr);
    pok($r->opActions['p_crm_export']['reauth'] === true && $r->opActions['p_crm_export']['permissions'] === ['crm.export'], 'export: solo crm.export con password + Authenticator');
    pok($r->opActions['p_crm_import']['permissions'] === ['crm.manage'], 'import: solo crm.manage');
    $now = time();
    $crm = new TpsCrm($pdo, fn(string $n) => 'twc_p_tps_crm_' . $n, (new TwcPluginApi('tps-crm', ['capabilities' => ['secrets']], null, "$priv/plugin-data"))->secretKey('crm.pii'), static function () use (&$now): int { return $now; });
    $crm->staff = static fn(array $p): array => (new TwcPluginApi('tps-crm', ['capabilities' => ['staff.read']], $pdo, "$priv/plugin-data"))->staff($p);

    // migrazione 3 idempotente
    TpsCrm::migrate3($pdo, fn(string $n) => 'twc_p_tps_crm_' . $n);

    // valore, chiusura prevista ed etichette dal modulo "Nuovo lead"
    $act('p_crm_new', ['kind' => 'company', 'co_name' => 'Hotel Capo Colonna', 'co_city' => 'Crotone', 'r1_name' => 'Laura Greco', 'r1_email' => 'laura@capocolonna.example', 'source' => 'agent', 'stage' => 'new',
        'agent' => '31', 'value' => '2.500,00', 'expected_close' => '2027-01-31', 'tags' => 'Hotel, natale ,  hotel'], $admin);
    $l1 = $crm->leads(['q' => 'laura@capocolonna.example'])[0];
    pok($l1['value_cents'] === 250000 && $l1['expected_close'] === '2027-01-31', 'valore e chiusura prevista: ' . json_encode([$l1['value_cents'], $l1['expected_close']]));
    pok($l1['tags'] === ['hotel', 'natale'], 'etichette normalizzate e senza doppioni: ' . json_encode($l1['tags']));
    pok($l1['stage'] === 'assigned' && $l1['days_in_stage'] === 0 && !$l1['stale'], 'lead nuovo, non fermo');
    pfails(fn() => $act('p_crm_deal', ['lead' => (string)$l1['id'], 'value' => 'tanti', 'expected_close' => ''], $admin), 'valore non numerico', 'valore');
    pfails(fn() => $act('p_crm_deal', ['lead' => (string)$l1['id'], 'value' => '10', 'expected_close' => '31/01/2027'], $admin), 'data non valida', 'data');
    $act('p_crm_deal', ['lead' => (string)$l1['id'], 'value' => '3000', 'expected_close' => '2027-02-15'], $rocco);
    pok($crm->lead($l1['id'])['value_cents'] === 300000, 'l\'agente aggiorna il valore dei suoi lead');
    pok(TpsCrm::parseEuro('1.250,50') === 125050 && TpsCrm::parseEuro('1250.5') === 125050 && TpsCrm::parseEuro('€ 80') === 8000, 'formati euro');

    $x = $crm->upsertLead(['source' => 'site_form', 'name' => 'Mario Bianchi', 'email' => 'mario@example.com', 'value' => '1000', 'tags' => ['web']]);
    $crm->setStage($x['lead_id'], 'proposal', 2);
    $y = $crm->upsertLead(['source' => 'cold_call', 'name' => 'Sara Neri', 'phone' => '+39 340 0000001', 'value' => '500']);
    $crm->setStage($y['lead_id'], 'customer', 2);

    // previsione pesata: assigned 3000 × 20% + proposal 1000 × 75% = 600 + 750; vinto 500
    $fc = $crm->forecast();
    pok($fc['open_value'] === 400000 && $fc['weighted'] === 135000 && $fc['won_value'] === 50000, 'previsione pesata: ' . json_encode($fc));
    pok($crm->forecast(31)['open_value'] === 300000, 'previsione limitata ai lead dell\'agente');
    $head = $render(['tab' => 'lead'], $admin);
    pok(str_contains($head, 'previsione pesata: <strong>1.350,00 €') && str_contains($head, '3.000,00 €'), 'previsione e valore nel pannello');

    // probabilità e giorni massimi modificabili in Impostazioni
    $cfg = []; $i = 0;
    foreach ($crm->stagesMeta() as $k => $m) { $cfg['st_key'][$i] = $k; $cfg['st_label'][$i] = $m['label']; $cfg['st_active'][$i] = '1'; $cfg['st_prob'][$i] = $k === 'proposal' ? '90' : (string)$m['prob']; $cfg['st_rot'][$i] = $k === 'assigned' ? '5' : (string)$m['rot']; $i++; }
    foreach ($crm->sources(false) as $k => $v) { $cfg['so_key'][] = $k; $cfg['so_label'][] = $v; $cfg['so_active'][] = '1'; }
    $cfg['sectors'] = 'Hotel';
    $act('p_crm_config', $cfg, $admin);
    pok($crm->stagesMeta()['proposal']['prob'] === 90 && $crm->stagesMeta()['assigned']['rot'] === 5 && $crm->stagesMeta()['customer']['prob'] === 100, 'probabilità e giorni massimi salvati (Cliente sempre 100%)');
    pok(str_contains($render(['tab' => 'impostazioni'], $admin), 'name="st_rot[1]" min="0" max="365" value="5"'), 'colonne probabilità e giorni nelle impostazioni');

    // lead fermi: oltre 5 giorni in "Agente assegnato" → rosso, compito a Rocco una sola volta
    $now += 6 * 86400;
    $pdo->exec("UPDATE twc_p_tps_crm_leads SET stage_changed_at = '" . gmdate('Y-m-d H:i:s', time() - 6 * 86400) . "' WHERE id = " . (int)$l1['id']);
    $stale = $crm->leads(['stale' => 1]);
    pok(count($stale) === 1 && $stale[0]['id'] === $l1['id'] && $stale[0]['days_in_stage'] >= 6, 'lead fermo individuato: ' . json_encode(array_column($stale, 'days_in_stage')));
    pok($crm->notifyStale() === 1 && $crm->notifyStale() === 0, 'compito creato una sola volta per fase');
    $task = $pdo->query("SELECT title, owner_id FROM twc_p_tps_crm_tasks WHERE lead_id = " . (int)$l1['id'] . " AND title LIKE 'Lead fermo%'")->fetch(PDO::FETCH_ASSOC);
    pok($task && (int)$task['owner_id'] === 31 && str_contains($task['title'], 'Agente assegnato'), 'compito all\'agente: ' . json_encode($task));
    $crm->setStage($l1['id'], 'contacted', 31);
    pok(!$crm->lead($l1['id'])['stale'] && $crm->lead($l1['id'])['days_in_stage'] === 0, 'cambiando fase il contatore riparte');
    $pdo->exec("UPDATE twc_p_tps_crm_leads SET stage_changed_at = '2026-01-01 00:00:00' WHERE id = " . (int)$l1['id']);
    pok(str_contains($render(['tab' => 'lead', 'id' => (string)$l1['id']], $admin), 'Lead fermo') && str_contains($render(['tab' => 'lead'], $admin), 'lead fermi oltre il limite'), 'avviso del lead fermo in scheda ed elenco');

    // bacheca: colonne per fase, schede trascinabili, modulo di riserva, script locale
    $board = $render(['tab' => 'bacheca'], $admin);
    pok(str_contains($board, 'data-stage="contacted"') && str_contains($board, 'data-lead="' . $l1['id'] . '"') && str_contains($board, 'id="crm-board-move"') && str_contains($board, 'plugin_asset=tps-crm/board.js'), 'bacheca con trascinamento');
    foreach (['lead', 'bacheca', 'aziende', 'nuovo', 'appuntamenti', 'compiti', 'dati', 'impostazioni'] as $tb) pok(!str_contains($render(['tab' => $tb], $admin), 'style='), "nessuno stile in linea (CSP del pannello): $tb");
    pok(str_contains($board, 'plugin_asset=tps-crm/crm.css') && str_contains($board, 'class="crm-card is-stale"'), 'foglio di stile locale e scheda ferma evidenziata');
    pok(!str_contains($board, 'data-stage="lost"') && str_contains($board, 'name="back" value="bacheca"'), 'colonna Perso esclusa, "Sposta" senza JavaScript');
    $res = $act('p_crm_stage', ['lead' => (string)$x['lead_id'], 'stage' => 'appointment', 'back' => 'bacheca'], $admin);
    pok($res['query'] === 'tab=bacheca' && $crm->lead($x['lead_id'])['stage'] === 'appointment', 'spostamento dalla bacheca');
    $rb = $render(['tab' => 'bacheca'], $rocco);
    pok(str_contains($rb, 'Hotel Capo Colonna') && !str_contains($rb, 'Mario Bianchi'), 'l\'agente vede solo i suoi lead in bacheca');
    pok(!str_contains($render(['tab' => 'dati'], $rocco), 'Importa da CSV'), 'l\'agente non importa né esporta');

    // etichette e filtro
    $act('p_crm_tags', ['lead' => (string)$x['lead_id'], 'tags' => 'web, VIP'], $admin);
    pok(array_column($crm->leads(['tag' => 'vip']), 'id') === [$x['lead_id']] && $crm->allTags() === ['hotel' => 1, 'natale' => 1, 'vip' => 1, 'web' => 1], 'etichette e filtro');
    pfails(fn() => $crm->setTags($x['lead_id'], array_map(fn($i) => "t$i", range(1, 21)), 2), 'al massimo 20 etichette', '20');

    // import CSV: intestazioni in italiano, ";" e BOM, unione con i lead esistenti, righe errate segnalate
    $csv = "\xEF\xBB\xBFAzienda;P.IVA;Città;Nome;Ruolo;Email;Telefono;Fonte;Etichette;Valore;Note\n"
        . "Bar Centrale;IT09876543210;Cirò Marina;Pino Rizzo;Titolare;pino@barcentrale.example;;Cold call;bar|centro;800;lista fiera\n"
        . "Hotel Capo Colonna;;Crotone;Laura Greco;;laura@capocolonna.example;;;fiera;;\n"
        . ";;;;;;;;;;\n"
        . "Senza recapiti;;;Qualcuno;;;;;;abc;\n";
    $tmp = "$home/import.csv"; file_put_contents($tmp, $csv);
    $res = $act('p_crm_import', ['source' => 'event', 'tags' => 'fiera-kr', 'agent' => '31'], $admin, ['csv' => ['error' => UPLOAD_ERR_OK, 'tmp_name' => $tmp, 'size' => filesize($tmp)]]);
    pok(str_contains($res['notice'], '1 lead nuovi, 1 uniti') && str_contains($res['notice'], '1 righe scartate') && str_contains($res['notice'], 'riga 5: valore non valido'), 'esito dell\'import: ' . $res['notice']);
    $bar = $crm->leads(['q' => 'pino@barcentrale.example'])[0];
    pok($bar['source'] === 'cold_call' && $bar['company'] === 'Bar Centrale' && $bar['value_cents'] === 80000 && $bar['agent_id'] === 31 && $bar['tags'] === ['bar', 'centro', 'fiera-kr'], 'riga importata: ' . json_encode($bar));
    pok(!$crm->hasConsent('pino@barcentrale.example', 'marketing'), 'nessun consenso presunto dall\'import');
    pok(in_array('fiera-kr', $crm->lead($l1['id'])['tags'], true) && in_array('hotel', $crm->lead($l1['id'])['tags'], true), 'lead esistente unito, etichette aggiunte');
    pfails(fn() => $crm->importCsv("foo;bar\n1;2\n", 'import', [], null, 2), 'intestazioni sconosciute', 'intestazioni');
    pfails(fn() => $crm->importCsv("nome;email\n" . str_repeat("a;b@c.it\n", 2001), 'import', [], null, 2), 'troppe righe', '2000');

    // export: motivo obbligatorio, CSV per Excel, nessuna formula eseguibile, registro
    $crm->upsertLead(['source' => 'manual', 'name' => '=HYPERLINK("http://x")', 'email' => 'formula@example.com']);
    pfails(fn() => $act('p_crm_export', ['stage' => '', 'reason' => ''], $admin), 'motivo obbligatorio', 'motivo');
    $res = $act('p_crm_export', ['stage' => '', 'tag' => '', 'reason' => 'campagna telefonica di gennaio'], $admin);
    $d = $res['download'] ?? [];
    pok(preg_match('/^crm-lead-\d{8}-\d{6}\.csv$/', $d['name'] ?? '') === 1 && $d['type'] === 'text/csv; charset=utf-8' && str_starts_with($d['body'], "\xEF\xBB\xBF\"azienda\";"), 'file CSV');
    pok(str_contains($d['body'], '"Bar Centrale";"IT09876543210"') && str_contains($d['body'], '"800,00"') && str_contains($d['body'], '"+393400000001"') && str_contains($d['body'], "\"'=HYPERLINK(\"\"http://x\"\")\""), 'contenuto e protezione dalle formule');
    pok(substr_count($d['body'], "\r\n") === 6, 'una riga per lead più l\'intestazione: ' . substr_count($d['body'], "\r\n"));
    pok(substr_count((string)$act('p_crm_export', ['stage' => '', 'tag' => 'fiera-kr', 'reason' => 'solo la fiera'], $admin)['download']['body'], "\r\n") === 3, 'export filtrato per etichetta');
    $log = $crm->accessLog();
    pok($log[0]['action'] === 'export' && str_contains($log[0]['reason'], 'solo la fiera') && in_array('import', array_column($log, 'action'), true), 'export e import nel registro');
    $dati = $render(['tab' => 'dati'], $admin);
    pok(str_contains($dati, 'enctype="multipart/form-data"') && str_contains($dati, 'name="otp"') && str_contains($dati, 'p_crm_export'), 'scheda Import / export');
    pok(!str_contains($render(['tab' => 'dati'], $mkt), 'Esporta in CSV') && str_contains($render(['tab' => 'dati'], $mkt), 'Importa da CSV'), 'Marketing importa ma non esporta');

    // cron giornaliero registrato
    $out = $r->runCron(time() + 86400 * 2);
    pok(($out['tps-crm:stale'] ?? '') === 'ok' && ($out['tps-crm:retention'] ?? '') === 'ok', 'cron dei lead fermi eseguito: ' . json_encode($out));
    echo "TPS CRM 0.3: lead fermi, valore e previsione, bacheca, etichette, import ed export CSV — OK\n";
} finally {
    exec('rm -rf ' . escapeshellarg($home));
}
