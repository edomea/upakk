<?php
declare(strict_types=1);
// TPS CRM 0.4 — Opzioni → Notifiche email (Runtime 1.6, $tps->mail): un'email per ogni nuovo lead da qualsiasi canale
// e per ogni cambio di fase; import CSV con un solo riepilogo; coda con ritentativi; niente email o telefono nelle notifiche.
$repo = dirname(__DIR__, 4);
require $repo . '/backend/plugin-runtime.php';
require $repo . '/backend/rbac-core.php';
set_error_handler(static function (int $no, string $msg, string $file, int $line): never { throw new ErrorException($msg, 0, $no, $file, $line); });
function nok(bool $v, string $why): void { if (!$v) throw new RuntimeException('FAIL: ' . $why); }
function nfails(callable $f, string $why, string $contains = ''): void {
    try { $f(); } catch (Throwable $e) { if ($contains === '' || str_contains($e->getMessage(), $contains)) return; throw new RuntimeException("FAIL: $why (motivo diverso: {$e->getMessage()})"); }
    throw new RuntimeException('FAIL (accettato): ' . $why);
}
$home = sys_get_temp_dir() . '/tps-crm-notify-' . bin2hex(random_bytes(4));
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
$can = static fn(string $role) => static fn(string $p): bool => roleAllows($role, $p);
$u = static fn(int $id, string $name, string $role) => ['id' => $id, 'username' => $name, 'role' => $role, 'csrf' => 'c', 'can' => $can($role)];
$admin = $u(2, 'antonio', 'operational_admin'); $mkt = $u(9, 'giulia', 'marketing'); $rocco = $u(31, 'rocco', 'sales_agent');
define('TPS_CRM_TEST_UPLOADS', true);
$sent = []; $down = false;
$_SERVER['HTTP_HOST'] = 'staging.upakk.com'; $_SERVER['SCRIPT_NAME'] = '/backend/index.php';

try {
    // Runtime 1.6: capacità obbligatoria, destinatario controllato, oggetto ASCII, SMTP del Core assente → errore chiaro
    $api = new TwcPluginApi('demo', ['capabilities' => []], null, "$priv/plugin-data");
    nfails(fn() => $api->mail('a@example.com', 'x', 'y'), 'capacità mail obbligatoria', 'capacità');
    $mk = fn() => new TwcRuntime($priv, $core, $pdo, '0.2.0', ['login', 'logout']);
    $r = $mk(); $r->boot(); $r->activate('tps-crm');
    $r = $mk(); nok($r->boot() === [], 'CRM 0.4 caricato (migrazione 4)');
    $act = fn(string $name, array $post, array $usr, array $files = []) => $r->run('tps-crm', $r->opActions[$name]['handler'], $post, $files, $usr);
    $render = fn(array $q, array $usr) => $r->run('tps-crm', $r->opSections['crm']['render'], $q, $usr);
    $crm = new TpsCrm($pdo, fn(string $n) => 'twc_p_tps_crm_' . $n, (new TwcPluginApi('tps-crm', ['capabilities' => ['secrets']], null, "$priv/plugin-data"))->secretKey('crm.pii'));
    $crm->staff = static fn(array $p): array => (new TwcPluginApi('tps-crm', ['capabilities' => ['staff.read']], $pdo, "$priv/plugin-data"))->staff($p);

    // senza SMTP del Core: l'operazione riesce, la notifica resta in coda con l'errore
    nok($r->opActions['p_crm_notify']['reauth'] === true && $r->opActions['p_crm_notify']['permissions'] === ['crm.manage'], 'indirizzo modificabile solo da crm.manage con password + Authenticator');
    nok(!str_contains($render(['tab' => 'opzioni'], $rocco), 'Notifiche email') && !str_contains($render([], $rocco), 'tab=opzioni') && str_contains($render([], $admin), 'tab=opzioni'), 'scheda Opzioni solo per chi gestisce il CRM');
    nok(str_contains($render(['tab' => 'opzioni'], $mkt), 'Notifiche spente'), 'Opzioni visibili a chi gestisce il CRM');
    nfails(fn() => $act('p_crm_notify', ['to' => 'non-una-email', 'ev_lead' => '1'], $admin), 'indirizzo non valido', 'non valido');
    $act('p_crm_notify', ['to' => 'vendite@example.com', 'ev_lead' => '1', 'ev_stage' => '1'], $admin);
    nok($crm->notifyConfig() === ['to' => 'vendite@example.com', 'events' => ['lead' => true, 'stage' => true], 'url' => 'https://staging.upakk.com/backend/'], 'opzioni salvate: ' . json_encode($crm->notifyConfig()));
    $res = $act('p_crm_new', ['kind' => 'company', 'co_name' => 'Hotel Capo Colonna', 'co_city' => 'Crotone', 'r1_name' => 'Laura Greco', 'r1_email' => 'laura@capocolonna.example', 'r1_phone' => '+39 333 1234567', 'source' => 'cold_call', 'stage' => 'new', 'agent' => '31', 'value' => '2500',
        'ap_at' => '2026-12-20T10:00', 'ap_mode' => 'customer'], $admin);
    nok(str_contains($res['notice'], 'creato') || $res['notice'] !== '', 'lead creato anche senza SMTP');
    $st = $crm->notifyStatus();
    nok($st['queued'] === 1 && str_contains($st['last_error'], 'SMTP del Core non configurato'), 'notifica in coda con l\'errore: ' . json_encode($st));
    nok(str_contains($render(['tab' => 'opzioni'], $admin), 'SMTP del Core non configurato'), 'errore visibile nelle Opzioni');

    // con l'SMTP del Core (sostituito nel test): invio della coda al prossimo passaggio
    $r->mailer = function (string $to, string $subject, string $text) use (&$sent, &$down): void { if ($down) throw new RuntimeException('invio non riuscito: 421 busy'); $sent[] = [$to, $subject, $text]; };
    $lid = $crm->leads(['q' => 'laura@capocolonna.example'])[0]['id'];
    $act('p_crm_stage', ['lead' => (string)$lid, 'stage' => 'proposal'], $rocco);
    nok(count($sent) === 2, 'nuovo lead + cambio di fase: ' . json_encode(array_column($sent, 1)));
    [$to, $subj, $text] = $sent[0];
    nok($to === 'vendite@example.com' && $subj === 'CRM - Nuovo lead: Hotel Capo Colonna (Cold call)', 'oggetto del nuovo lead: ' . $subj);
    nok(str_contains($text, 'Referente: Laura Greco') && str_contains($text, 'Agente: rocco') && str_contains($text, 'Inserito da: antonio') && str_contains($text, 'https://staging.upakk.com/backend/?section=crm&tab=lead&id=' . $lid), 'testo del nuovo lead');
    nok(!str_contains($text, 'laura@capocolonna') && !str_contains($text, '333'), 'niente email o telefono del contatto');
    nok($sent[1][1] === 'CRM - Hotel Capo Colonna: Appuntamento fissato -> Offerta inviata' && str_contains($sent[1][2], 'Da: rocco'), 'cambio di fase con autore: ' . $sent[1][1]);
    nok(!array_filter($sent, fn($m) => str_contains($m[1], 'Agente assegnato') || str_contains($m[1], '-> Appuntamento')), 'fasi iniziali del nuovo lead non notificate a parte');

    // lead da altri canali (servizio usato da Social & Ads, Newsletter, sito) e nuova richiesta su lead aperto
    $up = $r->resolve('crm.lead.upsert');
    $up(['source' => 'meta_lead_ads', 'external_id' => 'lg-9', 'name' => 'Paolo Verdi', 'email' => 'paolo@example.com', 'campaign' => 'Natale']);
    $up(['source' => 'meta_lead_ads', 'external_id' => 'lg-9', 'email' => 'paolo@example.com']);
    $up(['source' => 'instagram_dm', 'email' => 'paolo@example.com', 'note' => 'Ciao']);
    nok(count($sent) === 4 && str_contains($sent[2][1], 'Nuovo lead: Paolo Verdi (Meta Lead Ads)') && str_contains($sent[2][2], 'campagna Natale') && str_contains($sent[3][1], 'Nuova richiesta: Paolo Verdi'), 'altri canali: ' . json_encode(array_column(array_slice($sent, 2), 1)));
    nok(preg_match('/^[\x20-\x7e]+$/D', implode('', array_column($sent, 1))) === 1, 'oggetti ASCII');

    // import CSV: un solo riepilogo
    $tmp = "$home/i.csv"; file_put_contents($tmp, "azienda;nome;email\nBar Uno;A;a@uno.example\nBar Due;B;b@due.example\n");
    $act('p_crm_import', ['source' => 'event'], $admin, ['csv' => ['error' => UPLOAD_ERR_OK, 'tmp_name' => $tmp, 'size' => filesize($tmp)]]);
    nok(count($sent) === 5 && str_contains($sent[4][1], 'Import CSV: 2 nuovi, 0 uniti'), 'riepilogo dell\'import: ' . $sent[4][1]);

    // eventi spenti, ritentativi, notifiche spente
    $act('p_crm_notify', ['to' => 'vendite@example.com', 'ev_lead' => '1'], $admin);
    $act('p_crm_stage', ['lead' => (string)$lid, 'stage' => 'customer'], $admin);
    nok(count($sent) === 5, 'cambi di fase spenti');
    $down = true;
    $up(['source' => 'site_form', 'name' => 'Rita', 'email' => 'rita@example.com']);
    foreach (range(1, 4) as $_) $crm->flushNotifications(fn($a, $b, $c) => throw new RuntimeException('invio non riuscito: 421 busy'));
    nok($crm->notifyStatus()['failed'] === 1 && str_contains($render(['tab' => 'opzioni'], $admin), 'Ritenta le 1'), 'dopo 5 tentativi: non riuscita, con tasto per ritentare');
    $down = false;
    $act('p_crm_notify_retry', [], $admin);
    nok(count($sent) === 6 && str_contains($sent[5][1], 'Nuovo lead: Rita') && $crm->notifyStatus()['failed'] === 0, 'ritentata con successo');
    $act('p_crm_notify_test', [], $admin);
    nok($sent[6][1] === 'CRM - Email di prova', 'email di prova');
    $out = $r->runCron(time() + 7200);
    nok(($out['tps-crm:notify'] ?? '') === 'ok', 'cron orario delle notifiche: ' . json_encode($out));
    $act('p_crm_notify', ['to' => ''], $admin);
    $up(['source' => 'site_form', 'name' => 'Ugo', 'email' => 'ugo@example.com']);
    nok(count($sent) === 7 && str_contains($render(['tab' => 'opzioni'], $admin), 'Notifiche spente'), 'notifiche spente');
    nok(!str_contains($render(['tab' => 'opzioni'], $admin), 'style='), 'nessuno stile in linea');
    nok(in_array('crm:notify', array_column($crm->accessLog(), 'target'), true), 'modifica dell\'indirizzo nel registro');
    echo "TPS CRM 0.4: notifiche email (nuovi lead da ogni canale, cambi di fase, import, coda e ritentativi) — OK\n";
} finally {
    exec('rm -rf ' . escapeshellarg($home));
}
