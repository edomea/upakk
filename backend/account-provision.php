<?php
declare(strict_types=1);
function pendingAccountInput(array $data):array{
 $user=$data['username']??null;$email=$data['email']??null;$role=$data['role']??null;
 if(!is_string($user)||!preg_match('/^[A-Za-z0-9_.-]{3,64}$/D',$user)||!is_string($email)||strlen($email)>254||!filter_var($email,FILTER_VALIDATE_EMAIL)||$role!=='operational_admin')throw new InvalidArgumentException('account input');
 return ['username'=>$user,'email'=>$email,'role'=>$role];
}
function pendingAccountSchema(PDO $pdo):void{
 $pdo->exec("CREATE TABLE IF NOT EXISTS twc_pending_accounts (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,username VARCHAR(64) NOT NULL UNIQUE,email VARCHAR(254) NOT NULL,role_id VARCHAR(48) NOT NULL UNIQUE,created_at DATETIME NOT NULL,CONSTRAINT twc_pending_operational CHECK(role_id='operational_admin')) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci");
}
function provisionOperational(PDO $pdo,array $admin,array $input):void{
 if(!roleAllows(legacyBackendRole($admin),'users.operational.provision'))throw new RuntimeException('permission');
 $data=pendingAccountInput($input);
 if(strcasecmp($data['username'],$admin['username'])===0)throw new InvalidArgumentException('duplicate username');
 $q=$pdo->prepare('INSERT INTO twc_pending_accounts (username,email,role_id,created_at) VALUES (?,?,?,UTC_TIMESTAMP())');$q->execute([$data['username'],$data['email'],$data['role']]);
}
