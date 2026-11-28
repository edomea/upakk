<?php
declare(strict_types=1);
ini_set('display_errors','0');
header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { http_response_code(405); exit; }
function stopCheck(string $message): never { http_response_code(503); echo $message, "\n"; exit; }
require __DIR__.'/site-config.php';
$env=webCoreRequireEnvironment();
try {
 $dir=webCorePrivateDir($env);
 $file=$dir.'/config.php';
 if (!is_dir($dir) || !is_readable($file) || is_link($file) || realpath($dir)!==$dir || realpath($file)!==$file) stopCheck('TWC CHECK 01: private configuration inaccessible');
 if ((fileperms($dir)&0777)!==0700 || (fileperms(dirname($dir))&0777)!==0700 || (fileperms($file)&0777)!==0600) stopCheck('TWC CHECK 02: private permissions incorrect');
 ob_start();
 try { $cfg=require $file; } finally { ob_end_clean(); }
 try { $db=webCoreDatabaseConfig($cfg,$env); } catch (Throwable $e) { stopCheck('TWC CHECK 03: '.$env.' configuration incomplete'); }
 if (!is_writable($dir)||!extension_loaded('sodium')||!defined('PASSWORD_ARGON2ID')) stopCheck('TWC CHECK 04: private storage or crypto unavailable');
 try { $pdo=webCorePdo($db); } catch (Throwable $e) { stopCheck('TWC CHECK 05: database mismatch or unreachable'); }
 $pdo->exec('CREATE TEMPORARY TABLE twc_readiness_probe (id INT PRIMARY KEY, value VARCHAR(32) NOT NULL) ENGINE=InnoDB');
 try {
  $q=$pdo->prepare('INSERT INTO twc_readiness_probe (id,value) VALUES (?,?)'); $q->execute([1,'ready']);
  if($pdo->query('SELECT value FROM twc_readiness_probe WHERE id=1')->fetchColumn()!=='ready') stopCheck('TWC CHECK 06: read/write test failed');
 } finally { $pdo->exec('DROP TEMPORARY TABLE IF EXISTS twc_readiness_probe'); }
 echo "TWC backend database ready\n";
} catch(Throwable $e) { stopCheck('TWC CHECK 07: database or configuration verification failed'); }
