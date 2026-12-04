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
/** Ultima risposta del server di posta (righe 4xx/5xx o errore di cURL), senza credenziali né indirizzi: la mostra il pannello. */
function smtpLastDetail(?string $set=null):string{static $d='';if($set!==null)$d=$set;return $d;}
/** Indirizzi IPv4 di questo server (per riconoscere un server di posta che è lo stesso host del sito). @return list<string> */
function smtpOwnIps():array{$ips=[];foreach([$_SERVER['SERVER_ADDR']??'',$_SERVER['LOCAL_ADDR']??''] as $ip)if(is_string($ip)&&filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4))$ips[]=$ip;$h=gethostname();if(is_string($h)&&$h!==''){foreach(gethostbynamel($h)?:[] as $ip)$ips[]=$ip;}return array_values(array_unique($ips));}
/** Toglie da una trascrizione SMTP credenziali (AUTH e risposte base64) e indirizzi email. */
function smtpRedact(string $log):string{
 $out=[];$auth=false;
 foreach(preg_split('/\r?\n/',$log) as $line){
  if($line==='')continue;
  if(preg_match('/^> AUTH\b/i',$line)){$out[]='> AUTH [nascosto]';$auth=true;continue;}
  if($auth&&str_starts_with($line,'> ')){$out[]='> [nascosto]';continue;}
  if(preg_match('/^< (\d{3})/',$line,$m)&&$m[1]!=='334')$auth=false;
  if(preg_match('/^< 334 /',$line)){$out[]='< 334 [richiesta credenziali]';continue;}
  $out[]=preg_replace('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/','<email>',$line);
 }
 return implode("\n",$out);
}
/** Righe significative della risposta del server (errori 4xx/5xx), già senza credenziali. */
function smtpServerReply(string $transcript):string{$r=[];foreach(explode("\n",$transcript) as $l)if(preg_match('/^< [45]\d\d[ -]/',$l))$r[]=substr($l,2);return implode(' | ',array_slice(array_unique($r),-3));}
/**
 * Invia un messaggio di solo testo. Percorso: connessione diretta all'host; se è rifiutata o scade e l'host è questo stesso
 * server (cPanel spesso blocca l'SMTP in uscita anche verso il proprio IP pubblico), nuovo tentativo sul server locale
 * (127.0.0.1) con lo stesso nome host: certificato e TLS si verificano comunque sul nome del server di posta.
 * $transcript riceve la conversazione SMTP senza credenziali (diagnosi).
 */
function smtpSendText(array $cfg,string $to,string $subject,string $message,?string &$transcript=null,bool $noop=false):void{
 smtpLastDetail('');$transcript='';
 if(!preg_match('/^[\x20-\x7e]{1,160}$/D',$subject)||strlen($message)>8192)throw new InvalidArgumentException('message');
 if(!extension_loaded('curl')||(!$noop&&(!filter_var($to,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n]/',$to))))throw new RuntimeException('smtp unavailable');
 if(!in_array('smtp',curl_version()['protocols'],true)||!in_array('smtps',curl_version()['protocols'],true))throw new RuntimeException('smtp transport');
 $ips=gethostbynamel($cfg['host']);if(!$ips)throw new RuntimeException('dns');
 foreach($ips as $ip)if(!smtpPublicIp($ip))throw new RuntimeException('destination');
 $routes=[$ips[0]];if(array_intersect($ips,smtpOwnIps()))$routes[]='127.0.0.1';
 $last=null;
 foreach($routes as $i=>$ip){
  try{smtpCurl($cfg,$to,$subject,$message,$ip,$log,$noop);$transcript.=($i?"\n--- server locale (127.0.0.1)\n":'').$log;return;}
  catch(RuntimeException $e){$transcript.=($i?"\n--- server locale (127.0.0.1)\n":'').$log;$last=$e;if(!in_array($e->getMessage(),['smtp curl 7','smtp curl 28'],true))break;}
 }
 throw $last;
}
function smtpCurl(array $cfg,string $to,string $subject,string $message,string $ip,?string &$log,bool $noop):void{
 $log='';
 $scheme=$cfg['port']==='465'?'smtps':'smtp';
 $body=smtpFromHeader($cfg)."\r\nTo: <".$to.">\r\n".($cfg['reply']!==''?"Reply-To: <".$cfg['reply'].">\r\n":"")."Subject: ".$subject."\r\nDate: ".gmdate('D, d M Y H:i:s +0000')."\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n".str_replace("\n","\r\n",str_replace("\r","",$message))."\r\n";
 $stream=fopen('php://memory','w+');fwrite($stream,$body);rewind($stream);
 $err=fopen('php://temp','w+');
 // EHLO: nome del server (scelta di cURL senza percorso, come prima del 04/12). Con il dominio del sito (EHLO upakk.com)
 // l'Exim di cPanel tratta il mittente come locale e rifiuta i destinatari ("550 No Such User Here").
 $ch=curl_init($scheme.'://'.$cfg['host'].':'.$cfg['port']);
 try{
  $opts=[CURLOPT_PROTOCOLS=>CURLPROTO_SMTP|CURLPROTO_SMTPS,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_RESOLVE=>[$cfg['host'].':'.$cfg['port'].':'.$ip],CURLOPT_IPRESOLVE=>CURL_IPRESOLVE_V4,CURLOPT_USE_SSL=>CURLUSESSL_ALL,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_SSLVERSION=>CURL_SSLVERSION_TLSv1_2,CURLOPT_USERNAME=>$cfg['username'],CURLOPT_PASSWORD=>$cfg['password'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>20,CURLOPT_VERBOSE=>true,CURLOPT_STDERR=>$err];
  if($noop)$opts+=[CURLOPT_CUSTOMREQUEST=>'NOOP',CURLOPT_NOBODY=>false];
  else $opts+=[CURLOPT_MAIL_FROM=>'<'.$cfg['from'].'>',CURLOPT_MAIL_RCPT=>['<'.$to.'>'],CURLOPT_UPLOAD=>true,CURLOPT_INFILE=>$stream,CURLOPT_INFILESIZE=>strlen($body)];
  if(!curl_setopt_array($ch,$opts))throw new RuntimeException('smtp setup');
  $ok=curl_exec($ch)!==false;$errno=curl_errno($ch);$errText=curl_error($ch);
  rewind($err);$log=smtpRedact((string)stream_get_contents($err));
  if(!$ok){$reply=smtpServerReply($log);smtpLastDetail(mb_substr($reply!==''?$reply:preg_replace('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+/','<email>',$errText),0,300));throw new RuntimeException('smtp curl '.$errno);}
 }finally{curl_close($ch);fclose($stream);fclose($err);}
}

function smtpSafeError(Throwable $e):string{
 $msg=smtpSafeErrorText($e);$d=smtpLastDetail();
 return $d!==''&&str_starts_with($e->getMessage(),'smtp curl')?$msg.' Risposta del server: '.$d:$msg;
}
function smtpSafeErrorText(Throwable $e):string{
 if($e instanceof InvalidArgumentException)return $e->getMessage()==='new password required'?'Inserisci una nuova password SMTP quando cambi server o username.':'Parametri SMTP non validi: verifica server, porta, credenziali e indirizzi email.';
 return match($e->getMessage()){
 'smtp missing'=>'Nessuna configurazione SMTP salvata.',
 'smtp config','crypto','key'=>'Configurazione cifrata non leggibile. Controllare archivio privato e chiave applicativa.',
 'smtp save'=>'Scrittura della configurazione non riuscita. Verificare permessi e spazio della directory privata.',
 'smtp unavailable','smtp transport'=>'Trasporto SMTP cURL non disponibile sul server oppure destinatario non valido.',
 'dns'=>'Risoluzione DNS del server SMTP non riuscita.',
 'destination'=>'Destinazione SMTP non consentita: richiesto IPv4 pubblico.',
 'smtp curl 7'=>'Connessione SMTP rifiutata o bloccata dal provider (7): l\'hosting può bloccare l\'SMTP in uscita; usa il server di posta dello stesso hosting (es. mail.tuodominio) o chiedi lo sblocco.',
 'smtp curl 28'=>'Tempo di connessione SMTP scaduto (28).',
 'smtp curl 35','smtp curl 60','smtp curl 51','smtp curl 64'=>'Verifica TLS o certificato SMTP non riuscita.',
 'smtp curl 67'=>'Autenticazione SMTP rifiutata (67): di solito il nome utente deve essere l\'indirizzo email completo.',
 'smtp curl 55','smtp curl 56','smtp curl 8','smtp curl 25'=>'Trasmissione o risposta SMTP non valida; verificare mittente e policy del provider.',
 default=>'Operazione SMTP non riuscita. Nessun dettaglio riservato mostrato.'
 };
}
