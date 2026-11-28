<?php
declare(strict_types=1);
// Source allowlist is provided by the authenticated scheduler; this module has no hardcoded paths.
// Snapshot payload: magic + 4-byte manifest length + JSON manifest + concatenated file bytes.
const TWC_FILES_MAGIC="TWCFILES1\n";
function twcSnapshotInventory(array $roots,int $maxFiles=10000,int $maxManifest=8388608):array{
 if(!$roots||$maxFiles<1)throw new InvalidArgumentException('snapshot roots');
 $files=[];$namespaces=[];
 foreach($roots as $namespace=>$root){
  if(!is_string($namespace)||!preg_match('/^[a-z][a-z0-9_-]{0,39}$/D',$namespace)||!is_string($root)||isset($namespaces[$namespace]))throw new InvalidArgumentException('snapshot namespace');
  $base=realpath($root);
  if($base===false||$base!==$root||!is_dir($base)||is_link($root))throw new RuntimeException('snapshot root');
  $namespaces[$namespace]=true;
  $walk=function(string $directory,string $relative)use(&$walk,&$files,$base,$namespace,$maxFiles):void{
   foreach(new DirectoryIterator($directory) as $item){
    if($item->isDot())continue;
    if($item->isLink())throw new RuntimeException('snapshot symlink forbidden');
    $name=$item->getFilename();
    if(str_contains($name,"\0")||$name==='.'||$name==='..')throw new RuntimeException('snapshot path');
    $part=$relative===''?$name:$relative.'/'.$name;
    if(strlen($part)>1024)throw new RuntimeException('snapshot path too long');
    $path=$item->getPathname();
    if($item->isDir()){$walk($path,$part);continue;}
    if(!$item->isFile()||!is_readable($path))throw new RuntimeException('snapshot unsupported object');
    $canonical=realpath($path);
    if($canonical===false||!str_starts_with($canonical,$base.'/'))throw new RuntimeException('snapshot escape');
    if(count($files)>=$maxFiles)throw new RuntimeException('snapshot file limit');
    $stat=stat($canonical);if($stat===false||$stat['size']<0)throw new RuntimeException('snapshot stat');
    $checksum=hash_file('sha256',$canonical);if($checksum===false)throw new RuntimeException('snapshot hash');
    $files[]=['name'=>$namespace.'/'.$part,'size'=>$stat['size'],'sha256'=>$checksum,'path'=>$canonical,'mtime'=>$stat['mtime']];
   }
  };
  $walk($base,'');
 }
 usort($files,static fn($a,$b)=>strcmp($a['name'],$b['name']));
 $entries=array_map(static fn($row)=>['path'=>$row['name'],'size'=>$row['size'],'sha256'=>$row['sha256']],$files);
 $manifest=json_encode(['format'=>1,'files'=>$entries],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
 if(strlen($manifest)>$maxManifest)throw new RuntimeException('snapshot manifest too large');
 return ['manifest'=>$manifest,'files'=>$files];
}
function twcSnapshotParts(array $inventory):Generator{
 $manifest=$inventory['manifest']??null;$files=$inventory['files']??null;
 if(!is_string($manifest)||!is_array($files)||strlen($manifest)>8388608)throw new InvalidArgumentException('inventory');
 yield TWC_FILES_MAGIC.pack('N',strlen($manifest));
 for($offset=0,$len=strlen($manifest);$offset<$len;$offset+=TWC_BACKUP_CHUNK)yield substr($manifest,$offset,TWC_BACKUP_CHUNK);
 foreach($files as $file){
  $path=$file['path'];if(is_link($path)||!is_file($path))throw new RuntimeException('snapshot file disappeared');
  $before=stat($path);
  if($before===false||$before['size']!==$file['size']||$before['mtime']!==$file['mtime'])throw new RuntimeException('snapshot changed before reading');
  $stream=fopen($path,'rb');if(!$stream)throw new RuntimeException('snapshot read');
  $digest=hash_init('sha256');$remaining=$file['size'];
  try{
   while($remaining>0){
    $chunk=fread($stream,min(TWC_BACKUP_CHUNK,$remaining));
    if($chunk===false||$chunk==='')throw new RuntimeException('snapshot short read');
    hash_update($digest,$chunk);$remaining-=strlen($chunk);yield $chunk;
   }
  }finally{fclose($stream);}
  clearstatcache(true,$path);$after=stat($path);
  if($after===false||$after['size']!==$file['size']||$after['mtime']!==$file['mtime']||!hash_equals($file['sha256'],hash_final($digest)))throw new RuntimeException('snapshot modified during read');
 }
}
