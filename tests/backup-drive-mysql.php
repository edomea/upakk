<?php
declare(strict_types=1);
// TPS Backup: archivio cifrato, invio a un Google Drive simulato, verifica, rotazione, errori e OAuth.
require __DIR__.'/../backend/site-config.php';
require __DIR__.'/../backend/backup/backup-core.php';
function check(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
$pdo=new PDO('mysql:host=127.0.0.1;dbname=twc_ci;charset=utf8mb4','twc_ci','ci-only-password',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$pdo->exec('CREATE TABLE IF NOT EXISTS twc_bkp_probe (id INT PRIMARY KEY, label VARCHAR(50)) ENGINE=InnoDB');$pdo->exec("REPLACE INTO twc_bkp_probe VALUES (1,'segreto-db')");
$dir=sys_get_temp_dir().'/tps-bkp-'.bin2hex(random_bytes(4));mkdir($dir,0700);$dir=realpath($dir);
file_put_contents($dir.'/app.key',base64_encode(random_bytes(32)));chmod($dir.'/app.key',0600);
file_put_contents($dir.'/config.php','<?php return [];');chmod($dir.'/config.php',0600);
$www=$dir.'-www';mkdir($www,0700);$nl=new PDO('sqlite:'.$www.'/newsletter.sqlite');$nl->exec("CREATE TABLE s (email TEXT)");$nl->exec("INSERT INTO s VALUES ('iscritto@example.test')");$nl=null;
$keys=twcBackupKeypair();
bkpSettingsSave($dir,['public_key'=>$keys['public'],'client_id'=>'cid','oauth_secret'=>'csec','refresh_token'=>'rt']);
check(bkpSettings($dir)['client_id']==='cid'&&!str_contains(file_get_contents($dir.'/backup.enc'),'csec'),'settings sealed');
// Drive simulato
$drive=['files'=>[],'n'=>0,'corrupt'=>false];
$http=function(string $m,string $url,array $h=[],?string $body=null)use(&$drive):array{
 $ok=fn($j,$st=200)=>['status'=>$st,'body'=>json_encode($j),'headers'=>[]];
 if($url==='https://oauth2.googleapis.com/token'){parse_str((string)$body,$f);
  if(($f['grant_type']??'')==='authorization_code')return $f['code']==='good'?$ok(['refresh_token'=>'rt2','access_token'=>'at','scope'=>BKP_SCOPE]):$ok(['error'=>'invalid_grant'],400);
  return $f['refresh_token']==='rt'||$f['refresh_token']==='rt2'?$ok(['access_token'=>'at']):$ok(['error'=>'invalid_grant'],400);}
 if(!in_array('Authorization: Bearer at',$h,true))return $ok(['error'=>['message'=>'auth']],401);
 if($m==='POST'&&str_starts_with($url,'https://www.googleapis.com/drive/v3/files?fields=id')){$drive['folder']='fold1';return $ok(['id'=>'fold1']);}
 if($m==='GET'&&str_starts_with($url,'https://www.googleapis.com/drive/v3/files/fold1'))return $ok(['id'=>'fold1','trashed'=>false]);
 if($m==='POST'&&str_contains($url,'uploadType=multipart')){
  preg_match('/boundary=(\S+)/',implode("\n",$h),$b);$parts=explode('--'.$b[1],$body);
  $meta=json_decode(trim(explode("\r\n\r\n",$parts[1],2)[1]),true);$data=substr(explode("\r\n\r\n",$parts[2],2)[1],0,-2);
  $id='f'.(++$drive['n']);$drive['files'][$id]=['id'=>$id,'name'=>$meta['name'],'data'=>$data,'appProperties'=>$meta['appProperties'],'createdTime'=>sprintf('2026-12-02T00:00:%02dZ',$drive['n']),'parents'=>$meta['parents']];
  return $ok(['id'=>$id,'md5Checksum'=>$drive['corrupt']?md5('x'):md5($data),'size'=>(string)strlen($data)]);}
 if($m==='GET'&&str_starts_with($url,'https://www.googleapis.com/drive/v3/files?')){$f=array_values($drive['files']);usort($f,fn($a,$b)=>strcmp($b['createdTime'],$a['createdTime']));return $ok(['files'=>array_map(fn($x)=>array_diff_key($x,['data'=>1]),$f)]);}
 if($m==='DELETE'){$id=basename(parse_url($url,PHP_URL_PATH));unset($drive['files'][$id]);return ['status'=>204,'body'=>'','headers'=>[]];}
 return $ok(['error'=>'unexpected '.$m.' '.$url],500);
};
$alerts=[];$alert=function($s,$t)use(&$alerts){$alerts[]=$s;};
for($i=0;$i<9;$i++)bkpRun($pdo,$dir,'daily','','cron','uPakk backup',$www.'/newsletter.sqlite',$http,$alert);
$r=bkpRun($pdo,$dir,'manual','prima di un intervento','antonio','uPakk backup',$www.'/newsletter.sqlite',$http,$alert);
$kinds=array_count_values(array_map(fn($f)=>$f['appProperties']['kind'],$drive['files']));
check(($kinds['daily']??0)===BKP_KEEP&&($kinds['manual']??0)===1,'rotation per kind: '.json_encode($kinds));
check(count(glob($dir.'/backups/backup-*.twcb'))===BKP_KEEP_LOCAL,'local pruning');
// l'archivio su Drive è cifrato e si apre solo con la chiave di ripristino
$last=end($drive['files'])['data'];
check(!str_contains($last,'segreto-db')&&!str_contains($last,'iscritto@example.test')&&!str_contains($last,'csec'),'ciphertext only');
$tmp=fopen('php://temp','w+b');fwrite($tmp,$last);rewind($tmp);$sum=twcBackupVerify($tmp,$keys['recovery']);check($sum['bytes']>100,'verify with recovery key');
$other=twcBackupKeypair();rewind($tmp);$ok=false;try{twcBackupVerify($tmp,$other['recovery']);}catch(Throwable){$ok=true;}check($ok,'wrong recovery key must fail');
// contenuto: database, file privati e newsletter
$plain=fopen('php://temp','w+b');$secret=base64_decode($keys['recovery']);
require __DIR__.'/../backend/backup-restore-preview.php';
$inspect=twcRestoreInspect((function()use($last){$f=fopen('php://temp','w+b');fwrite($f,$last);rewind($f);return $f;})(),$keys['recovery'],'twc_');
$json=json_encode($inspect,JSON_UNESCAPED_SLASHES);check(str_contains($json,'twc_bkp_probe')&&str_contains($json,'newsletter/newsletter.sqlite')&&str_contains($json,'private/app.key'),'archive content: '.substr($json,0,300));
// un secondo backup contemporaneo si ferma
$l=fopen($dir.'/backups/.run.lock','c');flock($l,LOCK_EX);$ok=false;try{bkpRun($pdo,$dir,'manual','x','x','uPakk backup',null,$http);}catch(RuntimeException $e){$ok=str_contains($e->getMessage(),'già in corso');}flock($l,LOCK_UN);fclose($l);check($ok,'concurrent run blocked');
// verifica non superata: errore registrato, avviso inviato, nessuna rotazione
$drive['corrupt']=true;$ok=false;try{bkpRun($pdo,$dir,'preupdate','deploy','github','uPakk backup',null,$http,$alert);}catch(RuntimeException){$ok=true;}
check($ok&&count($alerts)===1&&$pdo->query("SELECT status FROM twc_backup_runs ORDER BY id DESC LIMIT 1")->fetchColumn()==='error','failure recorded and alerted');
$drive['corrupt']=false;
// chiave di ripristino assente: errore chiaro
$s=bkpSettings($dir);unset($s['public_key']);bkpSettingsSave($dir,$s);$ok=false;try{bkpRun($pdo,$dir,'manual','','x','uPakk backup',null,$http);}catch(RuntimeException $e){$ok=str_contains($e->getMessage(),'ripristino');}check($ok,'missing public key');
// credenziali dal workflow (segreti GitHub) quando il pannello non ne ha: usate ma mai salvate in backup.enc
$s=bkpSettings($dir);unset($s['client_id'],$s['oauth_secret']);bkpSettingsSave($dir,$s);
file_put_contents($dir.'/tps-gdrive-client.json',json_encode(['client_id'=>'gh-cid','client_secret'=>'gh-sec']));chmod($dir.'/tps-gdrive-client.json',0600);
$s=bkpSettings($dir);check($s['client_id']==='gh-cid'&&$s['oauth_secret']==='gh-sec'&&$s['client_from']==='github','github credentials');
bkpSettingsSave($dir,$s);check(!str_contains(bkpUnseal(file_get_contents($dir.'/backup.enc'),bkpKey($dir)),'gh-sec'),'github secret not persisted');
$s['client_id']='cid';$s['oauth_secret']='csec';unset($s['client_from']);bkpSettingsSave($dir,$s);check(bkpSettings($dir)['client_id']==='cid','panel credentials win');
// copia SQLite con il metodo per versioni senza VACUUM INTO (simulato): WAL e integrità
$src=$www.'/wal.sqlite';$w=new PDO('sqlite:'.$src);$w->exec('PRAGMA journal_mode=WAL');$w->exec('CREATE TABLE t (v TEXT)');$w->exec("INSERT INTO t VALUES ('in-wal')");
$t=$www.'/copy.sqlite';bkpSqliteCopy($src,$t,true);
check((new PDO('sqlite:'.$t))->query('SELECT v FROM t')->fetchColumn()==='in-wal','fallback copy includes WAL data');
bkpSqliteCopy($src,$www.'/copy2.sqlite');check((new PDO('sqlite:'.$www.'/copy2.sqlite'))->query('SELECT v FROM t')->fetchColumn()==='in-wal','sqlite copy');$w=null;
// OAuth: stato monouso, scadenza, codice
$url=bkpOauthStart($dir,'cid','www.upakk.com');parse_str(parse_url($url,PHP_URL_QUERY),$qs);
check($qs['scope']===BKP_SCOPE&&$qs['redirect_uri']==='https://www.upakk.com/backend/backup/oauth-callback.php'&&$qs['access_type']==='offline','auth url');
$ok=false;try{bkpOauthFinish($dir,'sbagliato','good','www.upakk.com',$http);}catch(RuntimeException){$ok=true;}check($ok&&!file_exists($dir.'/backup-oauth.state'),'bad state consumed');
$url=bkpOauthStart($dir,'cid','www.upakk.com');parse_str(parse_url($url,PHP_URL_QUERY),$qs);bkpOauthFinish($dir,$qs['state'],'good','www.upakk.com',$http);
check(bkpSettings($dir)['refresh_token']==='rt2','refresh token saved');
$ok=false;try{bkpOauthFinish($dir,$qs['state'],'good','www.upakk.com',$http);}catch(Throwable){$ok=true;}check($ok,'state single use');
$pdo->exec('DROP TABLE twc_bkp_probe');$pdo->exec('DROP TABLE twc_backup_runs');
bkpRemoveTree($dir);bkpRemoveTree($www);
echo "Backup to simulated Google Drive: encryption, upload verification, rotation per kind, local pruning, alerts and OAuth passed\n";
