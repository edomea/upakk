<?php
declare(strict_types=1);
function nicknameInput(mixed $value):string{
 if(!is_string($value)||!preg_match('/^[\p{L}\p{N} _.-]{0,24}$/uD',$value))throw new InvalidArgumentException('nickname');
 return trim($value);
}
function roleAbbreviation(string $role):string{
 $codes=['technical_admin'=>'AT','operational_admin'=>'AO','editorial_manager'=>'RE','editor'=>'ED','author'=>'AU','seo_manager'=>'SEO','marketing'=>'MKT','commercial_director'=>'DC','area_manager'=>'AM','store_manager'=>'SM','ecommerce_manager'=>'EC','department_manager'=>'RR','salesperson'=>'COM','sales_agent'=>'AG','cashier'=>'CAS','buyer'=>'BUY','logistics_manager'=>'RL','warehouse_worker'=>'MAG','accounting'=>'CONT','customer_support'=>'AC'];
 return $codes[$role]??throw new InvalidArgumentException('role');
}
function authenticatorIssuer(string $domain,string $role,string $environment,string $nickname=''):string{
 if(!preg_match('/^(?=.{1,253}$)(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?\.)+[a-zA-Z]{2,63}$/D',$domain))throw new InvalidArgumentException('domain');
 $code=roleAbbreviation($role);$nickname=nicknameInput($nickname);
 if(!in_array($environment,['production','staging','development'],true))throw new InvalidArgumentException('environment');
 return strtolower($domain).' - '.($nickname!==''?$nickname:$code).match($environment){'staging'=>' - STG','development'=>' - DEV',default=>''};
}
// Separate additive metadata table; existing credential tables stay unchanged.
function nicknameSchema(PDO $pdo):void{
 $pdo->exec("CREATE TABLE IF NOT EXISTS twc_user_nicknames (identity_type VARCHAR(16) NOT NULL,identity_id BIGINT UNSIGNED NOT NULL,nickname VARCHAR(96) NOT NULL,PRIMARY KEY(identity_type,identity_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function nicknameRead(PDO $pdo,string $type,int $id):string{
 $q=$pdo->prepare('SELECT nickname FROM twc_user_nicknames WHERE identity_type=? AND identity_id=?');$q->execute([$type,$id]);return (string)$q->fetchColumn();
}
function nicknameSave(PDO $pdo,string $type,int $id,string $nickname):void{
 $q=$pdo->prepare('INSERT INTO twc_user_nicknames (identity_type,identity_id,nickname) VALUES (?,?,?) ON DUPLICATE KEY UPDATE nickname=?');$q->execute([$type,$id,$nickname,$nickname]);
}
