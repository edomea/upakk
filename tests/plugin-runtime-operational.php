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
    echo "Runtime 1.1 (sezione SEO, azioni operative, file statici): OK\n";
} finally {
    exec('rm -rf ' . escapeshellarg($tmp));
}
