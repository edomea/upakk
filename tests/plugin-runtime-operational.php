<?php
declare(strict_types=1);
// Runtime 1.1: sezioni e azioni operative dei plugin, file statici (ripreso dai test del TPS Content Editor, ritirato).
// Dal 04/12/2026 Post, Pagine e Media sono del Core: un plugin può fornire solo la sezione SEO.
require __DIR__ . '/../backend/plugin-runtime.php';
set_error_handler(static function (int $no, string $msg, string $file, int $line): never { throw new ErrorException($msg, 0, $no, $file, $line); });
function ok(bool $v, string $why): void { if (!$v) throw new RuntimeException('FAIL: ' . $why); }
function fails(callable $f, string $why, string $contains = ''): void {
    try { $f(); } catch (Throwable $e) { if ($contains === '' || str_contains($e->getMessage(), $contains)) return; throw new RuntimeException("FAIL: $why (motivo diverso: {$e->getMessage()})"); }
    throw new RuntimeException('FAIL (accettato): ' . $why);
}
$tmp = sys_get_temp_dir() . '/tps-rt-op-' . bin2hex(random_bytes(4));
mkdir($tmp, 0700, true);
try {
    $api = new TwcPluginApi('demo-seo', ['capabilities' => ['panel.operational']], null, $tmp);
    $api->opSection('seo', 'SEO', fn() => 'x');
    $api->opAction('p_demo_save', ['posts.manage'], fn() => []);
    foreach (['posts', 'pages', 'media', 'users'] as $core) fails(fn() => $api->opSection($core, 'X', fn() => ''), "sezione del Core non ammessa ai plugin: $core", 'non valida');
    fails(fn() => $api->opAction('demo_save', ['posts.manage'], fn() => []), 'azione senza prefisso p_', 'non valida');
    fails(fn() => (new TwcPluginApi('x', ['capabilities' => []], null, $tmp))->opSection('seo', 'SEO', fn() => ''), 'capacità non dichiarata', 'capacità');
    mkdir($tmp . '/plugins/demo-seo/assets', 0755, true);
    file_put_contents($tmp . '/plugins/demo-seo/assets/panel.js', 'console.log(1)');
    file_put_contents($tmp . '/plugin-runtime.json', json_encode(['plugins' => ['demo-seo' => ['enabled' => true]]]));
    ob_start(); TwcRuntime::serveAsset($tmp, $tmp . '/plugins', 'demo-seo/panel.js'); $out = ob_get_clean();
    ok($out === 'console.log(1)', 'file statico del plugin acceso');
    foreach (['demo-seo/../x.js', 'demo-seo/panel.php', 'altro-plugin/panel.js'] as $bad) { ob_start(); TwcRuntime::serveAsset($tmp, $tmp . '/plugins', $bad); ok(ob_get_clean() === '', "file statico rifiutato: $bad"); }
    file_put_contents($tmp . '/plugins/demo-seo/.twc-files.json', json_encode(['files' => ['assets/panel.js' => str_repeat('0', 64)]]));
    ob_start(); TwcRuntime::serveAsset($tmp, $tmp . '/plugins', 'demo-seo/panel.js'); ok(ob_get_clean() === '', 'file statico alterato rifiutato');
    // Runtime 1.3 (08/12/2026): sezioni Social e CRM, azioni operative con password + Authenticator, chiavi derivate, servizi tra plugin
    $api13 = new TwcPluginApi('demo-radar', ['capabilities' => ['panel.operational', 'secrets', 'service']], null, $tmp . '/plugin-data');
    $api13->opSection('social', 'Social', fn() => 'x');
    $api13->opSection('crm', 'CRM', fn() => 'x');
    $api13->opAction('p_demo_plain', ['social.compose'], fn() => []);
    $api13->opAction('p_demo_secure', ['social.connect'], fn() => [], true);
    ok($api13->opActions['p_demo_plain']['reauth'] === false && $api13->opActions['p_demo_secure']['reauth'] === true, 'reauth delle azioni operative');
    fails(fn() => $api13->secretKey('k1'), 'senza app.key nessuna chiave', 'chiave');
    file_put_contents($tmp . '/app.key', base64_encode(str_repeat('k', 32)));
    $k = $api13->secretKey('tokens');
    ok(strlen($k) === 32 && $k === hash_hkdf('sha256', str_repeat('k', 32), 32, 'tps-plugin:demo-radar:tokens', 'twc-plugin-api-1'), 'chiave derivata HKDF dalla chiave d\'istanza');
    fails(fn() => $api13->secretKey('Con Spazi'), 'scopo non valido', 'non valido');
    ok($api13->lookup('crm.stats') === null, 'lookup prima del caricamento: null');
    $authSrc = (string)file_get_contents(__DIR__ . '/../backend/operational-auth.php');
    ok(str_contains($authSrc, "if(!empty(\$op['reauth'])&&!twcOperationalReauth(\$pdo,\$dir,\$a))") && str_contains($authSrc, 'function twcOperationalReauth(') && str_contains($authSrc, 'AND last_step<?'), 'il Core verifica password + Authenticator (codice non riutilizzabile) prima delle azioni con reauth');
    ok(str_contains($authSrc, "if(isset(\$r['download'])&&is_array(\$r['download']))twcOperationalDownload(\$r['download']);") && str_contains($authSrc, "Content-Disposition: attachment") && str_contains($authSrc, "\\.(csv|pdf)\$/D"), 'Runtime 1.5: file scaricabili dalle azioni operative (nome e tipo controllati)');
    $cronSrc = (string)file_get_contents(dirname(__DIR__) . '/backend/tools/cron.php'); $idxSrc = (string)file_get_contents(dirname(__DIR__) . '/backend/index.php');
    ok(str_contains($cronSrc, "core-crypto.php") && str_contains($cronSrc, "smtp-core.php") && str_contains($idxSrc, "require_once __DIR__.'/core-crypto.php';") && !str_contains($idxSrc, 'function keyRead('), 'Runtime 1.6: SMTP del Core disponibile anche dal cron');
    echo "Runtime 1.1 (sezione SEO, azioni operative, file statici) e 1.3 (Social, CRM, reauth, chiavi, servizi): OK\n";
} finally {
    exec('rm -rf ' . escapeshellarg($tmp));
}
