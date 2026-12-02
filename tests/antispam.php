<?php
declare(strict_types=1);
// TPS Security — AntiSpam: configurazione cifrata, file per la newsletter, esiti della verifica Turnstile, rendering nel pannello.
require __DIR__.'/../backend/site-config.php';require __DIR__.'/../backend/rbac-core.php';require __DIR__.'/../backend/i18n.php';
require __DIR__.'/../backend/security/antispam.php';
function check(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
$dir=sys_get_temp_dir().'/tps-as-'.bin2hex(random_bytes(4));mkdir($dir,0700);$dir=realpath($dir);
file_put_contents($dir.'/app.key',base64_encode(random_bytes(32)));chmod($dir.'/app.key',0600);
$site='0x4AAAAAAAB_cdEfGhIjKlMn';$secret='0x4AAAAAAAB_cdEfGhIjKlMnOpQrStUvWxYz012345';
check(twcAntispamValidKeys($site,$secret)&&twcAntispamValidKeys('1x00000000000000000000AA','1x0000000000000000000000000000000AA'),'valid keys');
check(!twcAntispamValidKeys('abc','def')&&!twcAntispamValidKeys($site,'x"><script>'),'invalid keys');
check(twcAntispamLoad($dir)===[]&&!twcAntispamEnforced([], 'login'),'empty');
$nl=$dir.'/www';
twcAntispamSave($dir,['site_key'=>$site,'secret'=>$secret,'login'=>true,'newsletter'=>true],$nl);
check(!str_contains(file_get_contents($dir.'/antispam.enc'),$secret)&&(fileperms($dir.'/antispam.enc')&0777)===0600,'sealed');
$c=twcAntispamLoad($dir);check($c['secret']===$secret&&twcAntispamEnforced($c,'login')&&twcAntispamEnforced($c,'newsletter'),'load');
$pub=json_decode(file_get_contents($nl.'/turnstile.json'),true);check($pub['newsletter']===true&&$pub['site_key']===$site&&(fileperms($nl.'/turnstile.json')&0777)===0600,'newsletter file');
twcAntispamSave($dir,['site_key'=>$site,'secret'=>$secret,'login'=>true,'newsletter'=>false],$nl);
check(json_decode(file_get_contents($nl.'/turnstile.json'),true)===['newsletter'=>false],'newsletter off removes secret');
// verifica: risposte simulate di Cloudflare
$reply=null;$sent=null;$http=function($m,$u,$h,$b)use(&$reply,&$sent){$sent=$b;if($reply instanceof Throwable)throw $reply;return $reply;};
$reply=['status'=>200,'body'=>json_encode(['success'=>true,'hostname'=>'www.upakk.com','action'=>'login'])];
check(twcAntispamVerify($c,'tok','203.0.113.9','login','www.upakk.com',$http)==='ok','ok');parse_str($sent,$f);check($f['secret']===$secret&&$f['response']==='tok'&&$f['remoteip']==='203.0.113.9','request');
check(twcAntispamVerify($c,'tok','1.1.1.1','login','evil.example',$http)==='invalid','hostname mismatch');
check(twcAntispamVerify($c,'tok','1.1.1.1','newsletter','www.upakk.com',$http)==='invalid','action mismatch');
check(twcAntispamVerify($c,'','1.1.1.1','login','www.upakk.com',$http)==='invalid','empty token');
$reply=['status'=>200,'body'=>json_encode(['success'=>false,'error-codes'=>['invalid-input-response']])];check(twcAntispamVerify($c,'tok','1.1.1.1','login','www.upakk.com',$http)==='invalid','rejected');
$reply=['status'=>503,'body'=>''];check(twcAntispamVerify($c,'tok','1.1.1.1','login','www.upakk.com',$http)==='unavailable','5xx');
$reply=new RuntimeException('rete');check(twcAntispamVerify($c,'tok','1.1.1.1','login','www.upakk.com',$http)==='unavailable','network');
// rendering della sezione Sicurezza
function e(string $s):string{return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function formStart():void{echo '<form method="post">';}
function field(string $name,string $label,string $type='text',string $auto='off'):void{echo '<label>'.e($label).'<input name="'.e($name).'" type="'.e($type).'"></label>';}
function action(string $name,string $label):void{echo '<button name="action" value="'.e($name).'">'.e($label).'</button></form>';}
if(!defined('WEB_CORE_DOMAIN'))define('WEB_CORE_DOMAIN','upakk.com');
session_start();$_SESSION=['auth'=>true,'csrf'=>'x'];$view='dashboard';
$antispam=[];ob_start();require __DIR__.'/../backend/security/antispam-view.php';$h=ob_get_clean();
check(str_contains($h,'value="antispam_keys"')&&!str_contains($h,'value="antispam_enable"')&&!str_contains($h,'cf-turnstile'),'setup state');
$antispam=$c;ob_start();require __DIR__.'/../backend/security/antispam-view.php';$h=ob_get_clean();
check(str_contains($h,'value="antispam_enable"')&&str_contains($h,'data-action="admin_test"')&&str_contains($h,'value="antispam_disable"')&&!str_contains($h,$secret),'ready state');
check(backendActionPermission('antispam_enable')==='security.manage'&&!roleAllows('operational_admin','security.manage'),'privileges');
foreach([$nl.'/turnstile.json',$dir.'/antispam.enc',$dir.'/app.key'] as $f)@unlink($f);@rmdir($nl);@rmdir($dir);
echo "AntiSpam (Turnstile) configuration, verification outcomes and panel rendering passed\n";
