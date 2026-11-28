<?php
declare(strict_types=1);
require __DIR__.'/../backend/plugin-manager.php';
if(!class_exists(ZipArchive::class)){echo "ZIP extension required\n";exit(1);}
function checkPlugin(bool $p,string $m):void{if(!$p)throw new RuntimeException($m);}
function rejectsPlugin(callable $f,string $m):void{try{$f();}catch(Throwable $e){return;}throw new RuntimeException('accepted '.$m);}
$root=sys_get_temp_dir().'/twc-plugins-'.bin2hex(random_bytes(8));mkdir($root,0700);
$keys=sodium_crypto_sign_keypair();$private=sodium_crypto_sign_secretkey($keys);$public=base64_encode(sodium_crypto_sign_publickey($keys));
function signedPluginZip(string $root,array $entries,string $private):array{
 $file=tempnam($root,'fixture-');$zip=new ZipArchive();if($zip->open($file,ZipArchive::OVERWRITE)!==true)throw new RuntimeException('zip create');
 foreach($entries as $name=>$body)$zip->addFromString($name,$body);
 $zip->close();$digest=hash_file('sha256',$file,true);return [$file,base64_encode(sodium_crypto_sign_detached($digest,$private))];
}
$manifest=json_encode(['id'=>'example-plugin','version'=>'1.0.0','name'=>'Example Plugin','api'=>'twc-plugin-api-1','entrypoint'=>'src/entry.php','capabilities'=>['cms.editor']],JSON_THROW_ON_ERROR);
[$file,$signature]=signedPluginZip($root,['twc-plugin.json'=>$manifest,'src/entry.php'=>'<?php return true;'],$private);
try{
 $res=twcPluginInstallZip($root,$file,$signature,$public);
 checkPlugin($res['enabled']===false&&is_file($root.'/disabled/example-plugin/src/entry.php'),'installed disabled');
 checkPlugin(twcPluginList($root)['example-plugin']['state']==='disabled','registry');
 rejectsPlugin(fn()=>twcPluginRemoveDisabled($root,'twc-backend'),'protected');
 rejectsPlugin(fn()=>twcPluginInstallZip($root,$file,$signature,$public),'duplicate');
 rejectsPlugin(fn()=>twcPluginPlanZip($file,base64_encode(random_bytes(64)),$public),'bad signature');
 [$bad,$badSig]=signedPluginZip($root,['twc-plugin.json'=>$manifest,'src/entry.php'=>'<?php return true;','../escape.php'=>'evil'],$private);
 rejectsPlugin(fn()=>twcPluginPlanZip($bad,$badSig,$public),'path traversal');unlink($bad);
 [$bad,$badSig]=signedPluginZip($root,['twc-plugin.json'=>$manifest,'src/entry.php'=>'<?php return true;','other.php'=>'evil'],$private);
 rejectsPlugin(fn()=>twcPluginPlanZip($bad,$badSig,$public),'unexpected root');unlink($bad);
 twcPluginRemoveDisabled($root,'example-plugin');checkPlugin(twcPluginList($root)===[],'removed disabled');
}finally{
 unlink($file);
 foreach(['disabled/example-plugin','disabled','packages','staging'] as $p){$dir=$root.'/'.$p;if(is_dir($dir))twcPluginDeleteTree($dir);}
 @unlink($root.'/.lock');@rmdir($root);
}
echo "Signed plugin install, registry and rejection tests passed\n";
