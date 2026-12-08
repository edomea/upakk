<?php
declare(strict_types=1);
// TPS Social & Ads (S0): attivazione, canali, collegamenti con token cifrati, azioni con password + Authenticator,
// regole di spesa per ruolo, servizi, convivenza con il CRM (lookup) e funzionamento senza CRM.
$repo = dirname(__DIR__, 4);
require $repo . '/backend/plugin-runtime.php';
require $repo . '/backend/rbac-core.php';
set_error_handler(static function (int $no, string $msg, string $file, int $line): never { throw new ErrorException($msg, 0, $no, $file, $line); });
function sok(bool $v, string $why): void { if (!$v) throw new RuntimeException('FAIL: ' . $why); }
function sfails(callable $f, string $why, string $contains = ''): void {
    try { $f(); } catch (Throwable $e) { if ($contains === '' || str_contains($e->getMessage(), $contains)) return; throw new RuntimeException("FAIL: $why (motivo diverso: {$e->getMessage()})"); }
    throw new RuntimeException('FAIL (accettato): ' . $why);
}
function scopyPlugin(string $src, string $dst): void
{
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $f) {
        $rel = substr($f->getPathname(), strlen($src) + 1);
        if (str_starts_with($rel, 'tests') || str_ends_with($rel, '.md')) continue;
        $t = "$dst/$rel"; $f->isDir() ? mkdir($t, 0755, true) : (is_dir(dirname($t)) || mkdir(dirname($t), 0755, true)) && copy($f->getPathname(), $t);
    }
    file_put_contents("$dst/.twc-files.json", json_encode(['files' => TwcRuntime::hashTree($dst)]));
}

sok(trim((string)file_get_contents(dirname(__DIR__) . '/.htaccess')) === 'Require all denied', 'cartella del plugin mai raggiungibile dal web');
$home = sys_get_temp_dir() . '/tps-soc-' . bin2hex(random_bytes(4));
$priv = "$home/private"; $core = "$home/site/backend/plugins";
mkdir($priv, 0700, true); mkdir($core, 0755, true);
file_put_contents("$priv/app.key", random_bytes(32));
scopyPlugin(dirname(__DIR__), "$core/tps-social-ads");
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$rt = fn() => new TwcRuntime($priv, $core, $pdo, '0.2.0', ['login', 'logout']);
$can = static fn(string $role) => static fn(string $p): bool => roleAllows($role, $p);
$admin = ['id' => 2, 'username' => 'antonio', 'role' => 'operational_admin', 'csrf' => 'c', 'can' => $can('operational_admin')];
$mkt = ['id' => 9, 'username' => 'giulia', 'role' => 'marketing', 'csrf' => 'c', 'can' => $can('marketing')];
$ed = ['id' => 11, 'username' => 'eva', 'role' => 'editor', 'csrf' => 'c', 'can' => $can('editor')];

try {
    $r = $rt(); $r->boot();
    $r->activate('tps-social-ads');
    $r = $rt(); sok($r->boot() === [], 'caricato senza problemi');
    sok(isset($r->opSections['social']) && $r->opActions['p_soc_connect']['reauth'] === true && $r->opActions['p_soc_policy']['reauth'] === true, 'sezione e azioni con password + Authenticator');
    sok($r->opActions['p_soc_connect']['permissions'] === ['social.connect'], 'collegare: solo social.connect');
    sok(roleAllows('operational_admin', 'social.connect') && !roleAllows('marketing', 'social.connect') && !roleAllows('editor', 'social.connect'), 'solo l\'Amministratore operativo collega gli account');
    sok(operationalSectionAllowed('marketing', 'social') && operationalSectionAllowed('editor', 'social') && !operationalSectionAllowed('cashier', 'social') && !operationalSectionAllowed('technical_admin', 'social'), 'chi apre Social e Ads');

    $render = fn(array $q, array $u) => $r->run('tps-social-ads', $r->opSections['social']['render'], $q, $u);
    $html = $render([], $admin);
    sok(str_contains($html, 'Facebook (Pagina)') && str_contains($html, 'Da collegare') && str_contains($html, 'TPS CRM</strong> è spento'), 'panoramica senza CRM: ' . substr(strip_tags($html), 0, 200));
    sok(!str_contains($render(['tab' => 'connessioni'], $mkt), 'p_soc_connect') && str_contains($render(['tab' => 'connessioni'], $admin), 'p_soc_connect'), 'il Marketing non vede i collegamenti');
    sok(str_contains($render(['tab' => 'spesa'], $mkt), '100,00 €') && !str_contains($render(['tab' => 'spesa'], $mkt), 'p_soc_policy'), 'il Marketing vede le regole ma non le cambia');
    sok(!str_contains($render(['tab' => 'spesa'], $ed), 'Modifica i tetti') && !str_contains($render(['tab' => 'spesa'], $ed), '100,00'), 'l\'editor non vede la spesa');

    $act = fn(string $name, array $post, array $u) => $r->run('tps-social-ads', $r->opActions[$name]['handler'], $post, [], $u);
    $token = 'test_' . str_repeat('A1b2', 12) . 'Zx9Q';
    sfails(fn() => $act('p_soc_connect', ['channel' => 'facebook', 'f_page_id' => '12ab', 'token' => $token], $admin), 'ID della Pagina non numerico', 'non valido');
    sfails(fn() => $act('p_soc_connect', ['channel' => 'facebook', 'f_page_id' => '1234567890', 'token' => 'corto'], $admin), 'token troppo corto', 'token');
    sfails(fn() => $act('p_soc_connect', ['channel' => 'meta_ads', 'f_ad_account_id' => '1234567890', 'f_dataset_id' => '', 'token' => $token], $admin), 'account pubblicitario senza act_', 'non valido');
    sfails(fn() => $act('p_soc_connect', ['channel' => 'myspace', 'token' => $token], $admin), 'canale sconosciuto', 'sconosciuto');
    $res = $act('p_soc_connect', ['channel' => 'facebook', 'f_page_id' => '1234567890', 'token' => " $token "], $admin);
    sok(str_contains($res['notice'], 'collegato'), 'collegato');
    $act('p_soc_connect', ['channel' => 'meta_ads', 'f_ad_account_id' => 'act_998877665544', 'f_dataset_id' => '', 'token' => $token . 'X'], $admin);
    $dump = json_encode($pdo->query('SELECT * FROM twc_p_tps_social_ads_connections')->fetchAll(PDO::FETCH_ASSOC)) . json_encode($pdo->query('SELECT * FROM twc_p_tps_social_ads_audit')->fetchAll(PDO::FETCH_ASSOC));
    sok(!str_contains($dump, 'A1b2A1b2'), 'token mai in chiaro nel database né nel registro');
    $html = $render(['tab' => 'connessioni'], $admin);
    sok(!str_contains($html, 'A1b2A1b2') && str_contains($html, '…Zx9Q'), 'nel pannello solo le ultime 4 cifre del token');
    $key = (new TwcPluginApi('tps-social-ads', ['capabilities' => ['secrets']], null, "$priv/plugin-data"))->secretKey('social.tokens');
    $store = new TpsSocialStore($pdo, fn(string $n) => 'twc_p_tps_social_ads_' . $n, $key);
    sok($store->token('facebook') === $token && $store->token('instagram') === null, 'token decifrato solo per le API');
    $ch = ($r->resolve('social.channels'))();
    sok($ch['facebook']['connected'] && $ch['facebook']['fields'] === ['page_id' => '1234567890'] && !$ch['instagram']['connected'] && !str_contains(json_encode($ch), 'A1b2'), 'servizio social.channels senza token');
    $act('p_soc_disconnect', ['channel' => 'facebook'], $admin);
    sok($store->token('facebook') === null, 'scollegato: token eliminato');

    // regole di spesa
    $check = $r->resolve('social.spend.check');
    sok($check('marketing', true, 4000, 0)['ok'] && !$check('marketing', true, 6000, 0)['ok'] && !$check('marketing', true, 4000, 7000)['ok'], 'Marketing entro i tetti predefiniti (100 €/mese, 50 €/campagna)');
    sok($check('operational_admin', true, 500000, 900000)['ok'], 'Amministratore operativo senza tetto');
    sok(!$check('editor', false, 100, 0)['ok'] && !$check('marketing', true, 0, 0)['ok'], 'senza permesso o importo nullo: no');
    sfails(fn() => $act('p_soc_policy', ['month' => '50', 'campaign' => '80', 'cpl' => '0'], $admin), 'campagna oltre il mese', 'tetto');
    sfails(fn() => $act('p_soc_policy', ['month' => '-1', 'campaign' => '1', 'cpl' => '0'], $admin), 'importo negativo', 'importo');
    $act('p_soc_policy', ['month' => '250,50', 'campaign' => '80', 'cpl' => '4.5'], $admin);
    sok($store->policy() === ['currency' => 'EUR', 'marketing_month_cents' => 25050, 'campaign_cents' => 8000, 'cpl_stop_cents' => 450], 'tetti salvati: ' . json_encode($store->policy()));
    sok($check('marketing', true, 8000, 17000)['ok'] && !$check('marketing', true, 8001, 0)['ok'], 'nuovi tetti applicati');
    sok(count($store->auditLog()) === 4 && str_contains($render(['tab' => 'registro'], $admin), 'policy'), 'registro delle operazioni');

    // con il CRM acceso la panoramica mostra i lead (lookup tra plugin)
    scopyPlugin($repo . '/tps/plugins/tps-crm', "$core/tps-crm");
    $r->activate('tps-crm');
    $r = $rt(); sok($r->boot() === [], 'Social & Ads e CRM insieme');
    ($r->resolve('crm.lead.upsert'))(['source' => 'ctwa', 'phone' => '+48 600 000 111', 'campaign' => 'Pacco XL']);
    $html = $r->run('tps-social-ads', $r->opSections['social']['render'], [], $admin);
    sok(str_contains($html, 'Lead aperti</dt><dd>1') && str_contains($html, 'Annuncio Click-to-WhatsApp 1'), 'panoramica con i lead del CRM');
    echo "TPS Social & Ads (S0): canali, collegamenti cifrati, regole di spesa, servizi e CRM — OK\n";
} finally {
    exec('rm -rf ' . escapeshellarg($home));
}
