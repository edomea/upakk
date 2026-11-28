<?php
require __DIR__.'/../backend/rbac-core.php';
foreach(array_keys(roleCatalog()) as $role){
 if(canChangeUserRole('operational_admin',$role,'technical_admin',false)||canChangeUserRole('operational_admin',$role,'operational_admin',false)||canChangeUserRole('editor',$role,'cashier',false)||canChangeUserRole('operational_admin',$role,'cashier',true))throw new RuntimeException('privilege escalation');
}
if(!canChangeUserRole('operational_admin','cashier','store_manager',false)||canChangeUserRole('operational_admin','technical_admin','editor',false)||canChangeUserRole('operational_admin','operational_admin','editor',false))throw new RuntimeException('role transition');
echo "Role transition policy checks passed\n";
