<?php
declare(strict_types=1);
// TPS Content Editor da riga di comando (avviato dai workflow di pubblicazione tramite cPanel, scripts/cpanel-run-once.sh).
//   php content-run.php sync     importa <privato>/content-sync.json (ponte dai Markdown) e scrive l'export
//   php content-run.php export   scrive <privato>/content-export.json, sorgente della build del sito
// Sempre l'ambiente production: i contenuti del portale vivono lì (lo staging li legge per l'anteprima delle bozze).
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../site-config.php';
echo gmdate('c') . ' contenuti ' . ($argv[1] ?? '') . "\n";
try {
    $src = __DIR__ . '/../plugins/tps-content-editor/src';
    if (!is_file($src . '/Cli.php')) { echo "ESITO: NON CONFIGURATO plugin non installato\n"; exit(3); }
    require $src . '/Schema.php'; require $src . '/Store.php'; require $src . '/Cli.php';
    $dir = webCorePrivateDir('production');
    if (($why = TpsCeCli::notReady($dir)) !== null) { echo "ESITO: NON CONFIGURATO $why\n"; exit(3); }
    $pdo = webCorePdo(webCoreDatabaseConfig(require $dir . '/config.php', 'production'));
    $lines = TpsCeCli::run($pdo, $dir, __DIR__ . '/../content-schemas', (string)($argv[1] ?? ''));
    echo implode("\n", $lines) . "\n";
    exit(str_starts_with(end($lines), 'ESITO: OK') ? 0 : (str_starts_with(end($lines), 'ESITO: NON CONFIGURATO') ? 3 : 1));
} catch (Throwable $e) { echo 'ESITO: ERRORE ' . get_class($e) . "\n"; exit(1); }
