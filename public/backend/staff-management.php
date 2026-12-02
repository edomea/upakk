<?php
declare(strict_types=1);
require_once __DIR__.'/username-policy.php';
function ordinaryRole(string $role):bool{return isset(roleCatalog()[$role])&&!in_array($role,['technical_admin','operational_admin'],true);}
function staffInput(array $in):array{
 $u=$in['username']??null;$e=$in['email']??null;$r=$in['role']??null;
 if(!is_string($u)||!preg_match('/^[A-Za-z0-9_.-]{3,64}$/D',$u)||!is_string($e)||strlen($e)>254||!filter_var($e,FILTER_VALIDATE_EMAIL)||!is_string($r)||!ordinaryRole($r))throw new InvalidArgumentException('staff input');
 return [$u,$e,$r];
}
function staffSchema(PDO $pdo):void{
 // MySQL named locks max 64 bytes; drain result before subsequent statements.
 $lock='twc-staff-'.substr(hash('sha256',(string)$pdo->query('SELECT DATABASE()')->fetchColumn()),0,40);
 $q=$pdo->prepare('SELECT GET_LOCK(?,5)');$q->execute([$lock]);$ok=(int)$q->fetchColumn();$q->closeCursor();if($ok!==1)throw new RuntimeException('migration lock');
 try{
  $q=$pdo->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='twc_pending_accounts' AND INDEX_NAME='twc_one_operational' AND NON_UNIQUE=0");$protected=(int)$q->fetchColumn()>0;$q->closeCursor();
  if(!$protected){
   $q=$pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='twc_pending_accounts' AND COLUMN_NAME='operational_singleton'");$exists=(int)$q->fetchColumn()>0;$q->closeCursor();
   if(!$exists)$pdo->exec("ALTER TABLE twc_pending_accounts ADD COLUMN operational_singleton TINYINT GENERATED ALWAYS AS (CASE WHEN role_id='operational_admin' THEN 1 ELSE NULL END) STORED, ADD UNIQUE KEY twc_one_operational (operational_singleton)");
   else $pdo->exec("ALTER TABLE twc_pending_accounts ADD UNIQUE KEY twc_one_operational (operational_singleton)");
  }
  $q=$pdo->query("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='twc_pending_accounts' AND CONSTRAINT_NAME='twc_pending_operational'");$exists=(int)$q->fetchColumn()>0;$q->closeCursor();
  if($exists)$pdo->exec("ALTER TABLE twc_pending_accounts DROP CHECK twc_pending_operational");
  $q=$pdo->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='twc_pending_accounts' AND INDEX_NAME='role_id' AND NON_UNIQUE=0");$exists=(int)$q->fetchColumn()>0;$q->closeCursor();
  if($exists)$pdo->exec("ALTER TABLE twc_pending_accounts DROP INDEX role_id");
 }finally{$q=$pdo->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);$q->closeCursor();}
}
function staffAvailable(PDO $pdo):bool{
 try{staffSchema($pdo);return true;}catch(Throwable $e){error_log('TWC staff migration failure: '.get_class($e).' SQLSTATE '.preg_replace('/[^A-Za-z0-9]/','',(string)$e->getCode()).($e instanceof PDOException?' driver '.(int)($e->errorInfo[1]??0):''));return false;}
}
function staffManage(PDO $pdo,string $dir,array $actor,array $technical):void{
 if(!roleAllows($actor['role_id'],'users.operational.manage')){http_response_code(403);exit;}
 if(!staffAvailable($pdo)){$_SESSION['staff_notice']='Gestione multiutente temporaneamente non disponibile.';header('Location: ./?section=users',true,303);exit;}
 if(!roleAllows($actor['role_id'],'users.operational.manage')){http_response_code(403);exit;}
 limitAttempt($dir);$pw=$_POST['current_password']??null;$otp=$_POST['otp']??null;
 $step=is_string($pw)&&strlen($pw)<=256&&is_string($otp)&&password_verify($pw,$actor['password_hash'])?otpStep(unseal($actor['totp_cipher'],keyRead($dir)),$otp,(int)$actor['last_step']):null;
 $back=function():void{header('Location: ./?section=users',true,303);exit;};
 if($step===null){$_SESSION['auth_error']=true;$back();}
 $pdo->beginTransaction();
 try{
  $q=$pdo->prepare("SELECT id FROM twc_pending_accounts WHERE id=? AND role_id='operational_admin' FOR UPDATE");$q->execute([$actor['id']]);if(!$q->fetchColumn())throw new RuntimeException('permission');
  $q=$pdo->prepare('UPDATE twc_operational_auth SET last_step=? WHERE account_id=? AND last_step<? AND BINARY password_hash=BINARY ? AND BINARY totp_cipher=BINARY ?');$q->execute([$step,$actor['id'],$step,$actor['password_hash'],$actor['totp_cipher']]);if($q->rowCount()!==1){$_SESSION['auth_error']=true;throw new RuntimeException('authentication');}
  $act=$_POST['action'];$id=0;
  if(in_array($act,['staff_edit','staff_delete','staff_cancel_invite'],true)){
   $target=filter_var($_POST['account_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
   if(!$target||($_POST['confirm']??null)!=='yes')throw new InvalidArgumentException('confirmation');
   staffPendingChange($pdo,(int)$actor['id'],(int)$target,$act,$_POST,$technical['username']);$pdo->commit();
   $title=match($act){'staff_edit'=>'Utente aggiornato','staff_delete'=>'Utente eliminato',default=>'Invito annullato'};
   staffNotice($title,$act==='staff_delete'?'Account non attivato eliminato.':'L’invito precedente non è più valido. Puoi inviare un nuovo invito.',true);auditEvent($pdo,$act,'success');$back();
  }
  if($act==='staff_revoke'){
   $target=filter_var($_POST['account_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
   if(!$target||($_POST['confirm']??null)!=='yes')throw new InvalidArgumentException('revoke');
   staffRevokeTarget($pdo,(int)$actor['id'],(int)$target);$pdo->commit();$_SESSION['staff_notice']='Tutte le sessioni dell’utente sono state revocate.';auditEvent($pdo,'staff_revoke','success');$back();
  }
  if($act==='staff_state'){
   $target=filter_var($_POST['account_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
   $role=$_POST['role']??null;$status=$_POST['status']??null;
   if(!$target||!is_string($role)||!is_string($status)||($_POST['confirm']??null)!=='yes')throw new InvalidArgumentException('state');
   staffStateChange($pdo,(int)$actor['id'],(int)$target,$role,$status);
   $pdo->commit();$_SESSION['staff_notice']='Account aggiornato. Le precedenti sessioni e gli inviti sono invalidati.';auditEvent($pdo,'staff_state','success');$back();
  }
  if($act==='staff_create'){
   [$user,$email,$role]=staffInput($_POST);$profile=staffProfileInput($_POST);
   if(strcasecmp($user,$technical['username'])===0)throw new InvalidArgumentException('username');
   $q=$pdo->prepare('INSERT INTO twc_pending_accounts (username,email,role_id,created_at) VALUES (?,?,?,UTC_TIMESTAMP())');$q->execute([$user,$email,$role]);$id=(int)$pdo->lastInsertId();staffProfileSave($pdo,$id,$profile);
  }else{
   $id=filter_var($_POST['account_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$id)throw new InvalidArgumentException('id');
   $q=$pdo->prepare('SELECT p.id,p.email,p.role_id,a.activated_at,COALESCE(s.status,\'active\') status FROM twc_pending_accounts p LEFT JOIN twc_operational_auth a ON a.account_id=p.id LEFT JOIN twc_staff_state s ON s.account_id=p.id WHERE p.id=? FOR UPDATE');$q->execute([$id]);$target=$q->fetch(PDO::FETCH_ASSOC);
   if(!$target||!ordinaryRole($target['role_id'])||!staffEnabled($target)||!empty($target['activated_at']))throw new RuntimeException('target');
   $email=$target['email'];
  }
  $host=(WEB_CORE_ENVIRONMENT==='production'?'':WEB_CORE_ENVIRONMENT.'.').WEB_CORE_DOMAIN;
  $url=invitationIssue($pdo,$id,$email,'https://'.$host.'/backend/');$pdo->commit();
 }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();if($ex instanceof PDOException&&($ex->errorInfo[1]??0)==1062)staffNotice('Username già esistente','Scegli un altro username.',false);elseif(isset($_POST['username'])&&(!is_string($_POST['username'])||!preg_match('/^[A-Za-z0-9_.-]{3,64}$/D',$_POST['username'])))staffNotice('Username non valido',TWC_USERNAME_ERROR,false);else staffNotice('Operazione non riuscita','Verifica i dati e usa un codice MFA non ancora utilizzato.',false);auditEvent($pdo,'staff_provision','failure');$back();}
 $delivery='failed';
 try{$cfg=smtpLoad($dir);if(!$cfg)throw new RuntimeException('smtp missing');smtpSendText($cfg,$email,'Attivazione account', "Invito personale valido 24 ore.\n".$url."\nNon inoltrare il messaggio.");$delivery='accepted';}catch(Throwable $ex){}
 $q=$pdo->prepare("UPDATE twc_account_invites SET delivery=?,expires_at=IF(?='accepted',expires_at,UTC_TIMESTAMP()) WHERE account_id=? AND token_hash=?");$q->execute([$delivery,$delivery,$id,hash('sha256',substr($url,-64))]);
 $_SESSION['staff_notice']=$delivery==='accepted'?'Invito accettato dal server SMTP.':'Account registrato, invio non riuscito. Puoi reinviare l’invito.';
 staffNotice($act==='staff_create'?($delivery==='accepted'?'Utente creato, invito inviato':'Utente creato, invio invito non riuscito'):($delivery==='accepted'?'Invito inviato':'Invio invito non riuscito'),$_SESSION['staff_notice'],$delivery==='accepted');
 auditEvent($pdo,'staff_provision',$delivery==='accepted'?'success':'failure');$back();
}
