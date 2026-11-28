<?php
declare(strict_types=1);
// Portable logical MySQL/InnoDB export, with no plaintext snapshot file on disk.
// Output is a framed NDJSON stream: database header, CREATE TABLE metadata, base64 rows, end summary.
// This reader-independent format is NOT a restorable backup until the restore module has been tested.
const TWC_DB_FORMAT="TWCDB1\n";
const TWC_DB_RECORD_LIMIT=8388608;
function twcDbName(string $name):string{
 if($name===''||strlen($name)>64||str_contains($name,"\0"))throw new InvalidArgumentException('database name');
 return "`".str_replace("`","``",$name)."`";
}
function twcDbSegments(string $line):Generator{
 if(strlen($line)>TWC_DB_RECORD_LIMIT)throw new RuntimeException('database record too large');
 for($offset=0,$size=strlen($line);$offset<$size;$offset+=TWC_BACKUP_CHUNK)yield substr($line,$offset,TWC_BACKUP_CHUNK);
}
function twcDbSnapshotParts(PDO $pdo,string $prefix):Generator{
 if($prefix===''||!preg_match('/^[a-z][a-z0-9_]{0,39}$/D',$prefix))throw new InvalidArgumentException('database prefix');
 if($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql')throw new InvalidArgumentException('MySQL driver required');
 // No existing transaction may be modified by this standalone export.
 if($pdo->inTransaction())throw new RuntimeException('database transaction already active');
 $tables=$pdo->query("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME")->fetchAll(PDO::FETCH_ASSOC);
 $selected=[];
 foreach($tables as $table){if(!str_starts_with($table['TABLE_NAME'],$prefix))continue;if(strtoupper((string)$table['ENGINE'])!=='INNODB')throw new RuntimeException('non transactional table');$selected[]=$table['TABLE_NAME'];}
 if(!$selected)throw new RuntimeException('database tables not found');
 $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
 $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
 $count=0;$rowTotal=0;
 try{
  yield TWC_DB_FORMAT;
  yield from twcDbSegments(json_encode(['type'=>'database','format'=>1,'tables'=>count($selected)],JSON_THROW_ON_ERROR)."\n");
  foreach($selected as $name){
   $quoted=twcDbName($name);
   $q=$pdo->query('SHOW CREATE TABLE '.$quoted);$sql=$q->fetch(PDO::FETCH_NUM);$q->closeCursor();
   if(!is_array($sql)||!is_string($sql[1]??null))throw new RuntimeException('schema read');
   $q=$pdo->query('SHOW COLUMNS FROM '.$quoted);$columns=array_column($q->fetchAll(PDO::FETCH_ASSOC),'Field');$q->closeCursor();
   yield from twcDbSegments(json_encode(['type'=>'table','name'=>$name,'create'=>$sql[1],'columns'=>$columns],JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE)."\n");
   $read=$pdo->query('SELECT * FROM '.$quoted);
   $tableRows=0;
   try{
    while(($row=$read->fetch(PDO::FETCH_NUM))!==false){
     $encoded=array_map(static fn($v)=>$v===null?null:base64_encode((string)$v),$row);
     $line=json_encode(['type'=>'row','values'=>$encoded],JSON_THROW_ON_ERROR)."\n";
     yield from twcDbSegments($line);$tableRows++;$rowTotal++;
    }
   }finally{$read->closeCursor();}
   yield from twcDbSegments(json_encode(['type'=>'end_table','name'=>$name,'rows'=>$tableRows],JSON_THROW_ON_ERROR)."\n");
   $count++;
  }
  yield from twcDbSegments(json_encode(['type'=>'end','tables'=>$count,'rows'=>$rowTotal],JSON_THROW_ON_ERROR)."\n");
 }finally{$pdo->exec('ROLLBACK');}
}
