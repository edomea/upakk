<?php
declare(strict_types=1);
// Interruttore: TPS Security sospeso dalla pagina Plugin → nessuna protezione, nessun errore; ripreso → protezione attiva.
$d=sys_get_temp_dir().'/tps-susp-'.bin2hex(random_bytes(4));mkdir($d,0700);$d=realpath($d);file_put_contents($d.'/app.key',base64_encode(random_bytes(32)));chmod($d.'/app.key',0600);
putenv('TWC_PRIVATE_DIR='.$d);define('WEB_CORE_ENVIRONMENT','staging');
require __DIR__.'/../backend/site-config.php';require __DIR__.'/../backend/security/tps-security.php';
$s=TpsSecurity::forInstall($d,['staging.upakk.com'],fn($u,$f)=>['status'=>200,'body'=>json_encode(['success'=>true])]);
$s->saveKeys('1x00000000000000000000AA','1x0000000000000000000000000000000AA',[]);$s->activate(['login'=>true],'t','');
file_put_contents($d.'/plugin-runtime.json',json_encode(['plugins'=>['tps-security'=>['suspended'=>true]]]));chmod($d.'/plugin-runtime.json',0600);
if(tpsSecurity()!==null||tpsSecurityGuardPost(['action'=>'login'],'')!==null)throw new RuntimeException('suspended must disable protection');
foreach(glob($d.'/{,.}*',GLOB_BRACE) as $f)if(is_file($f))unlink($f);rmdir($d);
echo "TPS Security sospeso dall'interruttore: protezioni ferme, nessun errore\n";
