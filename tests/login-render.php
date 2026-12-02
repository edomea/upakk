<?php
declare(strict_types=1);
require __DIR__.'/../backend/site-config.php';require __DIR__.'/../backend/i18n.php';require __DIR__.'/../backend/auth-feedback.php';require __DIR__.'/../backend/security/antispam.php';$antispam=[];
$source=file_get_contents(__DIR__.'/../backend/index.php');
$start=strpos($source,'function e(');$end=strpos($source,'function base32(');
if($start===false||$end===false)throw new RuntimeException('helper boundaries');
eval(substr($source,$start,$end-$start));
$start=strrpos($source,'<!doctype html>');if($start===false)throw new RuntimeException('template');
foreach(['it','en'] as $lang){$_SERVER['HTTP_ACCEPT_LANGUAGE']=$lang;$_SESSION=['csrf'=>'synthetic'];$view='login';$message='';ob_start();eval('?>'.substr($source,$start));$html=ob_get_clean();foreach(['name="username"','name="password"','name="otp"','value="login"','</html>','lang="'.$lang.'"',$lang==='it'?'Accedi':'Sign in'] as $expected)if(!str_contains($html,$expected))throw new RuntimeException('Login missing '.$expected);}
// con la protezione anti-spam attiva il widget Turnstile compare nel modulo di accesso
$antispam=['site_key'=>'1x00000000000000000000AA','secret'=>'1x0000000000000000000000000000000AA','login'=>true];$_SESSION=['csrf'=>'synthetic','antispam_notice'=>true];$view='login';$message='';ob_start();eval('?>'.substr($source,$start));$html=ob_get_clean();
foreach(['class="cf-turnstile"','data-sitekey="1x00000000000000000000AA"','data-action="login"','challenges.cloudflare.com/turnstile/v0/api.js','role="alert"'] as $t)if(!str_contains($html,$t))throw new RuntimeException('antispam login lacks '.$t);
if(str_contains($html,'1x0000000000000000000000000000000AA'))throw new RuntimeException('secret leaked');
if(!str_contains(twcAntispamCsp(true),'frame-src https://challenges.cloudflare.com')||str_contains(twcAntispamCsp(false),'cloudflare'))throw new RuntimeException('csp');
echo "Italian and English login rendering passed\n";