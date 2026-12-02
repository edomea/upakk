<?php
declare(strict_types=1);
require __DIR__.'/../backend/rbac-core.php';
require __DIR__.'/../backend/i18n.php';
function e(string $s):string{return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function formStart():void{echo '<form method="post">';}
function field(string $name,string $label,string $type='text',string $auto='off'):void{echo '<label>'.e($label).'<input name="'.e($name).'" type="'.e($type).'"></label>';}
function action(string $name,string $label):void{echo '<button name="action" value="'.e($name).'">'.e($label).'</button></form>';}
session_start();$_SESSION=['auth'=>true,'csrf'=>'fixture'];
$view='dashboard';$admin=['id'=>1,'username'=>'admin-fixture','email'=>'admin@example.test'];$backendRole=legacyBackendRole($admin);
$_GET['section']='plugins';$pluginRows=['example-plugin'=>['manifest'=>['name'=>'Example','id'=>'example-plugin','version'=>'1.0.0'],'state'=>'disabled','digest'=>'fake']];
$pluginNotice='';$pluginStorageReady=true;$pluginSigningReady=true;
ob_start();require __DIR__.'/../backend/dashboard-view.php';$html=ob_get_clean();
foreach(['<h2>Plugin TWC</h2>','twc-backend','example-plugin','value="plugin_remove"','value="plugin_install"','enctype="multipart/form-data"','name="csrf"','</html>'] as $text)if(!str_contains($html,$text))throw new RuntimeException('render lacks '.$text);
// plugin comuni pubblicati con il Core (backend/plugins, copiati dai workflow): visibili nell'elenco
if(is_file(__DIR__.'/../backend/plugins/tps-security/twc-plugin.json')&&(!str_contains($html,'tps-security')||!str_contains($html,'Configura in Sicurezza')))throw new RuntimeException('bundled plugin not listed');
if(backendSectionPermission('plugins')!=='plugins.manage'||backendActionPermission('plugin_install')!=='plugins.manage'||roleAllows('operational_admin','plugins.manage'))throw new RuntimeException('privileges');
echo "Technical plugin dashboard and role gate passed\n";
