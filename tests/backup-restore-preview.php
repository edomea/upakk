<?php
declare(strict_types=1);
require __DIR__.'/../backend/backup-restore-preview.php';
function xcheck(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
function xreject(callable $f):void{try{$f();}catch(Throwable $e){return;}throw new RuntimeException('accepted '.$e??'invalid');}
function xmem(string $s){$f=fopen('php://memory','w+b');fwrite($f,$s);rewind($f);return $f;}
$database=TWC_DB_FORMAT;
$database.=json_encode(['type'=>'database','format'=>1,'tables'=>1])."\n";
$database.=json_encode(['type'=>'table','name'=>'twc_test','create'=>'CREATE TABLE twc_test (id INT)','columns'=>['id']])."\n";
$database.=json_encode(['type'=>'row','values'=>[base64_encode('7')]])."\n";
$database.=json_encode(['type'=>'end_table','name'=>'twc_test','rows'=>1])."\n";
$database.=json_encode(['type'=>'end','tables'=>1,'rows'=>1])."\n";
$bytes="safe\0fixture";$name='assets/sample.bin';
$manifest=json_encode(['format'=>1,'files'=>[['path'=>$name,'size'=>strlen($bytes),'sha256'=>hash('sha256',$bytes)]]]);
$files=TWC_FILES_MAGIC.pack('N',strlen($manifest)).$manifest.$bytes;
$bundle=implode('',iterator_to_array(twcBundleParts([$database],[$files]),false));
$keys=twcBackupKeypair();$cipher=xmem('');twcBackupEncryptParts(twcBundleParts([$database],[$files]),$cipher,$keys['public']);rewind($cipher);
$report=twcRestoreInspect($cipher,$keys['recovery'],'twc_');
xcheck($report['database']['rows']===1&&($report['files'][$name]??null)===strlen($bytes),'report');
rewind($cipher);xreject(fn()=>twcRestoreInspect($cipher,twcBackupKeypair()['recovery'],'twc_'));
rewind($cipher);xreject(fn()=>twcRestoreInspect($cipher,$keys['recovery'],'other_'));
$root=sys_get_temp_dir().'/twc-isolated-'.bin2hex(random_bytes(8));mkdir($root,0700);
try{
 rewind($cipher);$result=twcRestoreFilesIsolated($cipher,$keys['recovery'],'twc_',$root);
 xcheck(file_get_contents($root.'/'.$name)===$bytes,'restored fixture');xcheck((fileperms($root.'/'.$name)&0777)===0600,'private file');
 rewind($cipher);xreject(fn()=>twcRestoreFilesIsolated($cipher,$keys['recovery'],'twc_',$root));
}finally{@unlink($root.'/'.$name);@rmdir($root.'/assets');@rmdir($root);fclose($cipher);}
$bad=substr($files,0,-2);xreject(fn()=>twcRestoreInspectFiles($bad));
$traversal='../escape';$meta=json_encode(['format'=>1,'files'=>[['path'=>$traversal,'size'=>1,'sha256'=>hash('sha256','x')]]]);xreject(fn()=>twcRestoreInspectFiles(TWC_FILES_MAGIC.pack('N',strlen($meta)).$meta.'x'));
$duplicate=json_encode(['format'=>1,'files'=>[['path'=>'assets/a','size'=>1,'sha256'=>hash('sha256','x')],['path'=>'assets/a','size'=>1,'sha256'=>hash('sha256','x')]]]);xreject(fn()=>twcRestoreInspectFiles(TWC_FILES_MAGIC.pack('N',strlen($duplicate)).$duplicate.'xx'));
echo "Isolated authenticated restore preview checks passed\n";
