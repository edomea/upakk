<?php
declare(strict_types=1);
require __DIR__.'/../backend/rbac-core.php';require __DIR__.'/../backend/account-provision.php';require __DIR__.'/../backend/account-invite.php';require __DIR__.'/../backend/operational-auth.php';require __DIR__.'/../backend/staff-management.php';
$pdo=new PDO('mysql:host=127.0.0.1;port=3306;dbname=twc_ci;charset=utf8mb4','twc_ci','ci-only-password',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
require __DIR__.'/../backend/staff-state.php';pendingAccountSchema($pdo);invitationSchema($pdo);operationalSchema($pdo);staffStateSchema($pdo);
$pdo->exec("INSERT INTO twc_pending_accounts (username,email,role_id,created_at) VALUES ('existing.ops','ops@example.test','operational_admin',UTC_TIMESTAMP())");
$id=(int)$pdo->lastInsertId();$q=$pdo->prepare("INSERT INTO twc_operational_auth VALUES (?,?,?,?,?,UTC_TIMESTAMP())");$q->execute([$id,'existing-hash','existing-cipher',123,'existing-recovery']);
$before=operationalFind($pdo,$id);
staffSchema($pdo);staffSchema($pdo);
if(operationalFind($pdo,$id)!==$before)throw new RuntimeException('existing identity changed');
$q=$pdo->prepare("INSERT INTO twc_pending_accounts (username,email,role_id,created_at) VALUES (?,?,?,UTC_TIMESTAMP())");
$q->execute(['editor.one','one@example.test','editor']);$eid=(int)$pdo->lastInsertId();$q->execute(['editor.two','two@example.test','editor']);
try{$q->execute(['ops.second','second@example.test','operational_admin']);throw new RuntimeException('singleton bypass');}catch(PDOException $e){if($e->getCode()!=='23000')throw $e;}
$url=invitationIssue($pdo,$eid,'one@example.test','https://example.test/backend/');$hash=hash('sha256',substr($url,-64));$q=$pdo->prepare("UPDATE twc_account_invites SET delivery='accepted' WHERE account_id=?");$q->execute([$eid]);
if(invitationLookup($pdo,$hash)['role_id']!=='editor')throw new RuntimeException('invitation');
echo "MySQL 8 migration, repeat migration, identity preservation, duplicate ordinary roles, singleton and invite passed\n";

$q=$pdo->prepare("INSERT INTO twc_operational_auth VALUES (?,?,?,?,?,UTC_TIMESTAMP())");$q->execute([$eid,'user-hash','user-cipher',234,'user-recovery']);
$old=operationalFind($pdo,$eid);$sess=['operational_fingerprint'=>operationalFingerprint($old)];
$pdo->beginTransaction();staffStateChange($pdo,$id,$eid,'author','suspended');$pdo->commit();
$fresh=operationalFind($pdo,$eid);if($fresh['role_id']!=='author'||staffEnabled($fresh)||operationalSessionValid($fresh,$sess)||invitationLookup($pdo,$hash))throw new RuntimeException('state change');
$pdo->beginTransaction();staffStateChange($pdo,$id,$eid,'editor','active');$pdo->commit();
$fresh=operationalFind($pdo,$eid);if(!staffEnabled($fresh)||operationalSessionValid($fresh,$sess))throw new RuntimeException('session revival');
foreach([[$id,$id,'editor'],[$eid,$id,'editor'],[$id,$eid,'technical_admin']] as $args){$pdo->beginTransaction();$blocked=false;try{staffStateChange($pdo,...[...$args,'disabled']);}catch(RuntimeException $e){$blocked=true;}finally{$pdo->rollBack();}if(!$blocked)throw new RuntimeException('admin protection');}
if((int)$pdo->query('SELECT COUNT(*) FROM twc_staff_history')->fetchColumn()!==2)throw new RuntimeException('history');
echo "State, role, protection and session invalidation passed\n";

require __DIR__.'/../backend/staff-sessions.php';staffSessionSchema($pdo);staffSessionAuditSchema($pdo);
$user=operationalFind($pdo,$eid);$sid=staffSessionRegister($pdo,$user);$sid2=staffSessionRegister($pdo,$user);
if(!staffSessionCheck($pdo,$user,$sid)||count(staffSessionList($pdo,$user))!==2)throw new RuntimeException('registry');
$pdo->beginTransaction();staffRevokeTarget($pdo,$id,$eid);$pdo->commit();
$user=operationalFind($pdo,$eid);if(staffSessionCheck($pdo,$user,$sid)||staffSessionList($pdo,$user))throw new RuntimeException('revocation');
$pdo->beginTransaction();$blocked=false;try{staffRevokeTarget($pdo,$id,$id);}catch(RuntimeException $e){$blocked=true;}finally{$pdo->rollBack();}if(!$blocked)throw new RuntimeException('protected revocation');
$s=staffSessionRegister($pdo,$user);$pdo->prepare("UPDATE twc_staff_sessions SET last_seen=UTC_TIMESTAMP()-INTERVAL 16 MINUTE WHERE id=?")->execute([$s]);if(staffSessionCheck($pdo,$user,$s))throw new RuntimeException('expiry');
echo "Staff registry, expiry and revocation passed\n";

require __DIR__.'/../backend/authenticator-label.php';require __DIR__.'/../backend/staff-profile.php';nicknameSchema($pdo);staffProfileSchema($pdo);
$q=$pdo->prepare("INSERT INTO twc_pending_accounts (username,email,role_id,created_at) VALUES (?,?,?,UTC_TIMESTAMP())");$q->execute(['pending.edit','pending@example.test','editor']);$pid=(int)$pdo->lastInsertId();
$pdo->beginTransaction();staffPendingChange($pdo,$id,$pid,'staff_edit',['username'=>'pending.corrected','email'=>'corrected@example.test','role'=>'editor','first_name'=>'Test','last_name'=>'User','nickname'=>'Alex'],'tech');$pdo->commit();
if(nicknameRead($pdo,'operational',$pid)!=='Alex')throw new RuntimeException('nickname');
$pdo->beginTransaction();staffPendingChange($pdo,$id,$pid,'staff_delete',[],'tech');$pdo->commit();
if(nicknameRead($pdo,'operational',$pid)!=='')throw new RuntimeException('nickname orphan');
$pdo->beginTransaction();$blocked=false;try{staffPendingChange($pdo,$id,$eid,'staff_delete',[],'tech');}catch(RuntimeException $e){$blocked=true;}finally{$pdo->rollBack();}if(!$blocked)throw new RuntimeException('active delete');
echo "Pending profile and deletion protections passed\n";
