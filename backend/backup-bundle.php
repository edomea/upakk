<?php
declare(strict_types=1);
// Versioned plaintext bundle, designed to be fed only into the authenticated backup encryption engine.
// Frame: one ASCII tag, unsigned 32-bit network-order size, bytes. End tag follows both sections.
// The verifier validates section ordering, lengths and the final per-section digest/count.
// Never publish or restore a bundle before external authenticated decryption has succeeded.
const TWC_BUNDLE_MAGIC="TWCBUNDLE1\n";
const TWC_BUNDLE_MAX_CHUNK=1048576;
function twcBundleFrame(string $tag,string $data):Generator{
 if(strlen($tag)!==1||strlen($data)>TWC_BUNDLE_MAX_CHUNK)throw new RuntimeException('bundle frame');
 yield $tag.pack('N',strlen($data));
 if($data!=='')yield $data;
}
function twcBundleSection(string $tag,iterable $parts):Generator{
 $digest=hash_init('sha256');$total=0;
 foreach($parts as $part){
  if(!is_string($part)||strlen($part)>TWC_BUNDLE_MAX_CHUNK)throw new RuntimeException('bundle chunk');
  if($part==='')continue;
  $total+=strlen($part);hash_update($digest,$part);
  yield from twcBundleFrame($tag,$part);
 }
 $summary=json_encode(['bytes'=>$total,'sha256'=>hash_final($digest)],JSON_THROW_ON_ERROR);
 yield from twcBundleFrame(strtolower($tag),$summary);
}
function twcBundleParts(iterable $database,iterable $files):Generator{
 yield TWC_BUNDLE_MAGIC;
 yield from twcBundleSection('D',$database);
 yield from twcBundleSection('F',$files);
 yield from twcBundleFrame('E','');
}
function twcBundleRead($in,int $count):string{
 if(!is_resource($in)||$count<0||$count>TWC_BUNDLE_MAX_CHUNK)throw new RuntimeException('bundle read');
 $data='';while(strlen($data)<$count){$part=fread($in,$count-strlen($data));if($part===false||$part==='')throw new RuntimeException('bundle truncated');$data.=$part;}
 return $data;
}
function twcBundleVerify($in):array{
 if(twcBundleRead($in,strlen(TWC_BUNDLE_MAGIC))!==TWC_BUNDLE_MAGIC)throw new RuntimeException('bundle magic');
 $section='D';$digest=hash_init('sha256');$length=0;$out=[];
 while(true){
  $tag=twcBundleRead($in,1);
  $size=unpack('N',twcBundleRead($in,4))[1];if($size>TWC_BUNDLE_MAX_CHUNK)throw new RuntimeException('bundle frame too large');
  $payload=twcBundleRead($in,$size);
  if($tag==='E'&&$section==='E'&&$size===0){
   if(fread($in,1)!==''||!feof($in))throw new RuntimeException('bundle trailing data');
   return $out;
  }
  if($tag===$section){
   if($size===0)throw new RuntimeException('bundle empty frame');
   hash_update($digest,$payload);$length+=$size;continue;
  }
  if($tag===strtolower($section)){
   $summary=json_decode($payload,true,8,JSON_THROW_ON_ERROR);
   $actual=['bytes'=>$length,'sha256'=>hash_final($digest)];
   if(!is_array($summary)||$summary!==$actual||$length===0)throw new RuntimeException('bundle section integrity');
   $out[$section==='#'?'unknown':($section==='D'?'database':'files')]=$actual;
   $section=$section==='D'?'F':'E';
   $digest=hash_init('sha256');$length=0;continue;
  }
  throw new RuntimeException('bundle unexpected section');
 }
}
