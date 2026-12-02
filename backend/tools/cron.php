<?php
declare(strict_types=1);
// TPS Plugin Runtime — cron unico per tutti i plugin (una sola riga di cron di cPanel, ogni ora).
//   php cron.php [--env=staging]
// Carica i plugin attivi ed esegue i lavori scaduti (orari / giornalieri). Stampa solo esiti; ultima riga "ESITO: ...".
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../site-config.php';
require __DIR__.'/../plugin-runtime.php';
$env = 'production';
foreach (array_slice($argv, 1) as $a) if (preg_match('/^--env=(staging|production)$/D', $a, $m)) $env = $m[1];
echo gmdate('c')." cron plugin ($env)\n";
try {
 if (!webCoreSiteDefinition()['environments'][$env]['enabled']) throw new RuntimeException("ambiente $env non attivo");
 if (!defined('WEB_CORE_ENVIRONMENT')) define('WEB_CORE_ENVIRONMENT', $env);
 $dir = webCorePrivateDir($env);
 $pdo = webCorePdo(webCoreDatabaseConfig(require $dir.'/config.php', $env));
 $rt = new TwcRuntime($dir, dirname(__DIR__).'/plugins', $pdo, (string)webCoreSiteDefinition()['version']);
 foreach ($rt->boot() as $id => $why) echo "  $id: $why\n";
 $res = $rt->runCron(time());
 foreach ($res as $job => $r) echo "  $job: $r\n";
 if (!$res) echo "  nessun lavoro programmato\n";
 echo in_array(true, array_map(fn($r) => str_starts_with($r, 'errore'), $res), true) ? "ESITO: ERRORE in almeno un lavoro\n" : "ESITO: OK\n";
} catch (Throwable $e) {
 echo 'ESITO: ERRORE '.get_class($e).': '.$e->getMessage()."\n";
 exit(1);
}
