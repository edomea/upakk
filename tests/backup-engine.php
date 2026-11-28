<?php
declare(strict_types=1);
require __DIR__.'/../backend/backup-engine.php';
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);}
function rejects(callable $fn,string $label):void{try{$fn();}catch(Throwable $e){return;}throw new RuntimeException('accepted '.$label);}
function fixture(string $data){$s=fopen('php://temp','w+b');fwrite($s,$data);rewind($s);return $s;}
$keys=twcBackupKeypair();$wrong=twcBackupKeypair();
foreach(['',random_bytes(30),random_bytes(TWC_BACKUP_CHUNK+41)] as $data){
 $in=fixture($data);$out=fopen('php://temp','w+b');$expected=twcBackupEncrypt($in,$out,$keys['public']);rewind($out);$bytes=stream_get_contents($out);fclose($in);fclose($out);
 $open=function(string $b,string $k):array{$s=fixture($b);try{return twcBackupVerify($s,$k);}finally{fclose($s);}};
 check($open($bytes,$keys['recovery'])===$expected,'roundtrip');check($expected['sha256']===hash('sha256',$data),'digest');
 rejects(fn()=>$open($bytes,$wrong['recovery']),'wrong key');
 rejects(fn()=>$open(substr($bytes,0,-1),$keys['recovery']),'truncation');
 rejects(fn()=>$open($bytes.'x',$keys['recovery']),'trailing data');
 $corrupt=$bytes;$corrupt[strlen($corrupt)-2]=chr(ord($corrupt[strlen($corrupt)-2])^1);rejects(fn()=>$open($corrupt,$keys['recovery']),'tampering');
}
$dir=sys_get_temp_dir().'/twcb-test-'.bin2hex(random_bytes(8));mkdir($dir,0700);
try{$s=fixture('synthetic snapshot');$a=twcBackupCreateLocal($s,$dir,$keys['public']);fclose($s);$path=$dir.'/'.$a['file'];check((fileperms($path)&0777)===0600,'permissions');check(hash_file('sha256',$path)===$a['cipher_sha256'],'cipher digest');$s=fopen($path,'rb');check(twcBackupVerify($s,$keys['recovery'])['bytes']===18,'local verify');fclose($s);$lock=fopen($dir.'/.backup.lock','c+b');flock($lock,LOCK_EX);$s=fixture('second');rejects(fn()=>twcBackupCreateLocal($s,$dir,$keys['public']),'concurrent backup');fclose($s);flock($lock,LOCK_UN);fclose($lock);}finally{foreach(scandir($dir) as $name)if($name!=='.'&&$name!=='..')unlink($dir.'/'.$name);rmdir($dir);}
echo "Encrypted snapshot container tests passed\n";
