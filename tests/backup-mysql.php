<?php
declare(strict_types=1);
require __DIR__.'/../backend/backup-engine.php';
require __DIR__.'/../backend/backup-mysql.php';
$pdo=new PDO('mysql:host=127.0.0.1;dbname=twc_ci;charset=utf8mb4','twc_ci','ci-only-password',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$prefix='twc_ci_bkp_';$table=$prefix.'rows';
$pdo->exec('CREATE TABLE IF NOT EXISTS '.twcDbName($table).' (id INT PRIMARY KEY, label VARCHAR(100), secret BLOB NULL) ENGINE=InnoDB');
try{
 $pdo->exec('TRUNCATE TABLE '.twcDbName($table));
 $q=$pdo->prepare('INSERT INTO '.twcDbName($table).' VALUES (?,?,?)');$q->execute([1,'Città 🟢',"password\0binary"]);$q->execute([2,'Second',null]);
 $keys=twcBackupKeypair();$target=fopen('php://temp','w+b');
 $summary=twcBackupEncryptParts(twcDbSnapshotParts($pdo,$prefix),$target,$keys['public']);
 rewind($target);$cipher=stream_get_contents($target);
 if(str_contains($cipher,'password')||$summary['bytes']<50)throw new RuntimeException('ciphertext');
 rewind($target);if(twcBackupVerify($target,$keys['recovery'])!==$summary)throw new RuntimeException('db verify');
 fclose($target);
 $plaintext=implode('',iterator_to_array(twcDbSnapshotParts($pdo,$prefix),false));
 if(!str_starts_with($plaintext,TWC_DB_FORMAT)||!str_contains($plaintext,'"type":"end"'))throw new RuntimeException('format');
 $rows=array_map(static fn($line)=>json_decode($line,true,512,JSON_THROW_ON_ERROR),array_filter(explode("\n",substr($plaintext,strlen(TWC_DB_FORMAT)))));
 $data=array_values(array_filter($rows,static fn($r)=>$r['type']==='row'));
 if(count($data)!==2||base64_decode($data[0]['values'][2])!=="password\0binary"||$data[1]['values'][2]!==null)throw new RuntimeException('rows');
 if($pdo->inTransaction())throw new RuntimeException('transaction leaked');
 echo "Consistent MySQL snapshot tests passed\n";
}finally{$pdo->exec('DROP TABLE IF EXISTS '.twcDbName($table));}
