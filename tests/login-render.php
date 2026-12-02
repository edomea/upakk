<?php
declare(strict_types=1);
require __DIR__.'/../backend/site-config.php';require __DIR__.'/../backend/i18n.php';require __DIR__.'/../backend/auth-feedback.php';// TPS Security: installazione di prova con login protetto (chiavi di test pubbliche di Cloudflare)
$tpsDir=sys_get_temp_dir().'/tps-login-'.bin2hex(random_bytes(4));mkdir($tpsDir,0700);$tpsDir=realpath($tpsDir);file_put_contents($tpsDir.'/app.key',base64_encode(random_bytes(32)));chmod($tpsDir.'/app.key',0600);
putenv('TWC_PRIVATE_DIR='.$tpsDir);define('WEB_CORE_ENVIRONMENT','staging');
require __DIR__.'/../backend/security/tps-security.php';
$tpsHttp=fn($u,$f)=>['status'=>200,'body'=>json_encode(['success'=>true])];
$tpsSec=TpsSecurity::forInstall($tpsDir,['staging.upakk.com'],$tpsHttp);$tpsSec->saveKeys('1x00000000000000000000AA','1x0000000000000000000000000000000AA',[]);$tpsSec->activate(['login'=>true,'password_recovery'=>true],'test-token','');
$source=file_get_contents(__DIR__.'/../backend/index.php');
$start=strpos($source,'function e(');$end=strpos($source,'function base32(');
if($start===false||$end===false)throw new RuntimeException('helper boundaries');
eval(substr($source,$start,$end-$start));
$start=strrpos($source,'<!doctype html>');if($start===false)throw new RuntimeException('template');
foreach(['it','en'] as $lang){$_SERVER['HTTP_ACCEPT_LANGUAGE']=$lang;$_SESSION=['csrf'=>'synthetic'];$view='login';$message='';ob_start();eval('?>'.substr($source,$start));$html=ob_get_clean();foreach(['name="username"','name="password"','name="otp"','value="login"','</html>','lang="'.$lang.'"',$lang==='it'?'Accedi':'Sign in'] as $expected)if(!str_contains($html,$expected))throw new RuntimeException('Login missing '.$expected);}
// widget Turnstile nel login e nel recupero password, avviso dopo un controllo fallito, nessun secret nella pagina
$_SESSION=['csrf'=>'synthetic','tps_security_block'=>true];$view='login';$message='';ob_start();eval('?>'.substr($source,$start));$html=ob_get_clean();
foreach(['data-sitekey="1x00000000000000000000AA"','data-action="login"','data-action="password_recovery"','challenges.cloudflare.com/turnstile/v0/api.js','role="alert"'] as $t)if(!str_contains($html,$t))throw new RuntimeException('tps-security login lacks '.$t);
if(str_contains($html,'1x0000000000000000000000000000000AA'))throw new RuntimeException('secret leaked');
if(!str_contains(tpsSecurityCsp(),'frame-src https://challenges.cloudflare.com'))throw new RuntimeException('csp');
$r=tpsSecurityGuardPost(['action'=>'login'],'1.2.3.4');if(!$r||$r->allowed)throw new RuntimeException('login without token must be blocked');
if(tpsSecurityGuardPost(['action'=>'logout'],'')!==null)throw new RuntimeException('unprotected action');
foreach(glob($tpsDir.'/{,.}*',GLOB_BRACE) as $f)if(is_file($f))unlink($f);rmdir($tpsDir);
echo "Italian and English login rendering passed\n";