<?php
declare(strict_types=1);
function invitationSchema(PDO $pdo):void{
 $pdo->exec("CREATE TABLE IF NOT EXISTS twc_account_invites (account_id BIGINT UNSIGNED PRIMARY KEY,token_hash CHAR(64) NOT NULL UNIQUE,expires_at DATETIME NOT NULL,issued_at DATETIME NOT NULL,delivery VARCHAR(16) NOT NULL,recipient VARCHAR(254) NOT NULL,FOREIGN KEY(account_id) REFERENCES twc_pending_accounts(id) ON DELETE CASCADE) ENGINE=InnoDB");
}
function invitationToken():string{return bin2hex(random_bytes(32));}
function invitationUrl(string $base,string $token):string{
 if(!preg_match('~^https://[a-zA-Z0-9.-]+/backend/$~D',$base)||!preg_match('/^[a-f0-9]{64}$/D',$token))throw new InvalidArgumentException('activation url');
 return $base.'?invite='.$token;
}
function invitationEdit(PDO $pdo,array $admin,int $id,array $input):void{
 if(!roleAllows(legacyBackendRole($admin),'users.operational.provision'))throw new RuntimeException('permission');
 $data=pendingAccountInput($input);if(strcasecmp($data['username'],$admin['username'])===0)throw new InvalidArgumentException('duplicate username');
 $q=$pdo->prepare('UPDATE twc_pending_accounts SET username=?,email=? WHERE id=?');$q->execute([$data['username'],$data['email'],$id]);
 $q=$pdo->prepare('DELETE FROM twc_account_invites WHERE account_id=?');$q->execute([$id]);
}
function invitationIssue(PDO $pdo,int $id,string $recipient,string $base):string{
 $token=invitationToken();$url=invitationUrl($base,$token);
 $q=$pdo->prepare("INSERT INTO twc_account_invites (account_id,token_hash,expires_at,issued_at,delivery,recipient) VALUES (?,?,UTC_TIMESTAMP()+INTERVAL 24 HOUR,UTC_TIMESTAMP(),'pending',?) ON DUPLICATE KEY UPDATE token_hash=VALUES(token_hash),expires_at=VALUES(expires_at),issued_at=VALUES(issued_at),delivery='pending',recipient=VALUES(recipient)");
 $q->execute([$id,hash('sha256',$token),$recipient]);return $url;
}
