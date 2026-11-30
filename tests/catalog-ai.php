<?php
declare(strict_types=1);
// Assistente AI dell'anagrafica, con risposte simulate (nessuna chiamata reale): Open Food Facts, ricerca + proposta,
// pause_turn, richiesta forzata della proposta, conversione nel modulo, traduzioni, chiave e limiti.
require __DIR__.'/../backend/catalog/catalog-ai.php';
function check(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
function invalid(callable $f,string $field,string $why):void{try{$f();}catch(CatalogInvalid $e){check(isset($e->errors[$field]),$why.' → '.json_encode($e->errors,JSON_UNESCAPED_UNICODE));return;}throw new RuntimeException('expected invalid: '.$why);}
$cats=['salumi'=>['id'=>'salumi','names'=>['it'=>'Salumi']],'casa'=>['id'=>'casa','names'=>['it'=>'Casa e artigianato']]];
$proposal=['trovato'=>true,'affidabilita'=>'alta','ean'=>'8001234567897','brand'=>'Esempio','producer'=>'Salumificio Esempio','producer_address'=>'Via Roma 1, Spilinga (VV)','origin'=>'Italia',
 'kind'=>'food','category_id'=>'salumi','pack'=>'sottovuoto','net_amount'=>200,'net_unit'=>'g','size_mm'=>null,'gross_g'=>null,'fragile'=>false,'heat_sensitive'=>true,'date_type'=>'tmc','shelf_life_days'=>180,
 'allergens'=>['latte','inventato'],'traces'=>[],'allergens_none'=>true,'nutrition'=>['energy_kj'=>1950,'energy_kcal'=>470,'fat'=>45,'saturates'=>16.5,'carbs'=>2,'sugars'=>1,'protein'=>14,'salt'=>3.2,'bogus'=>9],
 'compliance'=>[],'texts'=>['it'=>['name'=>"'Nduja di Spilinga",'format'=>'sottovuoto da 200 g','ingredients'=>'Carne di suino, peperoncino, sale, *latte* in polvere.'],'en'=>['name'=>"'Nduja"],'pl'=>['name'=>"'Nduja"],'es'=>['name'=>"'Nduja"],'fr'=>['name'=>"'Nduja"]],
 'fonti'=>[['url'=>'https://produttore.example/nduja','titolo'=>'Scheda produttore'],['url'=>'javascript:alert(1)','titolo'=>'x']],'da_verificare'=>['Misure della confezione','Peso lordo']];
// Simulatore HTTP: Open Food Facts + API con pause_turn, poi la proposta
$calls=[];
$http=function(string $m,string $url,array $h,?string $body,int $t)use(&$calls,$proposal){
 $calls[]=['url'=>$url,'body'=>$body?json_decode($body,true):null,'headers'=>$h];
 if(str_contains($url,'openfoodfacts'))return [200,json_encode(['status'=>1,'product'=>['product_name_it'=>"'Nduja",'brands'=>'Esempio','quantity'=>'200 g','ingredients_text_it'=>'suino, peperoncino','nutriments'=>['energy-kj_100g'=>1950,'salt_100g'=>3.2]]])];
 $n=count(array_filter($calls,fn($c)=>str_contains($c['url'],'anthropic')));
 if($n===1)return [200,json_encode(['stop_reason'=>'pause_turn','content'=>[['type'=>'server_tool_use','id'=>'srvtoolu_1','name'=>'web_search','input'=>['query'=>'nduja']],['type'=>'web_search_tool_result','tool_use_id'=>'srvtoolu_1','content'=>[['type'=>'web_search_result','url'=>'https://shop.example/nduja','title'=>'Shop','encrypted_content'=>'x']]]]])];
 return [200,json_encode(['stop_reason'=>'tool_use','content'=>[['type'=>'text','text'=>'Trovato.','citations'=>[['type'=>'web_search_result_location','url'=>'https://produttore.example/nduja','title'=>'Produttore','cited_text'=>'...']]],['type'=>'tool_use','id'=>'toolu_1','name'=>'proposta_prodotto','input'=>$proposal]],'usage'=>['server_tool_use'=>['web_search_requests'=>2]]])];
};
$res=catalogAiLookup('sk-ant-test-0123456789abcdefghij','8001234567897','',$cats,['nduja-di-spilinga-200g'=>true],$http);
$api=array_values(array_filter($calls,fn($c)=>str_contains($c['url'],'anthropic')));
check(str_contains($calls[0]['url'],'openfoodfacts.org/api/v2/product/8001234567897'),'Open Food Facts interrogato per il codice a barre');
check(count($api)===2&&$api[1]['body']['messages'][1]['role']==='assistant','pause_turn: si rimanda il turno in pausa');
check(str_contains($api[0]['body']['messages'][0]['content'],'Open Food Facts')&&$api[0]['body']['model']===CATALOG_AI_MODEL,'dati Open Food Facts passati a Claude');
check(in_array('anthropic-version: 2023-06-01',$api[0]['headers'],true)&&$api[0]['body']['tools'][0]['type']==='web_search_20250305','intestazioni e ricerca web');
$in=$res['input'];
check($in['status']==='draft'&&$in['price']===''&&$in['cost']===''&&$in['supplier']==='','mai attivo, mai prezzi o costi dall\'AI');
check($in['id']==='nduja-di-spilinga-200g-2','codice suggerito senza duplicati: '.$in['id']);
check($in['allergens']===['latte']&&$in['allergens_none']==='','allergeni filtrati; "nessuno" ignorato se ce ne sono');
check(!isset($in['nutrition']['bogus'])&&$in['nutrition']['saturates']==='16.5','nutrizione filtrata');
check($in['size_l']===''&&$in['gross_g']==='','misure e peso non inventati');
check($in['heat_sensitive']==='1'&&$in['ean']==='8001234567897'&&$in['category_id']==='salumi','campi mappati');
check($res['meta']['confidence']==='alta'&&$res['meta']['off']===true&&$res['meta']['verify']===['Misure della confezione','Peso lordo'],'meta');
$urls=array_column($res['meta']['sources'],'url');
check($urls[0]==='https://world.openfoodfacts.org/product/8001234567897'&&in_array('https://shop.example/nduja',$urls,true)&&in_array('https://produttore.example/nduja',$urls,true)&&!in_array('javascript:alert(1)',$urls,true),'fonti: '.json_encode($urls));
// La proposta passa la validazione del modulo come bozza
$p=catalogProductInput($in,array_fill_keys(array_keys($cats),true),true);
check($p['status']==='draft'&&$p['texts']['pl']['name']==="'Nduja",'proposta salvabile come bozza');
// Senza proposta: seconda chiamata con lo strumento forzato e senza ricerca web
$calls=[];
$http2=function(string $m,string $url,array $h,?string $body,int $t)use(&$calls,$proposal){
 $calls[]=json_decode((string)$body,true);
 if(count($calls)===1)return [200,json_encode(['stop_reason'=>'end_turn','content'=>[['type'=>'text','text'=>'Ecco cosa ho trovato']]])];
 $proposal['category_id']='vini';$proposal['ean']='123';$proposal['trovato']=false;$proposal['affidabilita']='bassa';
 return [200,json_encode(['stop_reason'=>'tool_use','content'=>[['type'=>'tool_use','id'=>'t','name'=>'proposta_prodotto','input'=>$proposal]]])];
};
$res=catalogAiLookup('sk-ant-test-0123456789abcdefghij',"'Nduja calabrese piccante",'versione in busta',$cats,[],$http2);
check(count($calls)===2&&$calls[1]['tool_choice']===['type'=>'tool','name'=>'proposta_prodotto']&&count($calls[1]['tools'])===1,'proposta richiesta in modo esplicito');
check(str_contains($calls[0]['messages'][0]['content'],'versione in busta'),'indicazioni dell\'operatore');
check($res['input']['category_id']===''&&$res['meta']['found']===false&&$res['input']['ean']==='','categoria inesistente scartata; nessun EAN inventato');
// Errori dell'API
invalid(fn()=>catalogAiLookup('k','ab','',$cats,[],$http),'ai_query','ricerca troppo corta');
$fail=fn()=>[529,json_encode(['type'=>'error','error'=>['type'=>'overloaded_error']])];
try{catalogAiLookup('k','prodotto qualsiasi','',$cats,[],$fail);throw new RuntimeException('expected unavailable');}catch(CatalogAiUnavailable $e){check(str_contains($e->getMessage(),'overloaded'),'errore API');}
// Traduzioni
$sent=null;
$tr=catalogAiTranslate('k',['name'=>'Frese integrali','ingredients'=>'Farina di *grano*','format'=>''],['en','pl','it'],false,function($m,$u,$h,$b,$t)use(&$sent){$sent=json_decode($b,true);
 return [200,json_encode(['content'=>[['type'=>'tool_use','name'=>'traduzioni','input'=>['en'=>['name'=>'Wholemeal frese','ingredients'=>'*Wheat* flour'],'pl'=>['name'=>'Frese pełnoziarniste','ingredients'=>'Mąka *pszenna*']]]]])];});
check(array_keys($sent['tool_choice'])===['type','name']&&!str_contains(json_encode($sent['messages']),'"format"'),'solo campi italiani presenti, solo lingue straniere');
check($tr['pl']['ingredients']==='Mąka *pszenna*'&&!isset($tr['it']),'traduzioni');
check(catalogAiTranslate('k',[],['en'])===[],'niente da tradurre');
// Chiave privata: formato e permessi
$d=sys_get_temp_dir().'/twc-ai-'.bin2hex(random_bytes(4));mkdir($d,0700);
check(catalogAiKey($d)===null,'chiave assente');
file_put_contents($d.'/anthropic.key',"sk-ant-api03-abcdefghijklmnopqrstuvwxyz0123\n");chmod($d.'/anthropic.key',0644);check(catalogAiKey($d)===null,'chiave leggibile da altri: rifiutata');
chmod($d.'/anthropic.key',0600);check(catalogAiKey($d)==='sk-ant-api03-abcdefghijklmnopqrstuvwxyz0123','chiave valida');
// Limite d'uso per utente
for($i=0;$i<3;$i++)catalogAiRateLimit($d,'antonio',3);
invalid(fn()=>catalogAiRateLimit($d,'antonio',3),'ai','limite orario');catalogAiRateLimit($d,'altro',3);
unlink($d.'/anthropic.key');unlink($d.'/catalog/ai-rate.json');rmdir($d.'/catalog');rmdir($d);
check(catalogAiSlug('Caciocavallo Silano DOP',1,'pz',[])==='caciocavallo-silano-dop-1pz','codice dal nome');
echo "catalog ai OK\n";
