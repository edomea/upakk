<?php
declare(strict_types=1);
// TWC encrypted backup container v1. No hosting paths, credentials or database assumptions.
const TWC_BACKUP_MAGIC="TWCBKP1\n";
const TWC_BACKUP_CHUNK=1048576;
function twcBackupWriteAll($stream,string $bytes):void{
 $offset=0;$length=strlen($bytes);
 while($offset<$length){$n=fwrite($stream,substr($bytes,$offset));if($n===false||$n===0)throw new RuntimeException('backup write');$offset+=$n;}
}
function twcBackupReadExact($stream,int $length):string{
 if($length<0||$length>TWC_BACKUP_CHUNK+1024)throw new RuntimeException('backup length');
 $out='';while(strlen($out)<$length){$part=fread($stream,$length-strlen($out));if($part===false||$part==='')throw new RuntimeException('backup truncated');$out.=$part;}return $out;
}
function twcBackupKeypair():array{
 $pair=sodium_crypto_box_keypair();
 try{return ['public'=>base64_encode(sodium_crypto_box_publickey($pair)),'recovery'=>base64_encode(sodium_crypto_box_secretkey($pair))];}finally{sodium_memzero($pair);}
}
function twcBackupPublic(string $encoded):string{
 $key=base64_decode($encoded,true);if($key===false||strlen($key)!==SODIUM_CRYPTO_BOX_PUBLICKEYBYTES)throw new InvalidArgumentException('backup public key');return $key;
}
function twcBackupFrame($out,string &$state,string $payload,int $tag):void{
 if(strlen($payload)>TWC_BACKUP_CHUNK)throw new RuntimeException('backup frame size');
 $cipher=sodium_crypto_secretstream_xchacha20poly1305_push($state,$payload,'',$tag);
 twcBackupWriteAll($out,pack('N',strlen($cipher)).$cipher);
}
// Bounded memory, authenticated final frame, per-archive key sealed to offline recovery key.
// Caller supplies a private destination directory and consistent snapshot stream.
function twcBackupEncryptParts(iterable $parts,$out,string $public):array{
 if(!is_resource($out))throw new InvalidArgumentException('backup destination');
 $pub=twcBackupPublic($public);$key=sodium_crypto_secretstream_xchacha20poly1305_keygen();
 try{
  [$state,$header]=sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
  $sealed=sodium_crypto_box_seal($key,$pub);
  twcBackupWriteAll($out,TWC_BACKUP_MAGIC.$sealed.$header);
  $digest=hash_init('sha256');$total=0;
  foreach($parts as $chunk){
   if(!is_string($chunk)||strlen($chunk)>TWC_BACKUP_CHUNK)throw new RuntimeException('backup chunk invalid');
   if($chunk==='')continue;
   hash_update($digest,$chunk);$total+=strlen($chunk);
   twcBackupFrame($out,$state,$chunk,SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);
  }
  $summary=['bytes'=>$total,'sha256'=>hash_final($digest)];
  twcBackupFrame($out,$state,json_encode($summary,JSON_THROW_ON_ERROR),SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
  if(!fflush($out))throw new RuntimeException('backup flush');
  return $summary;
 }finally{sodium_memzero($key);if(isset($state))sodium_memzero($state);}
}
function twcBackupEncrypt($in,$out,string $public):array{
 if(!is_resource($in))throw new InvalidArgumentException('backup source');
 $parts=(static function()use($in):Generator{
  while(!feof($in)){
   $chunk=fread($in,TWC_BACKUP_CHUNK);
   if($chunk===false||($chunk===''&&!feof($in)))throw new RuntimeException('backup read');
   if($chunk==='')break;
   yield $chunk;
  }
 })();
 return twcBackupEncryptParts($parts,$out,$public);
}
// Verification is read-only: decrypt into a running digest; no plaintext files created.
function twcBackupVerify($in,string $recovery):array{
 $secret=base64_decode($recovery,true);if($secret===false||strlen($secret)!==SODIUM_CRYPTO_BOX_SECRETKEYBYTES)throw new InvalidArgumentException('backup recovery key');
 try{
  $pub=sodium_crypto_box_publickey_from_secretkey($secret);$pair=sodium_crypto_box_keypair_from_secretkey_and_publickey($secret,$pub);
  if(!hash_equals(TWC_BACKUP_MAGIC,twcBackupReadExact($in,strlen(TWC_BACKUP_MAGIC))))throw new RuntimeException('backup format');
  $sealed=twcBackupReadExact($in,SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES+SODIUM_CRYPTO_BOX_SEALBYTES);
  $key=sodium_crypto_box_seal_open($sealed,$pair);if($key===false)throw new RuntimeException('backup key mismatch');
  $header=twcBackupReadExact($in,SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
  $state=sodium_crypto_secretstream_xchacha20poly1305_init_pull($header,$key);
  $digest=hash_init('sha256');$total=0;
  while(true){
   $len=unpack('N',twcBackupReadExact($in,4))[1];
   if($len<SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES||$len>TWC_BACKUP_CHUNK+SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES)throw new RuntimeException('backup frame length');
   $frame=sodium_crypto_secretstream_xchacha20poly1305_pull($state,twcBackupReadExact($in,$len));
   if($frame===false)throw new RuntimeException('backup authentication');
   [$payload,$tag]=$frame;
   if($tag===SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL){
    $actual=['bytes'=>$total,'sha256'=>hash_final($digest)];$expected=json_decode($payload,true,8,JSON_THROW_ON_ERROR);
    if($expected!==$actual||fread($in,1)!==''||!feof($in))throw new RuntimeException('backup integrity');
    return $actual;
   }
   if($tag!==SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE)throw new RuntimeException('backup tag');
   hash_update($digest,$payload);$total+=strlen($payload);
  }
 }finally{foreach(['secret','pair','key','state'] as $v)if(isset($$v)&&is_string($$v))sodium_memzero($$v);}
}
function twcBackupCreateLocal($snapshot,string $directory,string $public):array{
 $real=realpath($directory);if($real===false||$real!==$directory||!is_dir($real)||is_link($directory)||(fileperms($real)&0777)!==0700)throw new RuntimeException('backup private directory');
 $lockPath=$real.'/.backup.lock';if(is_link($lockPath))throw new RuntimeException('backup lock path');
 $lock=fopen($lockPath,'c+b');if(!$lock)throw new RuntimeException('backup lock');
 @chmod($lockPath,0600);
 if(!flock($lock,LOCK_EX|LOCK_NB)){fclose($lock);throw new RuntimeException('backup busy');}
 $id=gmdate('Ymd-His').'-'.bin2hex(random_bytes(12));$temp=$real.'/.'.$id.'.partial';$final=$real.'/backup-'.$id.'.twcb';
 try{
  $out=fopen($temp,'xb');if(!$out)throw new RuntimeException('backup create');
  try{if(!chmod($temp,0600))throw new RuntimeException('backup permissions');$result=is_resource($snapshot)?twcBackupEncrypt($snapshot,$out,$public):twcBackupEncryptParts($snapshot,$out,$public);if(function_exists('fsync')&&!fsync($out))throw new RuntimeException('backup sync');}finally{fclose($out);}
  $digest=hash_file('sha256',$temp);if($digest===false)throw new RuntimeException('backup checksum');
  if(!link($temp,$final))throw new RuntimeException('backup publish');unlink($temp);
  return ['file'=>basename($final),'cipher_sha256'=>$digest,'plaintext_bytes'=>$result['bytes']];
 }finally{if(is_file($temp))@unlink($temp);flock($lock,LOCK_UN);fclose($lock);}
}
