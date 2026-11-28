<?php
require __DIR__.'/../backend/rbac-core.php';
require __DIR__.'/../backend/account-provision.php';
$x=pendingAccountInput(['username'=>'operatore','email'=>'ops@example.test','role'=>'operational_admin']);
if($x['username']!=='operatore'||!roleAllows('technical_admin',backendActionPermission('operational_provision'))||roleAllows('operational_admin',backendActionPermission('operational_provision')))throw new RuntimeException('policy');
foreach([['username'=>'x','email'=>'ops@example.test','role'=>'operational_admin'],['username'=>'operatore','email'=>'invalid','role'=>'operational_admin'],['username'=>'operatore','email'=>'ops@example.test','role'=>'technical_admin']] as $bad){try{pendingAccountInput($bad);throw new RuntimeException('invalid accepted');}catch(InvalidArgumentException $e){}}
echo "Provision input checks passed\n";
