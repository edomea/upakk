<?php
declare(strict_types=1);
// Anagrafica da GitHub senza database: i file del repository passano, ogni violazione del contratto viene rifiutata
// con un messaggio per file e campo (docs/tps/PUBBLICAZIONI.md).
require __DIR__.'/../backend/catalog/catalog-files.php';
function check(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
$cats=catalogDefaultCategories();
check(isset($cats['legumi'],$cats['conserve']),'categorie predefinite e del sito');
$set=catalogFilesLoad(__DIR__.'/../catalog',$cats);
check(count($set['products'])>=40&&count($set['boxes'])>=13,'i file del repository sono validi');
check($set['products']['nduja-affumicata-180']['family_ref']==='nduja'&&$set['boxes']['fileja-alla-nduja']['page_ref']==='fileja-alla-nduja','collegamenti dai file');
// Istantanea: stessa forma dello shop, prodotti e box di prova marcati, esclusi in produzione
$snap=catalogFilesSnapshot(__DIR__.'/../catalog',shopCatalog(),'staging');
check(count($snap['recipes'])===count($set['boxes'])&&$snap['products'][0]['managed']==='repo'&&!empty($snap['products'][0]['demo']),'istantanea dello staging');
check(!str_contains(json_encode($snap),'supplier')&&!str_contains(json_encode($snap),'cost_cents'),'nessun dato riservato nell\'istantanea');
check(catalogFilesForEnv($set,'production')['products']===[],'in produzione niente dati di prova');
foreach($snap['recipes'] as $r){$q=shopQuote($snap,[['type'=>'recipe','id'=>$r['id'],'qty'=>1]],'IT','staging');check($q['ok']===true,'il box '.$r['id'].' entra in un pacco');}
// Violazioni: una cartella temporanea per caso, errore atteso sul file giusto
$base=json_decode((string)file_get_contents(__DIR__.'/../catalog/products/nduja-200.json'),true);
$box=json_decode((string)file_get_contents(__DIR__.'/../catalog/boxes/fileja-alla-nduja.json'),true);
function bad(array $products,array $boxes,string $needle,string $why):void{
 $d=sys_get_temp_dir().'/cat-'.bin2hex(random_bytes(4));mkdir("$d/products",0700,true);mkdir("$d/boxes");
 foreach($products as $name=>$p)file_put_contents("$d/products/$name.json",is_string($p)?$p:json_encode($p,JSON_UNESCAPED_UNICODE));
 foreach($boxes as $name=>$b)file_put_contents("$d/boxes/$name.json",json_encode($b,JSON_UNESCAPED_UNICODE));
 try{catalogFilesLoad($d,catalogDefaultCategories());}catch(CatalogFileError $e){$all=json_encode($e->errors,JSON_UNESCAPED_UNICODE);check(str_contains($all,$needle),$why.' → '.$all);return;}
 throw new RuntimeException('atteso errore: '.$why);
}
$ok=['nduja-200'=>$base];
bad(['nduja-200'=>['supplier'=>'Ditta']+$base],[],'dato riservato','fornitore nel repository');
bad(['nduja-200'=>['colore'=>'rosso']+$base],[],'campo sconosciuto','campo fuori contratto');
bad(['nduja-200'=>['contract'=>2]+$base],[],'contract','versione del contratto');
bad(['altro-nome'=>$base],[],'nome del file','id diverso dal nome del file');
bad(['nduja-200'=>'{non json'],[],'JSON non valido','JSON rotto');
bad(['nduja-200'=>['ean'=>'8001234567897']+$base],[],'codici interni','EAN reale nei dati di prova');
bad(['nduja-200'=>['price'=>['cents'=>690,'confirmed'=>true]]+$base],[],'prezzo confermato','prezzo confermato su un prodotto di prova');
bad(['nduja-200'=>['category'=>'inesistente']+$base],[],'category_id','categoria sconosciuta');
bad(['nduja-200'=>['nutrition'=>['fat'=>5]]+$base],[],'nutrizionale','nutrizione incompleta per un prodotto attivo');
bad(['nduja-200'=>['allergens'=>['glutine'],'allergens_none'=>true]+$base],[],'allergens','allergeni contraddittori');
bad(['nduja-200'=>['texts'=>['de'=>['name'=>'x']]+$base['texts']]+$base],[],'lingua non prevista','lingua non prevista');
bad(['nduja-200'=>['texts'=>['it'=>['name'=>"'Nduja",'colore'=>'x']]]+$base],[],'testo non previsto','testo fuori contratto');
bad(['nduja-200'=>['images'=>['nduja-200-1.jpg']]+$base],[],'non trovato','foto mancante');
bad(['nduja-200'=>['family'=>'Nduja!']+$base],[],'family_ref','famiglia non valida');
$b=$box;$b['bom'][]=['sku'=>'inesistente','qty'=>1];
bad($ok,['fileja-alla-nduja'=>$b],'non trovato','prodotto della distinta inesistente');
$b=$box;unset($b['demo']);$b['bom']=[['sku'=>'nduja-200','qty'=>1]];
bad($ok,['fileja-alla-nduja'=>$b],'prodotto di prova','box reale con prodotti di prova');
echo "catalog files OK\n";
