<?php
declare(strict_types=1);
// Funzioni crittografiche di base del Core (file privati, chiave d'istanza, secretbox), condivise da index.php e dal cron
// (Runtime 1.6: l'SMTP del Core cifrato con la chiave d'istanza serve anche ai plugin che inviano email dal cron).
function validPrivate(string $path,int $mode):bool{return !is_link($path)&&realpath($path)===$path&&(fileperms($path)&0777)===$mode;}
function keyRead(string $dir):string{$p=$dir.'/app.key';if(!is_file($p)||!validPrivate($p,0600))throw new RuntimeException('key');$k=file_get_contents($p);if(!is_string($k))throw new RuntimeException('key');return webCoreDecodeKey($k);}
function seal(string $s,string $k):string{$n=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);return base64_encode($n.sodium_crypto_secretbox($s,$n,$k));}
function unseal(string $s,string $k):string{$v=base64_decode($s,true);if($v===false||strlen($v)<=24)throw new RuntimeException('crypto');$p=sodium_crypto_secretbox_open(substr($v,24),substr($v,0,24),$k);if($p===false)throw new RuntimeException('crypto');return $p;}
