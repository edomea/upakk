<?php
declare(strict_types=1);
require __DIR__.'/../backend/site-config.php';require __DIR__.'/../backend/i18n.php';require __DIR__.'/../backend/auth-feedback.php';
$source=file_get_contents(__DIR__.'/../backend/index.php');
$start=strpos($source,'function e(');$end=strpos($source,'function base32(');
if($start===false||$end===false)throw new RuntimeException('helper boundaries');
eval(substr($source,$start,$end-$start));
$start=strrpos($source,'<!doctype html>');if($start===false)throw new RuntimeException('template');
foreach(['it','en'] as $lang){$_SERVER['HTTP_ACCEPT_LANGUAGE']=$lang;$_SESSION=['csrf'=>'synthetic'];$view='login';$message='';ob_start();eval('?>'.substr($source,$start));$html=ob_get_clean();foreach(['name="username"','name="password"','name="otp"','value="login"','</html>','lang="'.$lang.'"',$lang==='it'?'Accedi':'Sign in'] as $expected)if(!str_contains($html,$expected))throw new RuntimeException('Login missing '.$expected);}
echo "Italian and English login rendering passed\n";