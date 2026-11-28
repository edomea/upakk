<?php
declare(strict_types=1);
function smtpPublicIp(string $ip):bool{return filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_GLOBAL_RANGE)!==false;}
function smtpValidate(array $in):array{
 $out=[];foreach(['host','port','username','password','from','reply'] as $k){if(!is_string($in[$k]??null)||strlen($in[$k])>512||preg_match('/[\x00-\x1f\x7f]/',$in[$k]))throw new InvalidArgumentException('fields');$out[$k]=$in[$k];}
 $name=$in['sender_name']??'';if(!is_string($name)||strlen($name)>160||!preg_match('//u',$name)||preg_match('/[\\x00-\\x1f\\x7f]/',$name))throw new InvalidArgumentException('sender name');$out['sender_name']=trim($name);
 $out['host']=strtolower($out['host']);
 if(!preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{1,62}$/D',$out['host'])||!in_array($out['port'],['465','587'],true)||$out['username']===''||$out['password']===''||!filter_var($out['from'],FILTER_VALIDATE_EMAIL)||($out['reply']!==''&&!filter_var($out['reply'],FILTER_VALIDATE_EMAIL)))throw new InvalidArgumentException('fields');
 return $out;
}
function smtpLoad(string $dir):?array{
 $path=$dir.'/smtp.enc';if(!file_exists($path)&&!is_link($path))return null;
 if(!validPrivate($path,0600)||!is_file($path)||filesize($path)>16384)throw new RuntimeException('smtp config');
 return smtpValidate(json_decode(unseal(file_get_contents($path),keyRead($dir)),true,512,JSON_THROW_ON_ERROR));
}
function smtpSave(string $dir,array $cfg):void{
 $tmp=$dir.'/smtp-'.bin2hex(random_bytes(16)).'.tmp';$fp=fopen($tmp,'xb');if(!$fp)throw new RuntimeException('smtp save');
 try{chmod($tmp,0600);$cipher=seal(json_encode($cfg,JSON_THROW_ON_ERROR),keyRead($dir));if(fwrite($fp,$cipher)!==strlen($cipher)||!fflush($fp))throw new RuntimeException('smtp save');fclose($fp);$fp=null;if(!rename($tmp,$dir.'/smtp.enc'))throw new RuntimeException('smtp save');}finally{if(is_resource($fp))fclose($fp);if(is_file($tmp))unlink($tmp);}
}
function smtpFromHeader(array $cfg):string{
 $cfg=smtpValidate($cfg);$name=$cfg['sender_name'];
 if($name==='')return 'From: <'.$cfg['from'].'>';
 // ASCII quoted-string; UTF-8 encoded words are split on character boundaries.
 if(preg_match('/^[\\x20-\\x7e]+$/D',$name))$display='"'.addcslashes($name,'\\\"').'"';
 else{$parts=[];$chunk='';foreach(preg_split('//u',$name,-1,PREG_SPLIT_NO_EMPTY) as $char){if(strlen($chunk.$char)>45){$parts[]='=?UTF-8?B?'.base64_encode($chunk).'?=';$chunk='';}$chunk.=$char;}if($chunk!=='')$parts[]='=?UTF-8?B?'.base64_encode($chunk).'?=';$display=implode("\r\n ",$parts);}
 return 'From: '.$display.' <'.$cfg['from'].'>';
}
function smtpTest(array $cfg,string $to):void{smtpSendText($cfg,$to,(function_exists('webCoreProjectName')?webCoreProjectName():'Trasys Web Core').' - SMTP test ('.(defined('WEB_CORE_ENVIRONMENT')?WEB_CORE_ENVIRONMENT:'test').')','Messaggio di prova richiesto dal pannello amministrativo.');}
function smtpSendText(array $cfg,string $to,string $subject,string $message):void{
 if(!preg_match('/^[\x20-\x7e]{1,160}$/D',$subject)||strlen($message)>8192)throw new InvalidArgumentException('message');
 if(!extension_loaded('curl')||!filter_var($to,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n]/',$to))throw new RuntimeException('smtp unavailable');
 if(!in_array('smtp',curl_version()['protocols'],true)||!in_array('smtps',curl_version()['protocols'],true))throw new RuntimeException('smtp transport');
 $ips=gethostbynamel($cfg['host']);if(!$ips)throw new RuntimeException('dns');
 foreach($ips as $ip)if(!smtpPublicIp($ip))throw new RuntimeException('destination');
 $scheme=$cfg['port']==='465'?'smtps':'smtp';
 $body=smtpFromHeader($cfg)."\r\nTo: <".$to.">\r\n".($cfg['reply']!==''?"Reply-To: <".$cfg['reply'].">\r\n":"")."Subject: ".$subject."\r\nDate: ".gmdate('D, d M Y H:i:s +0000')."\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n".str_replace("\n","\r\n",str_replace("\r","",$message))."\r\n";
 $stream=fopen('php://memory','w+');fwrite($stream,$body);rewind($stream);
 $ch=curl_init($scheme.'://'.$cfg['host'].':'.$cfg['port']);
 try{
  if(!curl_setopt_array($ch,[CURLOPT_PROTOCOLS=>CURLPROTO_SMTP|CURLPROTO_SMTPS,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_RESOLVE=>[$cfg['host'].':'.$cfg['port'].':'.$ips[0]],CURLOPT_IPRESOLVE=>CURL_IPRESOLVE_V4,CURLOPT_USE_SSL=>CURLUSESSL_ALL,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_SSLVERSION=>CURL_SSLVERSION_TLSv1_2,CURLOPT_USERNAME=>$cfg['username'],CURLOPT_PASSWORD=>$cfg['password'],CURLOPT_MAIL_FROM=>'<'.$cfg['from'].'>',CURLOPT_MAIL_RCPT=>['<'.$to.'>'],CURLOPT_UPLOAD=>true,CURLOPT_INFILE=>$stream,CURLOPT_INFILESIZE=>strlen($body),CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>20]))throw new RuntimeException('smtp setup');
  if(curl_exec($ch)===false)throw new RuntimeException('smtp curl '.curl_errno($ch));
 }finally{curl_close($ch);fclose($stream);}
}

function smtpSafeError(Throwable $e):string{
 if($e instanceof InvalidArgumentException)return $e->getMessage()==='new password required'?'Inserisci una nuova password SMTP quando cambi server o username.':'Parametri SMTP non validi: verifica server, porta, credenziali e indirizzi email.';
 return match($e->getMessage()){
 'smtp missing'=>'Nessuna configurazione SMTP salvata.',
 'smtp config','crypto','key'=>'Configurazione cifrata non leggibile. Controllare archivio privato e chiave applicativa.',
 'smtp save'=>'Scrittura della configurazione non riuscita. Verificare permessi e spazio della directory privata.',
 'smtp unavailable','smtp transport'=>'Trasporto SMTP cURL non disponibile sul server oppure destinatario non valido.',
 'dns'=>'Risoluzione DNS del server SMTP non riuscita.',
 'destination'=>'Destinazione SMTP non consentita: richiesto IPv4 pubblico.',
 'smtp curl 7'=>'Connessione SMTP rifiutata o bloccata dal provider (7).',
 'smtp curl 28'=>'Tempo di connessione SMTP scaduto (28).',
 'smtp curl 35','smtp curl 60','smtp curl 51','smtp curl 64'=>'Verifica TLS o certificato SMTP non riuscita.',
 'smtp curl 67'=>'Autenticazione SMTP rifiutata (67).',
 'smtp curl 55','smtp curl 56','smtp curl 8','smtp curl 25'=>'Trasmissione o risposta SMTP non valida; verificare mittente e policy del provider.',
 default=>'Operazione SMTP non riuscita. Nessun dettaglio riservato mostrato.'
 };
}
