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
// Sezioni dei plugin nel pannello tecnico (p-<plugin>-<id>): consentite con il permesso del plugin, non con quelle del Core
if(!function_exists('twcPluginAllowed')){function twcPluginAllowed(string $role,string $permission):bool{$known=false;foreach(roleCatalog() as $r)if(in_array($permission,$r[1],true)){$known=true;break;}return $known?roleAllows($role,$permission):$role==='technical_admin';}}
$rt=new class{public array $sections=['p-tps-seo-manager-seo-manager'=>['permission'=>'seo.configure'],'p-x-dati'=>['permission'=>'plugins.manage'],'p-x-seo'=>['permission'=>'seo.manage']];};
check(backendSectionAllowed('technical_admin','p-tps-seo-manager-seo-manager',$rt),'plugin section with plugin permission');
check(backendSectionAllowed('technical_admin','p-x-dati',$rt),'plugin section with known core permission');
check(!backendSectionAllowed('technical_admin','p-x-seo',$rt),'plugin section with operational permission stays closed');
check(!backendSectionAllowed('technical_admin','p-non-esiste',$rt)&&!backendSectionAllowed('technical_admin','p-tps-seo-manager-seo-manager',null),'unknown or no runtime');
check(!backendSectionAllowed('','p-tps-seo-manager-seo-manager',$rt),'no role');
check(backendSectionAllowed('technical_admin','smtp',$rt)&&!backendSectionAllowed('technical_admin','seo',$rt)&&!backendSectionAllowed('technical_admin',['x'],$rt),'core sections unchanged');
echo "RBAC policy checks passed\n";
