<?php
declare(strict_types=1);
function staffRecoveryProof(array $a,array $input,string $mode,string $dir):?array{
 $key=$input['recovery_key']??null;
 if(!is_string($key)||!recoveryMatches([$a['recovery_hash']],trim($key)))return null;
 if($mode==='password'){
  $pw=$input['new_password']??null;$otp=$input['otp']??null;
  if(!is_string($pw)||strlen($pw)>256||mb_strlen($pw)<15||$pw!==($input['confirm_password']??null)||!is_string($otp))return null;
  $step=otpStep(unseal($a['totp_cipher'],keyRead($dir)),$otp,(int)$a['last_step']);
  return $step===null?null:['password_hash'=>password_hash($pw,PASSWORD_ARGON2ID),'step'=>$step];
 }
 $pw=$input['password']??null;
 return is_string($pw)&&strlen($pw)<=256&&password_verify($pw,$a['password_hash'])?['secret'=>bin2hex(random_bytes(20))]:null;
}
function staffRecoveryDispatch(PDO $pdo,string $dir,array $admin,callable $reset,callable $safe):void{
 $act=$_POST['action']??null;$method=$_SERVER['REQUEST_METHOD']??'GET';
 $pending=$_SESSION['staff_recovery']??null;
 if(!is_array($pending)){
  if($method!=='POST'||!in_array($act,['reset_begin','password_reset_begin'],true)||!is_string($_POST['username']??null)||hash_equals($admin['username'],$_POST['username']))return;
  if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf'])){http_response_code(403);exit;}
  limitAttempt($dir);$q=$pdo->prepare('SELECT id FROM twc_pending_accounts WHERE BINARY username=BINARY ?');$q->execute([$_POST['username']]);$id=$q->fetchColumn();$a=$id?operationalFind($pdo,(int)$id):null;
  $mode=$act==='password_reset_begin'?'password':'mfa';$proof=$a&&staffEnabled($a)?staffRecoveryProof($a,$_POST,$mode,$dir):null;
  if($proof&&$mode==='password'){
   $q=$pdo->prepare('UPDATE twc_operational_auth SET last_step=? WHERE account_id=? AND last_step<? AND BINARY password_hash=BINARY ? AND BINARY totp_cipher=BINARY ? AND BINARY recovery_hash=BINARY ?');$q->execute([$proof['step'],$a['id'],$proof['step'],$a['password_hash'],$a['totp_cipher'],$a['recovery_hash']]);if($q->rowCount()!==1)$proof=null;
  }
  if(!$proof){auditEvent($pdo,'staff_recovery','failure');$_SESSION['auth_error']=true;$_SESSION['activation_error']='Verifica recupero non riuscita.';$safe();}
  $reset();$_SESSION['staff_recovery']=$proof+['id'=>(int)$a['id'],'fingerprint'=>operationalFingerprint($a),'mode'=>$mode,'until'=>time()+600];
  if($mode==='password')$_SESSION['staff_recovery']['key']=bin2hex(random_bytes(32));$safe();
 }
 $a=operationalFind($pdo,(int)$pending['id']);
 if(!$a||!staffEnabled($a)||$pending['until']<time()||!hash_equals(operationalFingerprint($a),$pending['fingerprint'])){unset($_SESSION['staff_recovery']);$_SESSION['activation_error']='Procedura scaduta. Ripeti il recupero.';$safe();}
 $message='';
 if($method==='POST'){
  if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf'])){http_response_code(403);exit;}
  if($act==='staff_recovery_cancel'){unset($_SESSION['staff_recovery']);$safe();}
  if($act==='staff_recovery_verify'&&$pending['mode']==='mfa'&&!isset($pending['key'])){
   limitAttempt($dir);$otp=$_POST['new_otp']??null;$step=is_string($otp)?otpStep(hex2bin($pending['secret']),$otp):null;
   if($step!==null){$_SESSION['staff_recovery']['step']=$step;$_SESSION['staff_recovery']['key']=bin2hex(random_bytes(32));$safe();}
   $message='Autenticazione errata';$_SESSION['auth_error']=true;auditEvent($pdo,'staff_recovery_mfa','failure');
  }elseif($act==='staff_recovery_download'&&isset($pending['key'])){
   $_SESSION['staff_recovery']['downloaded']=true;header('Content-Type: text/plain; charset=UTF-8');header('Content-Disposition: attachment; filename="Recovery-Key.txt"');echo "Utente: ".$a['username']."\nRecovery Key: ".$pending['key']."\nConservare offline.";exit;
  }elseif($act==='staff_recovery_commit'&&isset($pending['key'])&&($pending['downloaded']??false)&&($_POST['saved']??null)==='yes'){
   $hash=password_hash($pending['key'],PASSWORD_ARGON2ID);$pdo->beginTransaction();try{$q=$pdo->prepare('SELECT id FROM twc_pending_accounts WHERE id=? FOR UPDATE');$q->execute([$a['id']]);$fresh=operationalFind($pdo,(int)$a['id']);if(!$fresh||!staffEnabled($fresh)||!hash_equals(operationalFingerprint($fresh),$pending['fingerprint']))throw new RuntimeException('stale recovery');
   if($pending['mode']==='password'){
    $q=$pdo->prepare('UPDATE twc_operational_auth SET password_hash=?,recovery_hash=? WHERE account_id=? AND BINARY password_hash=BINARY ? AND BINARY totp_cipher=BINARY ? AND BINARY recovery_hash=BINARY ?');$q->execute([$pending['password_hash'],$hash,$a['id'],$a['password_hash'],$a['totp_cipher'],$a['recovery_hash']]);
   }else{
    $q=$pdo->prepare('UPDATE twc_operational_auth SET totp_cipher=?,last_step=?,recovery_hash=? WHERE account_id=? AND BINARY password_hash=BINARY ? AND BINARY totp_cipher=BINARY ? AND BINARY recovery_hash=BINARY ?');$q->execute([seal(hex2bin($pending['secret']),keyRead($dir)),$pending['step'],$hash,$a['id'],$a['password_hash'],$a['totp_cipher'],$a['recovery_hash']]);
   }
   $changed=$q->rowCount()===1;$pdo->commit();}catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();$changed=false;}if($changed){auditEvent($pdo,'staff_recovery','success');$reset();$_SESSION['profile_notice']=true;$safe();}
   unset($_SESSION['staff_recovery']);$_SESSION['activation_error']='Procedura non più valida.';$safe();
  }else{$message='Completa i passaggi richiesti.';}
 }
 $a['nickname']=nicknameRead($pdo,'operational',(int)$a['id']);require __DIR__.'/staff-recovery-view.php';exit;
}
