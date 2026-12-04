<?php
declare(strict_types=1);
// Pannello della migrazione Staging → Live: sezione dello staging (proposta, pacchetto, annulla) e di www (controllo,
// conferma solo con autenticazione valida). Ogni ambiente gira in un processo a parte (costante WEB_CORE_ENVIRONMENT).
//   php tests/content-promote-http.php            avvia le due prove
if (($argv[1] ?? '') === '') {
    $tmp = sys_get_temp_dir() . '/tps-promo-http-' . bin2hex(random_bytes(4));
    mkdir("$tmp/staging", 0700, true); mkdir("$tmp/production", 0700, true);
    try {
        foreach (['staging', 'production'] as $env) {
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . " $env " . escapeshellarg($tmp) . ' 2>&1', $out, $rc);
            if ($rc !== 0) { fwrite(STDERR, implode("\n", $out) . "\n"); exit(1); }
        }
        echo implode("\n", $out) . "\n";
    } finally { exec('rm -rf ' . escapeshellarg($tmp)); }
    exit(0);
}
[, $env, $tmp] = $argv;
define('WEB_CORE_ENVIRONMENT', $env);
const TPS_CONTENT_TEST = true;
require __DIR__ . '/../backend/site-config.php';
require __DIR__ . '/../backend/content/promote-http.php';
function auditEvent(PDO $pdo, string $e, string $o): void { $GLOBALS['audit'][] = "$e:$o"; }
function ok(bool $v, string $why): void { if (!$v) { fwrite(STDERR, "FAIL [$GLOBALS[env]]: $why\n"); exit(1); } }
$GLOBALS['env'] = $env;
session_id('t'); $_SESSION = ['csrf' => 'tok'];
// i due database stanno in file (staging e www), la cartella condivisa è $tmp/transfer
$pdo = new PDO("sqlite:$tmp/$env.db", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$store = contentStore($pdo);
$dir = "$tmp/$env";
if ($env === 'staging') {
    ok(str_contains(promoteSectionHtml($pdo, $dir, 'staging'), 'Nessun contenuto da mettere in produzione'), 'staging vuoto');
    $store->save('blog', 'prova', ['title' => 'Prova <b>', 'description' => 'Descrizione della prova abbastanza lunga.', 'published' => '2026-12-04', 'author' => 'Redazione', 'draft' => false], 'Testo.', 'marco');
    $html = promoteSectionHtml($pdo, $dir, 'promote');
    ok(str_contains($html, 'name="keys[]" value="blog/prova"') && str_contains($html, 'Prova &lt;b&gt;') && str_contains($html, 'Prepara tutti (1)'), 'proposta con escape');
    $_POST = ['all' => '1'];
    $n = promoteAction($pdo, $dir, 'marco', 'promote_prepare', fn() => true);
    ok(str_starts_with($n, 'Pacchetto pronto: 1 contenuti'), "prepara tutto: $n");
    ok(str_contains(promoteSectionHtml($pdo, $dir, 'promote'), 'Pacchetto in attesa di conferma su www'), 'pacchetto in attesa');
    ok(str_contains(promoteAction($pdo, $dir, 'marco', 'promote_apply', fn() => true), 'non disponibile sullo staging'), 'lo staging non conferma');
    echo "Pannello della migrazione, staging: proposta, pacchetto — OK\n";
} else {
    $html = promoteSectionHtml($pdo, $dir, 'staging');
    ok(str_contains($html, 'Da staging') && str_contains($html, 'value="blog/prova" checked') && str_contains($html, 'Nuovo') && str_contains($html, 'name="otp"'), 'www mostra il pacchetto');
    $_POST = ['keys' => ['blog/prova']];
    $n = promoteAction($pdo, $dir, 'antonio', 'promote_apply', fn() => false);
    ok(str_starts_with($n, 'Autenticazione errata') && $store->get('blog', 'prova') === null, 'senza codice valido nulla in produzione');
    ok(str_contains(promoteAction($pdo, $dir, 'antonio', 'promote_prepare', fn() => true), 'non disponibile in produzione'), 'www non prepara pacchetti');
    $n = promoteAction($pdo, $dir, 'antonio', 'promote_apply', fn() => true);
    ok(str_starts_with($n, 'In produzione: 1 contenuti') && $store->get('blog', 'prova')['updated_by'] === 'antonio', "conferma: $n");
    ok(str_contains(promoteSectionHtml($pdo, $dir, 'staging'), 'Nessun contenuto in attesa'), 'pacchetto chiuso');
    ok(in_array('content_promote_apply:failure', $GLOBALS['audit'], true) && in_array('content_promote_apply:success', $GLOBALS['audit'], true), 'registro di sicurezza');
    echo "Pannello della migrazione, www: controllo, autenticazione, conferma — OK\n";
}
