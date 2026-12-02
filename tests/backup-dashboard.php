<?php
declare(strict_types=1);
// Rendering della sezione Backup & Recovery nei tre stati: da configurare, Drive da collegare, operativo.
require __DIR__.'/../backend/rbac-core.php';
require __DIR__.'/../backend/i18n.php';
require __DIR__.'/../backend/site-config.php';
require __DIR__.'/../backend/backup/backup-core.php';
function e(string $s):string{return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function formStart():void{echo '<form method="post">';}
function field(string $name,string $label,string $type='text',string $auto='off'):void{echo '<label>'.e($label).'<input name="'.e($name).'" type="'.e($type).'"></label>';}
function action(string $name,string $label):void{echo '<button name="action" value="'.e($name).'">'.e($label).'</button></form>';}
session_start();
$render=function(array $state):string{
 $_SESSION=['auth'=>true,'csrf'=>'fixture'];$view='dashboard';$admin=['id'=>1,'username'=>'admin-fixture','email'=>'admin@example.test'];$backendRole=legacyBackendRole($admin);
 $_GET['section']='backup';$backupState=$state;ob_start();require __DIR__.'/../backend/dashboard-view.php';return ob_get_clean();
};
$base=['has_key'=>false,'has_client'=>false,'client_id'=>'','drive'=>false,'runs'=>[],'last_ok'=>null,'redirect_uri'=>bkpRedirectUri('www.upakk.com'),'auth_url'=>null];
$h=$render($base);
foreach(['value="backup_keys"','value="backup_drive_save"','https://www.upakk.com/backend/backup/oauth-callback.php','</html>'] as $t)if(!str_contains($h,$t))throw new RuntimeException('setup render lacks '.$t);
if(str_contains($h,'value="backup_now"')||str_contains($h,'value="backup_drive_connect"'))throw new RuntimeException('actions shown too early');
$h=$render(['has_key'=>true,'has_client'=>true,'client_id'=>'123456-abc.apps.googleusercontent.com']+$base+['auth_url'=>'https://accounts.google.com/o/oauth2/v2/auth?x=1']);
if(!str_contains($h,'value="backup_drive_connect"')||str_contains($h,'value="backup_keys"'))throw new RuntimeException('connect state');
$runs=[['kind'=>'daily','reason'=>'','actor'=>'cron','started_at'=>'2026-12-02 02:17:00','finished_at'=>'2026-12-02 02:17:09','status'=>'ok','bytes'=>40960,'error'=>null],['kind'=>'preupdate','reason'=>'deploy <b>','actor'=>'github','started_at'=>'2026-12-02 10:00:00','finished_at'=>null,'status'=>'error','bytes'=>null,'error'=>'rete <x>']];
$h=$render(['has_key'=>true,'has_client'=>true,'drive'=>true,'runs'=>$runs,'last_ok'=>'2026-12-02 02:17:09']+$base);
foreach(['value="backup_now"','40 KB','deploy &lt;b&gt;','rete &lt;x&gt;'] as $t)if(!str_contains($h,$t))throw new RuntimeException('ready render lacks '.$t);
if(backendActionPermission('backup_now')!=='backup.manage'||roleAllows('operational_admin','backup.manage')||!roleAllows('technical_admin','backup.manage'))throw new RuntimeException('privileges');
echo "Backup dashboard states, escaping and role gate passed\n";
