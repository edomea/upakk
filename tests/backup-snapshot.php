<?php
declare(strict_types=1);
require __DIR__.'/../backend/backup-engine.php';require __DIR__.'/../backend/backup-snapshot.php';
function assertSnap(bool $condition,string $label):void{if(!$condition)throw new RuntimeException($label);}
function deniedSnap(callable $fn):void{try{$fn();}catch(Throwable $e){return;}throw new RuntimeException('snapshot failure expected');}
$root=sys_get_temp_dir().'/twc-snapshot-'.bin2hex(random_bytes(8));
mkdir($root,0700);mkdir($root.'/source',0700);mkdir($root.'/target',0700);
try{
 file_put_contents($root.'/source/a.txt','hello');mkdir($root.'/source/inner',0700);file_put_contents($root.'/source/inner/b.txt',random_bytes(1310720));
 $inventory=twcSnapshotInventory(['app'=>$root.'/source']);
 assertSnap(count($inventory['files'])===2,'files');
 $keys=twcBackupKeypair();$output=twcBackupCreateLocal(twcSnapshotParts($inventory),$root.'/target',$keys['public']);
 $s=fopen($root.'/target/'.$output['file'],'rb');
 $verified=twcBackupVerify($s,$keys['recovery']);fclose($s);
 assertSnap($verified['bytes']>1310720,'verified bundle');
 file_put_contents($root.'/source/a.txt','changed');deniedSnap(fn()=>iterator_to_array(twcSnapshotParts($inventory)));
 symlink($root.'/source/a.txt',$root.'/source/link.txt');deniedSnap(fn()=>twcSnapshotInventory(['app'=>$root.'/source']));unlink($root.'/source/link.txt');
 deniedSnap(fn()=>twcSnapshotInventory(['../bad'=>$root.'/source']));
 deniedSnap(fn()=>twcSnapshotInventory(['app'=>$root.'/source'],1));
}finally{
 foreach(['source/inner/b.txt','source/a.txt'] as $p)@unlink($root.'/'.$p);
 foreach(glob($root.'/target/*')?:[] as $f)@unlink($f);
 @unlink($root.'/target/.backup.lock');@rmdir($root.'/source/inner');@rmdir($root.'/source');@rmdir($root.'/target');@rmdir($root);
}
echo "Snapshot allowlist and authenticated archive checks passed\n";
