<?php
declare(strict_types=1);
require __DIR__.'/../backend/site-config.php';
function check(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
function throws(callable $f,string $why):void{try{$f();}catch(Throwable){return;}throw new RuntimeException($why);}
$site=webCoreSiteDefinition();
check($site['project']==='UPAKK','project');
check(webCoreEnvironmentFor(['HTTP_HOST'=>'staging.upakk.com','HTTPS'=>'on'])==='staging','staging host');
check(webCoreEnvironmentFor(['HTTP_HOST'=>'STAGING.UPAKK.COM','HTTPS'=>'on'])==='staging','host case');
check(webCoreEnvironmentFor(['HTTP_HOST'=>'staging.upakk.com'])===null,'https required');
check(webCoreEnvironmentFor(['HTTP_HOST'=>'staging.upakk.com','HTTPS'=>'off'])===null,'https off');
check(webCoreEnvironmentFor(['HTTP_HOST'=>'www.upakk.com','HTTPS'=>'on'])==='production','production host');
check(webCoreEnvironmentFor(['HTTP_HOST'=>'upakk.com','HTTPS'=>'on'])===null,'bare domain redirects, no backend');
check(webCoreEnvironmentFor(['HTTP_HOST'=>'www.upakk.com'])===null,'production https');
check(!webCoreSectionEnabled('commerce','production')&&!webCoreSectionEnabled('stock','production'),'commerce off in production');
check(webCoreSectionEnabled('commerce','staging')&&webCoreSectionEnabled('users','production'),'sections on');
check(webCoreSessionName('production')==='__Secure-UPKprod','production session');
check(webCoreEnvironmentFor(['HTTP_HOST'=>'evil.example','HTTPS'=>'on'])===null,'unknown host');
check(webCoreEnvironmentFor(['HTTP_HOST'=>'staging.altro-progetto.it','HTTPS'=>'on'])===null,'no FVP host');
check(webCorePrivateDir('staging','/home/acct',null)==='/home/acct/upakk-private/staging','private dir');
check(webCorePrivateDir('staging','/home/acct','/srv/priv/')==='/srv/priv','override');
throws(fn()=>webCorePrivateDir('staging','/home/acct','relative/path'),'relative override');
throws(fn()=>webCorePrivateDir('staging','/home/acct','/srv/../etc'),'traversal override');
check(webCoreSessionName('staging')==='__Secure-UPKstage','session');
check(webCoreRecoveryFilename('staging')==='UPAKK-Staging-Recovery.txt','recovery file');
$ok=['environment'=>'staging','database'=>['name'=>'acct_upk_stage','user'=>'acct_upk_stage','password'=>'secret','host'=>'localhost']];
check(webCoreDatabaseConfig($ok,'staging')['port']===3306,'db ok');
throws(fn()=>webCoreDatabaseConfig($ok,'production'),'env mismatch');
$bad=$ok;$bad['database']['name']='acct_upk_prod';throws(fn()=>webCoreDatabaseConfig($bad,'staging'),'staging pointing to prod db');
$bad=$ok;$bad['database']['host']='10.0.0.1';throws(fn()=>webCoreDatabaseConfig($bad,'staging'),'remote host');
$bad=$ok;$bad['database']['password']='INSERISCI_PASSWORD_MYSQL';throws(fn()=>webCoreDatabaseConfig($bad,'staging'),'placeholder password');
$bad=$ok;$bad['database']['port']='3306';throws(fn()=>webCoreDatabaseConfig($bad,'staging'),'port type');
throws(fn()=>webCoreValidateSite(['project'=>'X']),'incomplete site');
$s=$site;$s['private_dir']='../www';throws(fn()=>webCoreValidateSite($s),'private dir traversal');
$k=random_bytes(32);check(webCoreDecodeKey($k)===$k,'raw key');check(webCoreDecodeKey(base64_encode($k)."\n")===$k,'base64 key');
throws(fn()=>webCoreDecodeKey(base64_encode(random_bytes(16))),'short key');throws(fn()=>webCoreDecodeKey('x'),'garbage key');
echo "Site configuration resolver checks passed\n";
