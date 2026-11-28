<?php
declare(strict_types=1);
// TWC plugin package administration v1. This file NEVER executes plugin PHP.
// Install approved packages only from the Core technical administrator workflow.
// Storage root must reside OUTSIDE webroot and be owned by the PHP service user.
const TWC_PLUGIN_MAX_ZIP=33554432;
const TWC_PLUGIN_MAX_UNCOMPRESSED=67108864;
const TWC_PLUGIN_MAX_FILES=500;
function twcPluginId(mixed $id):string{
 if(!is_string($id)||!preg_match('/^[a-z][a-z0-9-]{2,63}$/D',$id))throw new InvalidArgumentException('plugin id');
 return $id;
}
function twcPluginManifest(array $data):array{
 $id=twcPluginId($data['id']??null);
 $version=$data['version']??null;$name=$data['name']??null;
 if(!is_string($version)||!preg_match('/^[0-9]+\\.[0-9]+\\.[0-9]+(?:-[0-9A-Za-z.-]+)?$/D',$version))throw new InvalidArgumentException('plugin version');
 if(!is_string($name)||$name===''||strlen($name)>120||preg_match('/[\\x00-\\x1f\\x7f]/',$name))throw new InvalidArgumentException('plugin name');
 $main=$data['entrypoint']??null;
 if(!is_string($main)||!preg_match('~^src/[a-zA-Z0-9_./-]+\\.php$~D',$main)||str_contains($main,'..'))throw new InvalidArgumentException('plugin entrypoint');
 $minimum=$data['api']??null;if($minimum!=='twc-plugin-api-1')throw new InvalidArgumentException('plugin api');
 if(isset($data['capabilities'])&&(!is_array($data['capabilities'])||count($data['capabilities'])>30))throw new InvalidArgumentException('plugin capabilities');
 foreach($data['capabilities']??[] as $cap)if(!is_string($cap)||!preg_match('/^[a-z][a-z0-9_.-]{1,63}$/D',$cap))throw new InvalidArgumentException('plugin capability');
 return ['id'=>$id,'version'=>$version,'name'=>$name,'api'=>$minimum,'entrypoint'=>$main,'capabilities'=>array_values($data['capabilities']??[])];
}
function twcPluginStorage(string $root):string{
 $real=realpath($root);
 if($real===false||$root!==$real||is_link($root)||!is_dir($root)||(fileperms($root)&0777)!==0700)throw new RuntimeException('plugin storage must be an existing private canonical directory');
 foreach(['packages','staging','disabled'] as $name){
  $path=$root.'/'.$name;
  if(!file_exists($path)&&!mkdir($path,0700))throw new RuntimeException('plugin storage mkdir');
  if(is_link($path)||!is_dir($path)||(fileperms($path)&0777)!==0700)throw new RuntimeException('plugin storage unsafe');
 }
 return $real;
}
function twcPluginPath(string $entry):string{
 if(strlen($entry)<1||strlen($entry)>220||str_contains($entry,"\\")||str_starts_with($entry,'/')||preg_match('~(^|/)(\\.|\\.\\.)(/|$)|//|[\\x00-\\x1f\\x7f]~D',$entry)||!preg_match('~^[A-Za-z0-9_./-]+$~D',$entry))throw new RuntimeException('plugin archive path');
 return $entry;
}
function twcPluginPlanZip(string $zipPath,string $signatureBase64,string $trustedPublicBase64):array{
 if(!is_file($zipPath)||is_link($zipPath)||filesize($zipPath)>TWC_PLUGIN_MAX_ZIP||filesize($zipPath)<64)throw new RuntimeException('plugin zip size');
 $public=base64_decode($trustedPublicBase64,true);$signature=base64_decode($signatureBase64,true);
 if(!is_string($public)||strlen($public)!==SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES||!is_string($signature)||strlen($signature)!==SODIUM_CRYPTO_SIGN_BYTES)throw new RuntimeException('plugin signature format');
 $digest=hash_file('sha256',$zipPath,true);
 if($digest===false||!sodium_crypto_sign_verify_detached($signature,$digest,$public))throw new RuntimeException('plugin signature invalid');
 if(!class_exists(ZipArchive::class))throw new RuntimeException('zip extension unavailable');
 $zip=new ZipArchive();
 if($zip->open($zipPath)!==true)throw new RuntimeException('plugin zip open');
 try{
  if($zip->numFiles<2||$zip->numFiles>TWC_PLUGIN_MAX_FILES)throw new RuntimeException('plugin file count');
  $files=[];$total=0;
  for($i=0;$i<$zip->numFiles;$i++){
   $s=$zip->statIndex($i);if(!is_array($s))throw new RuntimeException('plugin entry stat');
   $entry=twcPluginPath($s['name']);
   if(str_ends_with($entry,'/'))throw new RuntimeException('plugin explicit directory entries unsupported');
   if(isset($files[strtolower($entry)]))throw new RuntimeException('plugin duplicate entry');
   $files[strtolower($entry)]=$entry;
   $total+=(int)$s['size'];if($total>TWC_PLUGIN_MAX_UNCOMPRESSED)throw new RuntimeException('plugin expanded size');
   if((int)$s['size']>TWC_PLUGIN_MAX_UNCOMPRESSED)throw new RuntimeException('plugin entry too large');
   if($zip->getExternalAttributesIndex($i,$system,$attrs)&&$system===3){
    $mode=($attrs>>16)&0170000;if($mode!==0&&$mode!==0100000)throw new RuntimeException('plugin symlink or special object');
   }
   if(!preg_match('~^(?:src|assets|resources)/|^twc-plugin\\.json$~D',$entry))throw new RuntimeException('plugin unexpected top-level file');
  }
  $json=$zip->getFromName('twc-plugin.json');
  if(!is_string($json)||strlen($json)>8192)throw new RuntimeException('plugin manifest missing');
  $manifest=twcPluginManifest(json_decode($json,true,20,JSON_THROW_ON_ERROR));
  if(!isset($files[strtolower($manifest['entrypoint'])]))throw new RuntimeException('plugin entrypoint missing');
  return ['manifest'=>$manifest,'files'=>array_values($files),'digest'=>bin2hex($digest),'total'=>$total];
 }finally{$zip->close();}
}
function twcPluginInstallZip(string $root,string $zipPath,string $signatureBase64,string $trustedPublicBase64):array{
 $root=twcPluginStorage($root);
 $plan=twcPluginPlanZip($zipPath,$signatureBase64,$trustedPublicBase64);$id=$plan['manifest']['id'];
 if($id==='twc-backend'||str_starts_with($id,'twc-core-'))throw new RuntimeException('reserved plugin id');
 $lock=fopen($root.'/.lock','c+b');if(!$lock)throw new RuntimeException('plugin lock');
 try{
  if(!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('plugin manager busy');
  if(file_exists($root.'/packages/'.$id)||file_exists($root.'/disabled/'.$id))throw new RuntimeException('plugin already registered');
  $temp=$root.'/staging/'.$id.'-'.bin2hex(random_bytes(8));
  if(!mkdir($temp,0700))throw new RuntimeException('plugin staging');
  if(!hash_equals($plan['digest'],hash_file('sha256',$zipPath)))throw new RuntimeException('plugin zip changed');
  $zip=new ZipArchive();if($zip->open($zipPath)!==true)throw new RuntimeException('plugin zip reopen');
  try{
   foreach($plan['files'] as $entry){
    $destination=$temp.'/'.$entry;$dir=dirname($destination);
    if(!is_dir($dir)&&!mkdir($dir,0700,true))throw new RuntimeException('plugin directory');
    if(is_link($dir)||file_exists($destination))throw new RuntimeException('plugin destination');
    $input=$zip->getStream($entry);if(!is_resource($input))throw new RuntimeException('plugin zip stream');
    $output=fopen($destination,'xb');if(!is_resource($output))throw new RuntimeException('plugin output');
    try{
     if(!chmod($destination,0600))throw new RuntimeException('plugin permissions');
     $remaining=$zip->statName($entry)['size'];$hash=hash_init('sha256');
     while($remaining>0){$data=fread($input,min(1048576,$remaining));if($data===false||$data==='')throw new RuntimeException('plugin short read');$len=strlen($data);$remaining-=$len;hash_update($hash,$data);twcPluginWrite($output,$data);}
    }finally{fclose($input);fclose($output);}
   }
   $metadata=['manifest'=>$plan['manifest'],'archive_sha256'=>$plan['digest'],'enabled'=>false,'installed_utc'=>gmdate('c')];
   $state=json_encode($metadata,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
   if(file_put_contents($temp.'/.twc-state.json',$state,LOCK_EX)===false||!chmod($temp.'/.twc-state.json',0600))throw new RuntimeException('plugin metadata');
   if(!hash_equals($plan['digest'],hash_file('sha256',$zipPath)))throw new RuntimeException('plugin zip changed during extraction');
   if(!rename($temp,$root.'/disabled/'.$id))throw new RuntimeException('plugin publish');
  }finally{$zip->close();if(is_dir($temp))twcPluginDeleteTree($temp);}
  return $metadata;
 }finally{flock($lock,LOCK_UN);fclose($lock);}
}
function twcPluginWrite($stream,string $bytes):void{
 $len=strlen($bytes);for($off=0;$off<$len;){$n=fwrite($stream,substr($bytes,$off));if($n===false||$n===0)throw new RuntimeException('plugin write');$off+=$n;}
}
function twcPluginDeleteTree(string $path):void{
 if(is_link($path))throw new RuntimeException('plugin symlink in tree');
 foreach(new DirectoryIterator($path) as $entry){
  if($entry->isDot())continue;
  $item=$entry->getPathname();
  if($entry->isLink())throw new RuntimeException('plugin symlink in tree');
  if($entry->isDir())twcPluginDeleteTree($item);elseif($entry->isFile())unlink($item);else throw new RuntimeException('plugin unsupported file');
 }
 if(!rmdir($path))throw new RuntimeException('plugin remove directory');
}
function twcPluginList(string $root):array{
 $root=twcPluginStorage($root);$list=[];
 foreach(['packages'=>'enabled','disabled'=>'disabled'] as $folder=>$state){
  foreach(new DirectoryIterator($root.'/'.$folder) as $entry){
   if($entry->isDot())continue;
   if($entry->isLink()||!$entry->isDir())throw new RuntimeException('plugin registry invalid');
   $id=twcPluginId($entry->getFilename());
   $data=json_decode(file_get_contents($entry->getPathname().'/.twc-state.json'),true,32,JSON_THROW_ON_ERROR);
   $manifest=twcPluginManifest($data['manifest']);
   if($manifest['id']!==$id)throw new RuntimeException('plugin registry mismatch');
   $list[$id]=['manifest'=>$manifest,'state'=>$state,'digest'=>$data['archive_sha256']??''];
  }
 }
 ksort($list);return $list;
}

function twcPluginPrepareStorage(string $root):string{
 if(is_link($root))throw new RuntimeException('plugin root symlink');
 if(!is_dir($root)&&!mkdir($root,0700))throw new RuntimeException('plugin root create');
 if((fileperms($root)&0777)!==0700)throw new RuntimeException('plugin root permissions');
 return twcPluginStorage($root);
}
function twcPluginRemoveDisabled(string $root,string $id):void{
 $root=twcPluginStorage($root);$id=twcPluginId($id);
 if($id==='twc-backend'||str_starts_with($id,'twc-core-'))throw new RuntimeException('protected plugin');
 $lock=fopen($root.'/.lock','c+b');if(!$lock)throw new RuntimeException('plugin lock');
 try{
  if(!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('plugin busy');
  $source=$root.'/disabled/'.$id;
  if(!is_dir($source)||is_link($source)||is_dir($root.'/packages/'.$id))throw new RuntimeException('plugin not safely removable');
  $state=json_decode(file_get_contents($source.'/.twc-state.json'),true,16,JSON_THROW_ON_ERROR);
  if(($state['manifest']['id']??null)!==$id||($state['enabled']??null)!==false)throw new RuntimeException('plugin enabled or invalid');
  $quarantine=$root.'/staging/quarantine-'.$id.'-'.bin2hex(random_bytes(8));
  if(!rename($source,$quarantine))throw new RuntimeException('plugin quarantine');
  // Failure after quarantine leaves data recoverable by authorized server owner.
  twcPluginDeleteTree($quarantine);
 }finally{flock($lock,LOCK_UN);fclose($lock);}
}
