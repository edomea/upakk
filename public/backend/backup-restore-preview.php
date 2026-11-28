<?php
declare(strict_types=1);
require_once __DIR__.'/backup-engine.php';
require_once __DIR__.'/backup-bundle.php';
require_once __DIR__.'/backup-snapshot.php';
require_once __DIR__.'/backup-mysql.php';
// Phase 0.2.4.3: bounded, read-only verified inspection and OPTIONAL file-only isolated extraction.
// No live DB import, production filesystem mutations or web actions.
const TWC_RESTORE_MAX=16777216;
function twcRestoreVerifiedPlaintext($encrypted,string $recovery,int $limit=TWC_RESTORE_MAX):string{
 if(!is_resource($encrypted)||$limit<1||$limit>TWC_RESTORE_MAX)throw new InvalidArgumentException('restore limit');
 $secret=base64_decode($recovery,true);
 if($secret===false||strlen($secret)!==SODIUM_CRYPTO_BOX_SECRETKEYBYTES)throw new InvalidArgumentException('restore key');
 try{
  $pub=sodium_crypto_box_publickey_from_secretkey($secret);
  $pair=sodium_crypto_box_keypair_from_secretkey_and_publickey($secret,$pub);
  if(twcBackupReadExact($encrypted,strlen(TWC_BACKUP_MAGIC))!==TWC_BACKUP_MAGIC)throw new RuntimeException('restore archive header');
  $sealed=twcBackupReadExact($encrypted,SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES+SODIUM_CRYPTO_BOX_SEALBYTES);
  $key=sodium_crypto_box_seal_open($sealed,$pair);
  if($key===false)throw new RuntimeException('restore key mismatch');
  $header=twcBackupReadExact($encrypted,SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
  $state=sodium_crypto_secretstream_xchacha20poly1305_init_pull($header,$key);
  $data='';$digest=hash_init('sha256');
  while(true){
   $n=unpack('N',twcBackupReadExact($encrypted,4))[1];
   if($n<SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES||$n>TWC_BACKUP_CHUNK+SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES)throw new RuntimeException('restore frame size');
   $result=sodium_crypto_secretstream_xchacha20poly1305_pull($state,twcBackupReadExact($encrypted,$n));
   if($result===false)throw new RuntimeException('restore archive authentication');
   [$plain,$tag]=$result;
   if($tag===SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL){
    $expected=json_decode($plain,true,8,JSON_THROW_ON_ERROR);
    $actual=['bytes'=>strlen($data),'sha256'=>hash_final($digest)];
    if($expected!==$actual||fread($encrypted,1)!==''||!feof($encrypted))throw new RuntimeException('restore final integrity');
    return $data;
   }
   if($tag!==SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE||strlen($data)+strlen($plain)>$limit)throw new RuntimeException('restore content limit');
   hash_update($digest,$plain);$data.=$plain;
  }
 }finally{
  foreach(['secret','pair','key','state'] as $var)if(isset($$var)&&is_string($$var))sodium_memzero($$var);
 }
}
function twcRestoreBundleSections(string $bundle):array{
 $n=strlen($bundle);$offset=0;
 $read=static function(int $len)use(&$bundle,&$offset,$n):string{
  if($len<0||$offset+$len>$n)throw new RuntimeException('restore bundle truncated');
  $s=substr($bundle,$offset,$len);$offset+=$len;return $s;
 };
 if($read(strlen(TWC_BUNDLE_MAGIC))!==TWC_BUNDLE_MAGIC)throw new RuntimeException('restore bundle format');
 $sections=[];$active='D';$hash=hash_init('sha256');$content='';
 while($offset<$n){
  $tag=$read(1);$size=unpack('N',$read(4))[1];
  if($size>TWC_BUNDLE_MAX_CHUNK)throw new RuntimeException('restore bundle frame');
  $payload=$read($size);
  if($tag==='E'&&$active==='E'&&$size===0&&$offset===$n)return $sections;
  if($tag===$active&&$size>0){$content.=$payload;hash_update($hash,$payload);continue;}
  if($tag===strtolower($active)){
   $record=json_decode($payload,true,8,JSON_THROW_ON_ERROR);
   if($record!==['bytes'=>strlen($content),'sha256'=>hash_final($hash)]||$content==='')throw new RuntimeException('restore section digest');
   $sections[$active==='D'?'database':'files']=$content;
   $active=$active==='D'?'F':'E';$content='';$hash=hash_init('sha256');continue;
  }
  throw new RuntimeException('restore unexpected section');
 }
 throw new RuntimeException('restore missing end');
}
function twcRestoreInspectDatabase(string $payload,string $prefix):array{
 if(!preg_match('/^[a-z][a-z0-9_]{0,39}$/D',$prefix)||!str_starts_with($payload,TWC_DB_FORMAT))throw new RuntimeException('restore database format');
 $lines=explode("\n",substr($payload,strlen(TWC_DB_FORMAT)));if(array_pop($lines)!=='')throw new RuntimeException('restore database termination');
 if(count($lines)<2)throw new RuntimeException('restore database records');
 $head=json_decode(array_shift($lines),true,32,JSON_THROW_ON_ERROR);
 if(($head['type']??null)!=='database'||($head['format']??null)!==1||!is_int($head['tables']??null))throw new RuntimeException('restore database header');
 $tables=[];$active=null;$count=0;$rows=0;$ended=false;
 foreach($lines as $line){
  if(strlen($line)>TWC_DB_RECORD_LIMIT)throw new RuntimeException('restore record too long');
  $e=json_decode($line,true,32,JSON_THROW_ON_ERROR);
  if(!is_array($e)||!is_string($e['type']??null)||$ended)throw new RuntimeException('restore database record');
  switch($e['type']){
   case 'table':
    $name=$e['name']??null;
    if($active!==null||!is_string($name)||!preg_match('/^[a-zA-Z0-9_]{1,64}$/D',$name)||!str_starts_with($name,$prefix)||isset($tables[$name])||!is_string($e['create']??null)||!is_array($e['columns']??null)||!count($e['columns']))throw new RuntimeException('restore table definition');
    if(count(array_unique($e['columns']))!==count($e['columns']))throw new RuntimeException('restore duplicate column');
    foreach($e['columns'] as $col)if(!is_string($col)||!preg_match('/^[a-zA-Z0-9_]{1,64}$/D',$col))throw new RuntimeException('restore column');
    $tables[$name]=['columns'=>count($e['columns']),'rows'=>0];$active=$name;$count++;break;
   case 'row':
    if($active===null||!is_array($e['values']??null)||count($e['values'])!==$tables[$active]['columns'])throw new RuntimeException('restore row');
    foreach($e['values'] as $v)if($v!==null&&(!is_string($v)||base64_decode($v,true)===false))throw new RuntimeException('restore binary value');
    $tables[$active]['rows']++;$rows++;break;
   case 'end_table':
    if($active===null||($e['name']??null)!==$active||($e['rows']??null)!==$tables[$active]['rows'])throw new RuntimeException('restore table count');
    $active=null;break;
   case 'end':
    if($active!==null||($e['tables']??null)!==$count||($e['rows']??null)!==$rows||$head['tables']!==$count)throw new RuntimeException('restore database counts');
    $ended=true;break;
   default:throw new RuntimeException('restore unknown record');
  }
 }
 if(!$ended)throw new RuntimeException('restore missing database end');
 return ['tables'=>$count,'rows'=>$rows,'names'=>array_keys($tables)];
}
function twcRestoreInspectFiles(string $payload,int $maxFiles=10000):array{
 $header=strlen(TWC_FILES_MAGIC);
 if(!str_starts_with($payload,TWC_FILES_MAGIC)||strlen($payload)<$header+4)throw new RuntimeException('restore files header');
 $size=unpack('N',substr($payload,$header,4))[1];$start=$header+4;
 if($size>8388608||strlen($payload)<$start+$size)throw new RuntimeException('restore manifest size');
 $meta=json_decode(substr($payload,$start,$size),true,64,JSON_THROW_ON_ERROR);
 if(!is_array($meta)||($meta['format']??null)!==1||!is_array($meta['files']??null)||count($meta['files'])>$maxFiles)throw new RuntimeException('restore manifest');
 $pos=$start+$size;$files=[];$seen=[];
 foreach($meta['files'] as $item){
  if(!is_array($item)||!is_string($item['path']??null)||!is_int($item['size']??null)||$item['size']<0||!is_string($item['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$item['sha256']))throw new RuntimeException('restore file entry');
  $name=$item['path'];
  if(strlen($name)>1065||isset($seen[$name])||!preg_match('~^[a-z][a-z0-9_-]{0,39}/[^/]+(?:/[^/]+)*$~Du',$name))throw new RuntimeException('restore path');
  foreach(explode('/',$name) as $segment)if($segment==='.'||$segment==='..'||preg_match('/[\\x00-\\x1f\\x7f\\\\]/',$segment))throw new RuntimeException('restore traversal');
  $seen[$name]=true;
  if($item['size']>strlen($payload)-$pos)throw new RuntimeException('restore file truncated');
  $bytes=substr($payload,$pos,$item['size']);$pos+=$item['size'];
  if(!hash_equals($item['sha256'],hash('sha256',$bytes)))throw new RuntimeException('restore file checksum');
  $files[$name]=$bytes;
 }
 if($pos!==strlen($payload))throw new RuntimeException('restore file trailing bytes');
 return $files;
}
function twcRestoreInspect($encrypted,string $recovery,string $databasePrefix):array{
 $plaintext=twcRestoreVerifiedPlaintext($encrypted,$recovery);
 try{
  $sections=twcRestoreBundleSections($plaintext);
  $db=twcRestoreInspectDatabase($sections['database'],$databasePrefix);
  $files=twcRestoreInspectFiles($sections['files']);
  return ['database'=>$db,'files'=>array_map('strlen',$files)];
 }finally{sodium_memzero($plaintext);}
}
// Only an existing, empty, mode 0700 directory outside the live app may be used.
// A production restorer will need streaming extraction and isolated database import; this is a bounded fixture-only preview.
function twcRestoreFilesIsolated($encrypted,string $recovery,string $prefix,string $destination):array{
 $root=realpath($destination);
 if($root===false||$root!==$destination||is_link($destination)||!is_dir($root)||(fileperms($root)&0777)!==0700||count(scandir($root))!==2)throw new RuntimeException('restore target not empty/private');
 $plaintext=twcRestoreVerifiedPlaintext($encrypted,$recovery);
 try{
  $parts=twcRestoreBundleSections($plaintext);$db=twcRestoreInspectDatabase($parts['database'],$prefix);
  $files=twcRestoreInspectFiles($parts['files']);
  foreach($files as $relative=>$bytes){
   $segments=explode('/',$relative);$leaf=array_pop($segments);$dir=$root;
   foreach($segments as $segment){
    $dir.='/'.$segment;
    if(is_link($dir))throw new RuntimeException('restore symlink');
    if(!is_dir($dir)&&!mkdir($dir,0700))throw new RuntimeException('restore directory');
   }
   $path=$dir.'/'.$leaf;if(file_exists($path)||is_link($path))throw new RuntimeException('restore file collision');
   $f=fopen($path,'xb');if(!$f)throw new RuntimeException('restore write');
   try{if(!chmod($path,0600))throw new RuntimeException('restore permissions');twcBackupWriteAll($f,$bytes);}finally{fclose($f);}
  }
  return ['database'=>$db,'files'=>array_keys($files)];
 }finally{sodium_memzero($plaintext);}
}
