<?php
require __DIR__.'/../backend/rbac-core.php';
function check(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
check(legacyBackendRole(['id'=>1])==='technical_admin','legacy');
check(legacyBackendRole(['id'=>2,'role'=>'technical_admin'])==='','forged role');
foreach(['smtp.manage','backup.manage','updates.manage','security.manage','users.technical.manage'] as $p){check(roleAllows('technical_admin',$p),$p);foreach(array_keys(roleCatalog()) as $role)if($role!=='technical_admin')check(!roleAllows($role,$p),$role.' '.$p);}
check(!roleAllows('technical_admin','posts.publish'),'technical cannot publish');
check(roleAllows('operational_admin','posts.publish'),'operational publish');
check(!roleAllows('editor','posts.publish'),'editor cannot publish');
check(!roleAllows('cashier','inventory.adjust'),'cashier cannot adjust');
check(!roleAllows('unknown','dashboard.view'),'unknown role');
check(!roleAllows('technical_admin','unknown.permission'),'unknown permission');
check(backendSectionPermission('unknown')===null,'unknown route');
check(backendActionPermission('unknown')===null,'unknown action');
check(backendActionPermission('smtp_save')==='smtp.manage','smtp route');
echo "RBAC policy checks passed\n";
