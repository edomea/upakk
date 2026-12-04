<?php
declare(strict_types=1);
// TPS Core, contenuti da riga di comando (avviato dai workflow di pubblicazione tramite cPanel, scripts/cpanel-run-once.sh).
//   php content-run.php sync     importa <privato>/content-sync.json (ponte dai Markdown) e scrive l'export
//   php content-run.php export   scrive <privato>/content-export.json, sorgente della build del sito
//   php content-run.php apply    applica <privato>/content-request.json (Claude, SEO Autopilot) e scrive l'export
//   php content-run.php seed --env=staging   copia i contenuti di produzione nel database dello staging (editor di prova)
// Ambiente production salvo --env=staging (solo per seed): i contenuti del portale vivono in produzione.
// Dal 04/12/2026 l'archivio fa parte del Core (backend/content/): il plugin tps-content-editor è ritirato.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../site-config.php';
echo gmdate('c') . ' contenuti ' . ($argv[1] ?? '') . "\n";
try {
    require __DIR__ . '/../content/content-core.php';
    $env = in_array('--env=staging', $argv, true) ? 'staging' : 'production';
    if ($env === 'staging' && ($argv[1] ?? '') !== 'seed') { echo "ESITO: ERRORE sullo staging è ammesso solo seed\n"; exit(1); }
    $dir = webCorePrivateDir($env);
    if (!is_file($dir . '/config.php')) { echo "ESITO: NON CONFIGURATO configurazione privata mancante\n"; exit(3); }
    $pdo = webCorePdo(webCoreDatabaseConfig(require $dir . '/config.php', $env));
    $lines = TpsContentCli::run($pdo, $dir, __DIR__ . '/../content-schemas', (string)($argv[1] ?? ''));
    echo implode("\n", $lines) . "\n";
    exit(str_starts_with(end($lines), 'ESITO: OK') ? 0 : 1);
} catch (Throwable $e) { echo 'ESITO: ERRORE ' . get_class($e) . "\n"; exit(1); }
