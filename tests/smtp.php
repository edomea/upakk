<?php
require __DIR__.'/../backend/smtp-core.php';
if(smtpPublicIp('127.0.0.1')||smtpPublicIp('10.0.0.1')||smtpPublicIp('169.254.169.254')||!smtpPublicIp('8.8.8.8'))throw new RuntimeException('IP guard');
$c=['host'=>'smtp.example.com','port'=>'587','username'=>'fixture','password'=>'synthetic','from'=>'fixture@example.com','reply'=>''];
if(smtpValidate($c)['sender_name']!=='')throw new RuntimeException('legacy configuration');
if(smtpFromHeader($c)!=='From: <fixture@example.com>')throw new RuntimeException('legacy header');
$c['sender_name']='noreply_upakk.com';
if(smtpFromHeader($c)!=='From: "noreply_upakk.com" <fixture@example.com>')throw new RuntimeException('sender name');
$c['sender_name']='Energia è';if(!str_contains(smtpFromHeader($c),'=?UTF-8?B?'.base64_encode($c['sender_name']).'?='))throw new RuntimeException('unicode header');
$c['sender_name']="Fake\r\nBcc: test@example.com";$blocked=false;try{smtpFromHeader($c);}catch(InvalidArgumentException $e){$blocked=true;}if(!$blocked)throw new RuntimeException('header injection');
// trascrizione senza credenziali né indirizzi
$t=smtpRedact("* Connected\n< 220 mail.example.com ESMTP\n> EHLO example.com\n> AUTH PLAIN dXNlcgB1c2VyAHB3\n< 535 Incorrect authentication data\n> MAIL FROM:<a.b@example.com>\n> AUTH LOGIN\n< 334 VXNlcm5hbWU6\n> dXNlcg==\n< 334 UGFzc3dvcmQ6\n> cHc=\n< 235 ok");
if(str_contains($t,'dXNl')||str_contains($t,'cHc=')||str_contains($t,'a.b@')||!str_contains($t,'> AUTH [nascosto]')||!str_contains($t,'< 235 ok'))throw new RuntimeException('redact: '.$t);
if(smtpServerReply($t)!=='535 Incorrect authentication data')throw new RuntimeException('server reply');
$c['sender_name']='';$c['port']='25';try{smtpValidate($c);}catch(InvalidArgumentException $e){exit(0);}throw new RuntimeException('port guard');
