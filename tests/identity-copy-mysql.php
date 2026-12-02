<?php
declare(strict_types=1);
// Copia dell'archivio utenti staging -> produzione e allineamento inverso su due database MySQL 8 di prova.
require __DIR__.'/../backend/tools/identity-copy-lib.php';
require __DIR__.'/../backend/rbac-core.php';require __DIR__.'/../backend/account-provision.php';require __DIR__.'/../backend/account-invite.php';require __DIR__.'/../backend/operational-auth.php';require __DIR__.'/../backend/staff-management.php';require __DIR__.'/../backend/staff-state.php';
function check(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
$root=new PDO('mysql:host=127.0.0.1;port=3306;charset=utf8mb4','root','ci-only-root',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
foreach(['twc_id_stage','twc_id_prod'] as $d){$root->exec("DROP DATABASE IF EXISTS $d");$root->exec("CREATE DATABASE $d");}
$open=fn(string $d)=>new PDO("mysql:host=127.0.0.1;port=3306;dbname=$d;charset=utf8mb4",'root','ci-only-root',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$s=$open('twc_id_stage');$p=$open('twc_id_prod');
$ks=random_bytes(32);$kp=random_bytes(32);$totpAdmin=random_bytes(20);$totpUser=random_bytes(20);
$s->exec('CREATE TABLE twc_admin (id INT PRIMARY KEY,username VARCHAR(64),password_hash VARCHAR(255),totp_cipher TEXT,recovery_hashes TEXT,master_hash VARCHAR(255),last_step BIGINT)');
$s->prepare('INSERT INTO twc_admin VALUES (1,?,?,?,?,?,0)')->execute(['antonio',password_hash('pw-admin-long-enough',PASSWORD_DEFAULT),idSeal($totpAdmin,$ks),'["h1"]','mh']);
pendingAccountSchema($s);invitationSchema($s);operationalSchema($s);staffStateSchema($s);staffSchema($s);
$s->exec("INSERT INTO twc_pending_accounts (username,email,role_id,created_at) VALUES ('redazione','r@example.test','editor',UTC_TIMESTAMP())");$uid=(int)$s->lastInsertId();
$s->prepare('INSERT INTO twc_operational_auth VALUES (?,?,?,?,?,UTC_TIMESTAMP())')->execute([$uid,'hash-u',idSeal($totpUser,$ks),5,'rec-u']);
$S=['pdo'=>$s,'key'=>$ks,'dir'=>'/priv/staging'];$P=['pdo'=>$p,'key'=>$kp,'dir'=>'/priv/production'];
// stessa chiave o stessa istanza: rifiutate
foreach([[$S,['pdo'=>$p,'key'=>$ks,'dir'=>'/priv/production']],[$S,['pdo'=>$p,'key'=>$kp,'dir'=>'/priv/staging']]] as [$a,$b]){$ok=false;try{twcIdentityCopy($a,$b,false);}catch(RuntimeException){$ok=true;}check($ok,'unsafe pair accepted');}
$r=twcIdentityCopy($S,$P,false);
check($r['twc_admin']===1&&$r['twc_operational_auth']===1&&$r['twc_pending_accounts']===1,'counts');
$a=$p->query('SELECT * FROM twc_admin')->fetch(PDO::FETCH_ASSOC);
check(idUnseal($a['totp_cipher'],$kp)===$totpAdmin,'admin totp re-sealed');
check(password_verify('pw-admin-long-enough',$a['password_hash'])&&$a['recovery_hashes']==='["h1"]'&&$a['master_hash']==='mh','admin hashes unchanged');
$ok=false;try{idUnseal($a['totp_cipher'],$ks);}catch(RuntimeException){$ok=true;}check($ok,'production cipher must not open with staging key');
$u=operationalFind($p,$uid);check($u!==null&&$u['username']==='redazione'&&idUnseal($u['totp_cipher'],$kp)===$totpUser&&$u['recovery_hash']==='rec-u','user copied');
// seconda prima-attivazione: rifiutata senza modifiche
$before=$p->query('SELECT totp_cipher FROM twc_admin')->fetchColumn();$ok=false;try{twcIdentityCopy($S,$P,false);}catch(RuntimeException){$ok=true;}
check($ok&&$p->query('SELECT totp_cipher FROM twc_admin')->fetchColumn()===$before,'second activation must refuse');
// allineamento produzione -> staging: la produzione è il riferimento
$p->exec("UPDATE twc_admin SET username='antonio.a'");$s->exec("INSERT INTO twc_pending_accounts (username,email,role_id,created_at) VALUES ('solo.staging','s@example.test','author',UTC_TIMESTAMP())");
$r=twcIdentityCopy($P,$S,true);
check($s->query('SELECT username FROM twc_admin')->fetchColumn()==='antonio.a'&&(int)$s->query('SELECT COUNT(*) FROM twc_pending_accounts')->fetchColumn()===1,'staging aligned to production');
check(idUnseal($s->query('SELECT totp_cipher FROM twc_admin')->fetchColumn(),$ks)===$totpAdmin,'staging totp sealed with staging key');
foreach(['twc_id_stage','twc_id_prod'] as $d)$root->exec("DROP DATABASE $d");
echo "Identity copy staging->production, refusal, re-sealing and production->staging alignment passed\n";
