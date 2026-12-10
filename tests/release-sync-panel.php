<?php
declare(strict_types=1);
// Staging > Pubblicazione (10/12/2026): niente sincronizzazione dei contenuti dal pannello tecnico dello staging;
// il tasto "Sync in produzione" compare solo quando lo staging ha evoluzioni tecniche da trasferire.
define('WEB_CORE_ENVIRONMENT', 'staging');
require __DIR__ . '/../backend/site-config.php';
require __DIR__ . '/../backend/release/release-http.php';
set_error_handler(static function (int $no, string $msg, string $file, int $line): never { throw new ErrorException($msg, 0, $no, $file, $line); });
function ok(bool $v, string $why): void { if (!$v) throw new RuntimeException('FAIL: ' . $why); }
$tmp = realpath(sys_get_temp_dir()) . '/tps-sync-' . bin2hex(random_bytes(4));
mkdir("$tmp/private", 0700, true); mkdir("$tmp/site", 0755, true);
file_put_contents("$tmp/private/app.key", base64_encode(random_bytes(32))); chmod("$tmp/private/app.key", 0600);
$A = str_repeat('a', 40); $B = str_repeat('b', 40);
$site = ['environments' => ['staging' => ['host' => 's.esempio.it'], 'production' => ['host' => 'www.esempio.it']], 'release' => ['repository' => 'esempio/sito', 'branch' => 'main', 'workflow' => 'tps-release.yml']];
$prod = $A;
$http = function (string $m, string $path, ?array $body) use ($B): array {
    if ($path === '/repos/esempio/sito/commits/main') return [200, ['sha' => $B]];
    if (str_starts_with($path, '/repos/esempio/sito/compare/')) return [200, ['commits' => [['sha' => str_repeat('1', 40), 'commit' => ['message' => 'TPS Social & Ads 0.2.0']]]]];
    return [404, ['message' => 'Not Found']];
};
$r = new TpsRelease($site, "$tmp/private", "$tmp/site", $http, function () use (&$prod): string { return $prod; });
$_SESSION = ['csrf' => 'x'];
try {
    $r->saveToken('github_pat_' . str_repeat('X', 70));
    file_put_contents("$tmp/site/version.txt", $B);
    $html = releaseSectionHtml($r, "$tmp/private", 'operations');
    ok(str_contains($html, '<h2>Sync in produzione</h2>') && str_contains($html, '>Sync in produzione</button>') && str_contains($html, 'TPS Social &amp; Ads 0.2.0'), 'variazioni presenti: elenco e tasto Sync');
    $prod = $B;
    $html = releaseSectionHtml($r, "$tmp/private", 'operations');
    ok(str_contains($html, 'Produzione allineata') && !str_contains($html, 'release_start') && !str_contains($html, 'role="alert"'), 'produzione allineata: nessun tasto, nessun allarme');
    $opt = releaseSectionHtml($r, "$tmp/private", 'options');
    ok(str_contains($opt, 'https://github.com/settings/personal-access-tokens/new?name=TPS+Sync+esempio%2Fsito') && str_contains($opt, 'target_name=esempio') && str_contains($opt, 'actions=write') && str_contains($opt, 'contents=read'), 'Opzioni: link a GitHub con il token precompilato');
    ok(str_contains($opt, 'Only select repositories') && str_contains($opt, 'Read and write') && str_contains($opt, 'github_pat_'), 'Opzioni: guida passo passo');
    ok(!str_contains($html . $opt . (string)file_get_contents(__DIR__ . '/../backend/release/release-http.php'), 'ersione candidata'), 'nessuna "Versione candidata"');
    $opView = (string)file_get_contents(__DIR__ . '/../backend/operational-view.php');
    $opAuth = (string)file_get_contents(__DIR__ . '/../backend/operational-auth.php');
    ok(!str_contains($opView, "'Pubblica su www'") && str_contains($opAuth, "if(\$section==='promote')\$section='home';") && str_contains($opAuth, 'http_response_code(410)'), 'pannello operativo: niente "Pubblica su www" / "Da staging"');
    $view = (string)file_get_contents(__DIR__ . '/../backend/dashboard-view.php');
    ok(str_contains($view, "if(\$stTab==='options'||promoteIsProduction())echo promoteSectionHtml(") && str_contains($view, 'non si sincronizzano'), 'staging: elenco dei contenuti da pubblicare non mostrato');
    $idx = (string)file_get_contents(__DIR__ . '/../backend/index.php');
    ok(str_contains($idx, "if(\$act==='promote_push'&&!promoteIsProduction())"), 'staging: promote_push del tecnico bloccato anche lato server');
    echo "Staging: contenuti non sincronizzati, Sync in produzione solo con variazioni tecniche — OK\n";
} finally {
    exec('rm -rf ' . escapeshellarg($tmp));
}
