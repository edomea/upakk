<?php
declare(strict_types=1);
function staffProfileSchema(PDO $pdo):void{
 $pdo->exec("CREATE TABLE IF NOT EXISTS twc_staff_profiles (account_id BIGINT UNSIGNED PRIMARY KEY,first_name VARCHAR(100) NOT NULL,last_name VARCHAR(100) NOT NULL,FOREIGN KEY(account_id) REFERENCES twc_pending_accounts(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function staffProfileInput(array $input):array{
 $out=[];foreach(['first_name','last_name'] as $k){$v=$input[$k]??'';if(!is_string($v)||!mb_check_encoding($v,'UTF-8')||mb_strlen($v)>100||preg_match('/[\\x00-\\x1F\\x7F]/',$v))throw new InvalidArgumentException('name');$out[]=trim($v);}
 $out[]=nicknameInput($input['nickname']??'');return $out;
}
function staffProfileSave(PDO $pdo,int $id,array $profile):void{
 [$first,$last,$nick]=$profile;$q=$pdo->prepare('INSERT INTO twc_staff_profiles VALUES (?,?,?) ON DUPLICATE KEY UPDATE first_name=?,last_name=?');$q->execute([$id,$first,$last,$first,$last]);nicknameSave($pdo,'operational',$id,$nick);
}
function staffPendingChange(PDO $pdo,int $actor,int $target,string $action,array $input,string $technicalUsername):void{
 if(!$pdo->inTransaction())throw new RuntimeException('transaction');
 $q=$pdo->prepare("SELECT id FROM twc_pending_accounts WHERE id=? AND role_id='operational_admin' FOR UPDATE");$q->execute([$actor]);if(!$q->fetchColumn()||$actor===$target)throw new RuntimeException('permission');
 $q=$pdo->prepare('SELECT id,role_id FROM twc_pending_accounts WHERE id=? FOR UPDATE');$q->execute([$target]);$t=$q->fetch(PDO::FETCH_ASSOC);
 if(!$t||!ordinaryRole($t['role_id'])||operationalFind($pdo,$target))throw new RuntimeException('pending only');
 if($action==='staff_edit'){
  [$user,$email,$role]=staffInput($input);if(strcasecmp($user,$technicalUsername)===0)throw new InvalidArgumentException('username');$profile=staffProfileInput($input);
  staffStateChange($pdo,$actor,$target,$role,'active');$q=$pdo->prepare('UPDATE twc_pending_accounts SET username=?,email=? WHERE id=?');$q->execute([$user,$email,$target]);staffProfileSave($pdo,$target,$profile);
 }elseif($action==='staff_delete'){
  $q=$pdo->prepare("DELETE FROM twc_user_nicknames WHERE identity_type='operational' AND identity_id=?");$q->execute([$target]);
  $q=$pdo->prepare('DELETE FROM twc_pending_accounts WHERE id=?');$q->execute([$target]);return;
 }elseif($action!=='staff_cancel_invite')throw new InvalidArgumentException('action');
 $q=$pdo->prepare('DELETE FROM twc_account_invites WHERE account_id=?');$q->execute([$target]);
}
function staffNotice(string $title,string $message,bool $success):void{$_SESSION['staff_notice']=$message;$_SESSION['invite_notice']=['title'=>$title,'message'=>$message,'success'=>$success];}
