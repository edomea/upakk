<?php
declare(strict_types=1);
function staffStateSchema(PDO $pdo):void{
 $pdo->exec("CREATE TABLE IF NOT EXISTS twc_staff_state (account_id BIGINT UNSIGNED PRIMARY KEY, status VARCHAR(16) NOT NULL DEFAULT 'active', generation BIGINT UNSIGNED NOT NULL DEFAULT 0, FOREIGN KEY(account_id) REFERENCES twc_pending_accounts(id) ON DELETE CASCADE, CHECK(status IN ('active','suspended','disabled'))) ENGINE=InnoDB");
 $pdo->exec("CREATE TABLE IF NOT EXISTS twc_staff_history (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,actor_id BIGINT UNSIGNED NOT NULL,target_id BIGINT UNSIGNED NOT NULL,old_role VARCHAR(48) NOT NULL,new_role VARCHAR(48) NOT NULL,old_status VARCHAR(16) NOT NULL,new_status VARCHAR(16) NOT NULL,changed_at DATETIME NOT NULL,INDEX(target_id,changed_at)) ENGINE=InnoDB");
}
function staffEnabled(array $a):bool{return ($a['status']??'active')==='active';}
function staffStateChange(PDO $pdo,int $actor,int $target,string $nextRole,string $nextStatus):void{
 if(!$pdo->inTransaction())throw new RuntimeException('transaction required');
 $q=$pdo->prepare("SELECT p.id,p.role_id,COALESCE(s.status,'active') status FROM twc_pending_accounts p LEFT JOIN twc_staff_state s ON s.account_id=p.id WHERE p.id IN (?,?) ORDER BY p.id FOR UPDATE");$q->execute([$actor,$target]);$rows=[];foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row)$rows[(int)$row['id']]=$row;
 $a=$rows[$actor]??null;$t=$rows[$target]??null;
 if(!$a||!$t||!staffEnabled($a)||!canChangeUserRole($a['role_id'],$t['role_id'],$nextRole,$actor===$target)||!in_array($nextStatus,['active','suspended','disabled'],true))throw new RuntimeException('permission');
 if($t['role_id']===$nextRole&&$t['status']===$nextStatus)return;
 $q=$pdo->prepare('UPDATE twc_pending_accounts SET role_id=? WHERE id=?');$q->execute([$nextRole,$target]);
 $q=$pdo->prepare('INSERT INTO twc_staff_state (account_id,status,generation) VALUES (?,?,1) ON DUPLICATE KEY UPDATE status=?,generation=generation+1');$q->execute([$target,$nextStatus,$nextStatus]);
 // No old pending invitation survives a role or status change.
 $q=$pdo->prepare('DELETE FROM twc_account_invites WHERE account_id=?');$q->execute([$target]);
 $q=$pdo->prepare('INSERT INTO twc_staff_history (actor_id,target_id,old_role,new_role,old_status,new_status,changed_at) VALUES (?,?,?,?,?,?,UTC_TIMESTAMP())');$q->execute([$actor,$target,$t['role_id'],$nextRole,$t['status'],$nextStatus]);
}
