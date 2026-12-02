<?php
declare(strict_types=1);
// Se la cartella del plugin TPS Security viene rimossa (FTP / cPanel) il pannello deve continuare a funzionare.
$tmp=sys_get_temp_dir().'/tps-missing-'.bin2hex(random_bytes(4));mkdir($tmp.'/backend/security',0700,true);
copy(__DIR__.'/../backend/security/tps-security.php',$tmp.'/backend/security/tps-security.php');
define('WEB_CORE_ENVIRONMENT','staging');
require $tmp.'/backend/security/tps-security.php';
if(tpsSecuritySrc()!==null||tpsSecurity()!==null)throw new RuntimeException('plugin should be missing');
if(tpsSecurityWidgetFor('login')!==''||tpsSecurityGuardPost(['action'=>'login'],'1.1.1.1')!==null)throw new RuntimeException('no protection expected, no error');
if(str_contains(tpsSecurityCsp(),'cloudflare')||!defined('TPS_SECURITY_ACTIONS'))throw new RuntimeException('csp/actions');
unlink($tmp.'/backend/security/tps-security.php');rmdir($tmp.'/backend/security');rmdir($tmp.'/backend');rmdir($tmp);
echo "TPS Security assente: pannello funzionante senza protezione, nessun errore\n";
