<?php
declare(strict_types=1);
function staffSessionSchema(PDO $pdo):void{
 $pdo->exec("CREATE TABLE IF NOT EXISTS twc_staff_sessions (id CHAR(64) PRIMARY KEY,account_id BIGINT UNSIGNED NOT NULL,fingerprint CHAR(64) NOT NULL,created_at DATETIME NOT NULL,last_seen DATETIME NOT NULL,INDEX(account_id,last_seen),INDEX(last_seen),FOREIGN KEY(account_id) REFERENCES twc_pending_accounts(id) ON DELETE CASCADE) ENGINE=InnoDB");
}
function staffSessionRegister(PDO $pdo,array $a):string{
 $id=bin2hex(random_bytes(32));$q=$pdo->prepare('INSERT INTO twc_staff_sessions VALUES (?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())');$q->execute([$id,$a['id'],operationalFingerprint($a)]);return $id;
}
function staffSessionCheck(PDO $pdo,array $a,mixed $id):bool{
 if(!is_string($id)||!preg_match('/^[a-f0-9]{64}$/D',$id)||!staffEnabled($a))return false;
 $q=$pdo->prepare('SELECT id FROM twc_staff_sessions WHERE id=? AND account_id=? AND fingerprint=? AND last_seen>=UTC_TIMESTAMP()-INTERVAL 15 MINUTE AND created_at>=UTC_TIMESTAMP()-INTERVAL 8 HOUR');$q->execute([$id,$a['id'],operationalFingerprint($a)]);if(!$q->fetchColumn())return false;
 $q=$pdo->prepare('UPDATE twc_staff_sessions SET last_seen=UTC_TIMESTAMP() WHERE id=? AND account_id=?');$q->execute([$id,$a['id']]);return true;
}
function staffSessionDrop(PDO $pdo,int $account,mixed $id):void{
 if(!is_string($id)||!preg_match('/^[a-f0-9]{64}$/D',$id))return;
 $q=$pdo->prepare('DELETE FROM twc_staff_sessions WHERE account_id=? AND id=?');$q->execute([$account,$id]);
}
function staffSessionList(PDO $pdo,array $a):array{
 $q=$pdo->prepare('SELECT id,created_at,last_seen FROM twc_staff_sessions WHERE account_id=? AND fingerprint=? AND last_seen>=UTC_TIMESTAMP()-INTERVAL 15 MINUTE AND created_at>=UTC_TIMESTAMP()-INTERVAL 8 HOUR ORDER BY last_seen DESC');$q->execute([$a['id'],operationalFingerprint($a)]);return $q->fetchAll(PDO::FETCH_ASSOC);
}
function staffRevokeTarget(PDO $pdo,int $actor,int $target):void{
 if(!$pdo->inTransaction())throw new RuntimeException('transaction required');
 $a=operationalFind($pdo,$actor);$t=operationalFind($pdo,$target);
 if(!$a||!$t||!staffEnabled($a)||$a['role_id']!=='operational_admin'||!ordinaryRole($t['role_id'])||$actor===$target)throw new RuntimeException('permission');
 $q=$pdo->prepare('SELECT id FROM twc_pending_accounts WHERE id=? FOR UPDATE');$q->execute([$target]);$q->fetchColumn();
 $q=$pdo->prepare('INSERT INTO twc_staff_state(account_id,status,generation) VALUES (?,\'active\',1) ON DUPLICATE KEY UPDATE generation=generation+1');$q->execute([$target]);
 $q=$pdo->prepare('DELETE FROM twc_staff_sessions WHERE account_id=?');$q->execute([$target]);
 $q=$pdo->prepare('INSERT INTO twc_staff_session_audit(actor_id,target_id,changed_at) VALUES (?,?,UTC_TIMESTAMP())');$q->execute([$actor,$target]);
}
function staffSessionAuditSchema(PDO $pdo):void{
 $pdo->exec("CREATE TABLE IF NOT EXISTS twc_staff_session_audit (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,actor_id BIGINT UNSIGNED NOT NULL,target_id BIGINT UNSIGNED NOT NULL,changed_at DATETIME NOT NULL,INDEX(target_id,changed_at)) ENGINE=InnoDB");
}
