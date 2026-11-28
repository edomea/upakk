<?php
require_once __DIR__.'/../backend/rbac-core.php';require_once __DIR__.'/../backend/staff-management.php';
require __DIR__.'/../backend/operational-auth.php';require __DIR__.'/../backend/staff-state.php';
$a=['id'=>1,'username'=>'ops','email'=>'ops@example.test','role_id'=>'operational_admin','password_hash'=>'hash','totp_cipher'=>'cipher','recovery_hash'=>'recovery'];
$s=['operational_fingerprint'=>operationalFingerprint($a)];
if(!operationalSessionValid($a,$s))throw new RuntimeException('valid session');
$a['role_id']='technical_admin';if(operationalSessionValid($a,$s))throw new RuntimeException('role bypass');
$a['role_id']='operational_admin';$a['password_hash']='changed';if(operationalSessionValid($a,$s))throw new RuntimeException('stale session');
echo "Operational fingerprint checks passed\n";
