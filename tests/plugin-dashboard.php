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
require_once __DIR__.'/../backend/plugin-session.php';
// Sezione chiusa: solo l'ingresso con password + codice, nessuna operazione visibile.
ob_start();require __DIR__.'/../backend/dashboard-view.php';$html=ob_get_clean();
foreach(['value="plugin_unlock"','Entra nella gestione plugin','name="current_password"','name="otp"','</html>'] as $text)if(!str_contains($html,$text))throw new RuntimeException('gate lacks '.$text);
foreach(['example-plugin','value="plugin_remove"','value="plugin_install"','value="plugin_toggle"','Sblocca gli interruttori'] as $text)if(str_contains($html,$text))throw new RuntimeException('gate shows '.$text);
// Sessione aperta: operazioni senza credenziali ripetute.
twcPluginSessionTouch();
ob_start();require __DIR__.'/../backend/dashboard-view.php';$html=ob_get_clean();
foreach(['example-plugin','value="plugin_remove"','value="plugin_install"','enctype="multipart/form-data"','name="csrf"','</html>'] as $text)if(!str_contains($html,$text))throw new RuntimeException('render lacks '.$text);
if(str_contains($html,'name="current_password"')||str_contains($html,'value="plugin_unlock"'))throw new RuntimeException('credentials asked inside the session');
// TPS Plugin Runtime nel pannello: tabella per stato, menu e sezione di un plugin attivo
require_once __DIR__.'/../backend/plugin-runtime.php';
function rtCopy(string $src,string $dst):void{mkdir($dst,0700,true);foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST) as $f){$t=$dst.'/'.substr($f->getPathname(),strlen($src)+1);$f->isDir()?mkdir($t,0700):copy($f->getPathname(),$t);}}
$rtPriv=sys_get_temp_dir().'/rt-dash-'.bin2hex(random_bytes(4));$rtCore=$rtPriv.'-core';mkdir($rtPriv,0700);
foreach(['tps-hello'=>__DIR__.'/fixtures/plugins/tps-hello','tps-crash'=>__DIR__.'/fixtures/plugins/tps-crash','tps-security'=>__DIR__.'/../tps/plugins/tps-security'] as $pid=>$src){rtCopy($src,$rtCore.'/'.$pid);file_put_contents($rtCore.'/'.$pid.'/.twc-files.json',json_encode(['files'=>TwcRuntime::hashTree($rtCore.'/'.$pid)]));}
if(!function_exists('twcPluginAllowed')){function twcPluginAllowed(string $role,string $permission):bool{return roleAllows($role,$permission);}}
$rtPdo=new PDO('sqlite::memory:');$rtPdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$twcRuntime=new TwcRuntime($rtPriv,$rtCore,$rtPdo,'0.1.0',['login']);$twcRuntime->activate('tps-hello');
$twcRuntime=new TwcRuntime($rtPriv,$rtCore,$rtPdo,'0.1.0',['login']);$twcRuntime->boot();
ob_start();require __DIR__.'/../backend/dashboard-view.php';$html=ob_get_clean();
foreach(['Plugin eseguiti dal Core','tps-hello','value="plugin_toggle"','value="plugin_activate"','name="approve_capabilities"','Integrato nel Core','Configura in Sicurezza','Plugin attivi','?section=p-tps-hello-saluti','Sessione di gestione attiva'] as $t)if(!str_contains($html,$t))throw new RuntimeException('runtime panel lacks '.$t);
if(str_contains($html,'value="plugin_deactivate"')||str_contains($html,'name="current_password"')||preg_match('/value="plugin_toggle"[^>]*disabled/',$html))throw new RuntimeException('runtime panel not simplified');
// 15 minuti senza attività: la sezione si richiude.
$_SESSION['plugin_mgmt_seen']=time()-TWC_PLUGIN_SESSION_IDLE-1;
if(twcPluginSessionOpen())throw new RuntimeException('idle session still open');
ob_start();require __DIR__.'/../backend/dashboard-view.php';$html=ob_get_clean();
if(!str_contains($html,'Entra nella gestione plugin')||str_contains($html,'value="plugin_toggle"'))throw new RuntimeException('expired session not closed');
twcPluginSessionTouch();if(!twcPluginSessionOpen(time()+TWC_PLUGIN_SESSION_IDLE-1)||twcPluginSessionOpen(time()+TWC_PLUGIN_SESSION_IDLE))throw new RuntimeException('idle window');
twcPluginSessionClose();if(twcPluginSessionOpen())throw new RuntimeException('close');
$_GET['section']='p-tps-hello-saluti';ob_start();require __DIR__.'/../backend/dashboard-view.php';$html=ob_get_clean();
if(!str_contains($html,'Saluti salvati: 0'))throw new RuntimeException('plugin section not rendered');
unset($_GET['section']);
foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($rtCore,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $f)$f->isDir()?rmdir($f->getPathname()):unlink($f->getPathname());rmdir($rtCore);
foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($rtPriv,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $f)$f->isDir()?rmdir($f->getPathname()):unlink($f->getPathname());rmdir($rtPriv);
if(backendSectionPermission('plugins')!=='plugins.manage'||backendActionPermission('plugin_install')!=='plugins.manage'||roleAllows('operational_admin','plugins.manage'))throw new RuntimeException('privileges');
echo "Technical plugin dashboard and role gate passed\n";
