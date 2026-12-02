<?php
declare(strict_types=1);
// TPS Core — un solo archivio utenti per staging e produzione (decisione del titolare 02/12/2026).
// Copia utenti, ruoli, profili, password (hash), TOTP, recovery key (hash) e configurazione SMTP.
// I segreti cifrati con la chiave d'istanza vengono decifrati con la chiave di origine e ricifrati con quella di destinazione:
// le due istanze non condividono mai la chiave.
// Non copia sessioni, registri di sicurezza, inviti in corso di consegna né dati e-commerce.
//
// Solo da riga di comando (cron una tantum avviato dal workflow "cPanel - portale www.upakk.com"):
//   php identity-copy.php staging-to-production   prima attivazione: si rifiuta se la produzione ha già utenti
//   php identity-copy.php production-to-staging   allineamento: sostituisce gli utenti dello staging con quelli del portale
// Stampa solo conteggi: mai password, hash, segreti o indirizzi email.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../site-config.php';

require __DIR__.'/identity-copy-lib.php';

/** @return array{pdo:PDO,key:string,dir:string} */
function idInstance(string $env): array {
 $dir = webCorePrivateDir($env);
 $cfg = require $dir.'/config.php';
 $db = webCoreDatabaseConfig($cfg, $env);
 return ['pdo' => webCorePdo($db), 'key' => webCoreDecodeKey(idPrivateFile($dir.'/app.key')), 'dir' => $dir];
}

$mode = $argv[1] ?? '';
if (!in_array($mode, ['staging-to-production', 'production-to-staging'], true)) { fwrite(STDERR, "uso: identity-copy.php staging-to-production|production-to-staging\n"); exit(64); }
[$from, $to] = $mode === 'staging-to-production' ? ['staging', 'production'] : ['production', 'staging'];
echo gmdate('c')." identity-copy $mode\n";
try {
 foreach (['staging', 'production'] as $e) if (!webCoreSiteDefinition()['environments'][$e]['enabled']) throw new RuntimeException("ambiente $e non attivo");
 foreach (twcIdentityCopy(idInstance($from), idInstance($to), $mode === 'production-to-staging') as $k => $v) echo "  $k: $v\n";
 echo "ESITO: OK\n";
} catch (Throwable $e) {
 echo 'ESITO: ERRORE '.get_class($e).': '.$e->getMessage()."\n";
 exit(1);
}
