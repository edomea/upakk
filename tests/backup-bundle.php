<?php
declare(strict_types=1);
require __DIR__.'/../backend/backup-engine.php';require __DIR__.'/../backend/backup-bundle.php';
function twcCheck(bool $x,string $m):void{if(!$x)throw new RuntimeException($m);}
function twcBad(callable $f):void{try{$f();}catch(Throwable $e){return;}throw new RuntimeException('expected rejection');}
function twcMem(string $bytes){$s=fopen('php://temp','w+b');fwrite($s,$bytes);rewind($s);return $s;}
$db=["TWCDB1\n",'{"type":"database","format":1,"tables":1}'."\n"];$fs=["TWCFILES1\n",'{"format":1,"files":[]}'."\n"];
$plain=implode('',iterator_to_array(twcBundleParts($db,$fs),false));
$stream=twcMem($plain);$result=twcBundleVerify($stream);fclose($stream);
twcCheck($result['database']['bytes']===strlen(implode('',$db)),'database size');
twcCheck($result['files']['bytes']===strlen(implode('',$fs)),'files size');
$keys=twcBackupKeypair();$cipher=fopen('php://temp','w+b');
$expected=twcBackupEncryptParts(twcBundleParts($db,$fs),$cipher,$keys['public']);rewind($cipher);
twcCheck(twcBackupVerify($cipher,$keys['recovery'])===$expected,'authenticated container');fclose($cipher);
$check=function(string $bytes){$s=twcMem($bytes);try{twcBundleVerify($s);}finally{fclose($s);}};
twcBad(fn()=>$check(substr($plain,0,-1)));
twcBad(fn()=>$check($plain.'unexpected'));
twcBad(fn()=>$check(str_replace('TWCDB1','CORRUPT',$plain)));
twcBad(fn()=>$check(str_replace('TWCBUNDLE1','TWCBUNDLE2',$plain)));
twcBad(fn()=>$check(str_replace('TWCFILES1','NOTFILES1',$plain)));
twcBad(fn()=>$check(substr($plain,0,11).'E'.pack('N',0)));
echo "Bundle stream and integrity checks passed\n";
