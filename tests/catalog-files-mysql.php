<?php
declare(strict_types=1);
// Anagrafica da GitHub su MySQL: caricamento dei file, idempotenza, conflitti con l'editor, archiviazione, lotti di prova, pubblicazione.
require __DIR__.'/../backend/catalog/catalog-files.php';
function check(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
$pdo=new PDO('mysql:host=127.0.0.1;port=3306;dbname=twc_ci;charset=utf8mb4','twc_ci','ci-only-password',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
foreach(['twc_cat_recipe_lines','twc_cat_recipes','twc_cat_lot_moves','twc_cat_lots','twc_cat_products','twc_cat_categories'] as $t)$pdo->exec("DROP TABLE IF EXISTS $t");
catalogSchema($pdo);
check(isset(catalogCategories($pdo)['legumi'],catalogCategories($pdo)['pasta']),'categorie del sito e predefinite');
$priv=sys_get_temp_dir().'/twc-catf-'.bin2hex(random_bytes(4));mkdir($priv,0700);
// copia di lavoro dei file del repository
$dir=sys_get_temp_dir().'/twc-catf-src-'.bin2hex(random_bytes(4));
foreach(['products','boxes'] as $s){mkdir("$dir/$s",0700,true);foreach(glob(__DIR__."/../catalog/$s/*.json") as $f)copy($f,"$dir/$s/".basename($f));}
$n=count(glob("$dir/products/*.json"));$nb=count(glob("$dir/boxes/*.json"));
// Produzione: i dati di prova non entrano
$r=catalogFilesImport($pdo,$dir,$priv,'production','2026-12-07');
check($r['created']===[]&&catalogProducts($pdo)===[],'produzione: nessun dato di prova importato');
// Staging: tutto creato, lotti di prova per i prodotti a lotti
$r=catalogFilesImport($pdo,$dir,$priv,'staging','2026-12-07');
check(count($r['created'])===$n+$nb&&$r['conflicts']===[],'staging: creati '.count($r['created']));
check(in_array('nduja-200',$r['demo_lots'],true)&&catalogSellable(catalogLots($pdo,'nduja-200'),'2026-12-07')===50,'lotto di prova per la nduja');
$p=catalogProduct($pdo,'nduja-affumicata-180');
check($p['updated_by']==='github'&&$p['family_ref']==='nduja'&&$p['extra']['piccante']===3&&$p['texts']['pl']['variant']==='wędzona','prodotto caricato con collegamenti e campi del sito');
// Idempotente: nessuna nuova versione e nessun nuovo lotto
$v=$p['version'];
$r=catalogFilesImport($pdo,$dir,$priv,'staging','2026-12-07');
check($r['created']===[]&&$r['updated']===[]&&$r['same']===$n+$nb&&$r['demo_lots']===[],'secondo caricamento invariato: '.json_encode($r));
check(catalogProduct($pdo,'nduja-affumicata-180')['version']===$v,'versione invariata');
// Dati riservati scritti nell'editor: restano
$pdo->prepare("UPDATE twc_cat_products SET supplier='Fornitore Riservato',cost_cents=317 WHERE id='nduja-200'")->execute();
$f=json_decode((string)file_get_contents("$dir/products/nduja-200.json"),true);$f['price']['cents']=720;file_put_contents("$dir/products/nduja-200.json",json_encode($f,JSON_UNESCAPED_UNICODE));
$r=catalogFilesImport($pdo,$dir,$priv,'staging','2026-12-07');
$q=catalogProduct($pdo,'nduja-200');
check($r['updated']===['nduja-200']&&$q['price_cents']===720&&$q['supplier']==='Fornitore Riservato'&&$q['cost_cents']===317,'aggiornato dal file, fornitore e costo conservati');
// Modifica d'emergenza nell'editor: non sovrascritta, segnalata
$e=catalogProduct($pdo,'origano-sila');$e['price_cents']=399;catalogProductSave($pdo,$e,$e['images'],'mario',false);
$r=catalogFilesImport($pdo,$dir,$priv,'staging','2026-12-07');
check($r['conflicts']===['origano-sila']&&catalogProduct($pdo,'origano-sila')['price_cents']===399,'conflitto segnalato, modifica dell\'editor conservata');
$r=catalogFilesImport($pdo,$dir,$priv,'staging','2026-12-07',true);
check(in_array('origano-sila',$r['updated'],true)&&catalogProduct($pdo,'origano-sila')['price_cents']===350&&catalogProduct($pdo,'origano-sila')['updated_by']==='github','--force riporta il file');
// Scheda scritta solo nell'editor: mai toccata né archiviata
$own=$e;$own['id']='prodotto-editor';$own['price_cents']=500;catalogProductSave($pdo,$own,[],'mario',true);
// Tolto dal repository: archiviato (insieme ai box che lo usano restano in archivio, non cancellati)
unlink("$dir/boxes/aperitivo-nduja-taralli.json");unlink("$dir/products/tote-upakk.json");
$r=catalogFilesImport($pdo,$dir,$priv,'staging','2026-12-07');
check(in_array('tote-upakk',$r['archived'],true)&&in_array('aperitivo-nduja-taralli',$r['archived'],true)&&catalogProduct($pdo,'tote-upakk')['status']==='archived','tolto dal repository: archiviato');
check(catalogProduct($pdo,'prodotto-editor')['status']==='active','scheda dell\'editor intatta');
// Pubblicazione: provenienza dichiarata, nessun dato riservato
$pub=catalogPublish($pdo,$priv,shopCatalog(),'github');
$c=shopCatalogFor($priv);
$by=array_column($c['products'],'managed','id');
check($by['nduja-200']==='repo'&&$by['prodotto-editor']==='editor'&&!isset($by['tote-upakk']),'provenienza nell\'istantanea');
check(!str_contains((string)file_get_contents($priv.'/catalog/published.json'),'Fornitore Riservato'),'nessun dato riservato pubblicato');
$q=shopQuote($c,[['type'=>'recipe','id'=>'fileja-alla-nduja','qty'=>1]],'IT','staging',catalogStockMap($pdo,'2026-12-07'));
check($q['ok']===true,'il box della ricetta va nel carrello con le giacenze di prova: '.json_encode($q['reasons']??null));
foreach(['twc_cat_recipe_lines','twc_cat_recipes','twc_cat_lot_moves','twc_cat_lots','twc_cat_products','twc_cat_categories'] as $t)$pdo->exec("DROP TABLE $t");
echo "catalog files mysql OK\n";
