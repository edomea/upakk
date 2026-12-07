<?php
declare(strict_types=1);
// Anagrafica prodotti su MySQL: schema, categorie predefinite, prodotti, lotti e movimenti, ricette con versione distinta, pubblicazione.
require __DIR__.'/../backend/catalog/catalog-core.php';
function check(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
function invalid(callable $f,string $field,string $why):void{try{$f();}catch(CatalogInvalid $e){check(isset($e->errors[$field]),$why.' → '.json_encode($e->errors,JSON_UNESCAPED_UNICODE));return;}throw new RuntimeException('expected invalid: '.$why);}
$pdo=new PDO('mysql:host=127.0.0.1;port=3306;dbname=twc_ci;charset=utf8mb4','twc_ci','ci-only-password',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
foreach(['twc_cat_recipe_lines','twc_cat_recipes','twc_cat_lot_moves','twc_cat_lots','twc_cat_products','twc_cat_categories'] as $t)$pdo->exec("DROP TABLE IF EXISTS $t");
catalogSchema($pdo);catalogSchema($pdo);
$cats=catalogCategories($pdo);
check(isset($cats['conserve'],$cats['casa'])&&$cats['conserve']['names']['pl']==='Przetwory','categorie predefinite');
catalogCategorySave($pdo,['id'=>'conserve','sort'=>'5','name'=>['it'=>'Conserve e sughi','en'=>'Preserves']]);
check(catalogCategories($pdo)['conserve']['names']['it']==='Conserve e sughi','categoria aggiornata');
invalid(fn()=>catalogCategorySave($pdo,['id'=>'x','name'=>['it'=>'X']]),'id','codice categoria corto');
$catIds=array_fill_keys(array_keys(catalogCategories($pdo)),true);
$in=['id'=>'nduja-200','status'=>'draft','kind'=>'food','category_id'=>'conserve','pack'=>'sottovuoto','producer'=>'Salumificio Esempio','producer_address'=>'Via Roma 1','net_amount'=>'200','size_l'=>'140','size_w'=>'90','size_h'=>'50','gross_g'=>'230','price'=>'6,90','cost'=>'3,17','supplier'=>'Fornitore Riservato','allergens_none'=>'1','min_residual_days'=>'270','sold_single'=>'1',
 'nutrition'=>['energy_kj'=>'1950','energy_kcal'=>'470','fat'=>'45','saturates'=>'16','carbs'=>'2','sugars'=>'1','protein'=>'14','salt'=>'3'],'t'=>['it'=>['name'=>"'Nduja",'ingredients'=>'Suino, peperoncino, sale.']]];
$p=catalogProductInput($in,$catIds,true);catalogProductSave($pdo,$p,[],'tester',true);
invalid(fn()=>catalogProductSave($pdo,$p,[],'tester',true),'id','codice duplicato');
$in['status']='active';$in['family_ref']='nduja';$in['x']=['provincia'=>'VV','piccante'=>'3','presidio'=>'1','nota_redazione'=>'riservata'];$in['alias']=['it'=>"'nduja calabrese, nduja calabrese",'en'=>''];$in['t']['it']['variant']='classica';$p=catalogProductInput($in,$catIds,false);catalogProductSave($pdo,$p,['nduja-200-0123456789ab.jpg'],'tester',false);
$got=catalogProduct($pdo,'nduja-200');
check($got['status']==='active'&&$got['version']===2&&$got['price_cents']===690&&$got['images']===['nduja-200-0123456789ab.jpg']&&$got['nutrition']['fat']===45,'prodotto salvato e riletto');
check(catalogCompleteness($got)['blocking']===[],'prodotto completo dal database');
check($got['family_ref']==='nduja'&&$got['extra']===['provincia'=>'VV','piccante'=>3,'presidio'=>true,'nota_redazione'=>'riservata']&&$got['alias']===['it'=>["'nduja calabrese",'nduja calabrese']]&&$got['texts']['it']['variant']==='classica','correlazioni salvate e rilette');
invalid(fn()=>catalogProductInput(['family_ref'=>'Nduja Calabra!']+$in,$catIds,false),'family_ref','famiglia non valida');
invalid(fn()=>catalogProductInput(['x'=>['piccante'=>'9']]+$in,$catIds,false),'x_piccante','campo del sito fuori intervallo');
invalid(fn()=>catalogProductInput(['x'=>['provincia'=>'MI']]+$in,$catIds,false),'x_provincia','campo del sito fuori elenco');
invalid(fn()=>catalogProductInput(['alias'=>['it'=>'<b>nduja</b>']]+$in,$catIds,false),'alias_it','nome nei testi non valido');
// Lotti, movimenti, FEFO e giacenza vendibile
$l1=catalogLotAdd($pdo,catalogLotInput(['lot_code'=>'A1','expiry'=>'2027-09-01','received_at'=>'2026-11-01','qty'=>'10','supplier_doc'=>'DDT 1'],$got,'2026-11-30')['data'],'mag');
$l2=catalogLotAdd($pdo,catalogLotInput(['lot_code'=>'B2','expiry'=>'2027-02-01','received_at'=>'2026-11-20','qty'=>'4'],$got,'2026-11-30')['data'],'mag');
invalid(fn()=>catalogLotAdd($pdo,catalogLotInput(['lot_code'=>'A1','expiry'=>'2027-09-01','qty'=>'1'],$got,'2026-11-30')['data'],'mag'),'lot_code','lotto duplicato');
check(array_column(catalogFefo(catalogLots($pdo,'nduja-200')),'lot_code')===['B2','A1'],'FEFO dal database');
check(catalogStockMap($pdo,'2026-11-30')['nduja-200']===14,'giacenza vendibile');
catalogLotUpdate($pdo,$l2,1,null,'Inventario','mag');catalogLotUpdate($pdo,$l1,null,'blocked','Richiamo del produttore','mag');
check(catalogStockMap($pdo,'2026-11-30')['nduja-200']===1,'rettifica e blocco');
invalid(fn()=>catalogLotUpdate($pdo,$l2,0,null,'  ','mag'),'reason','motivo obbligatorio');
$moves=catalogLotMoves($pdo,'nduja-200');
check(array_column($moves,'kind')===['blocked','rettifica','carico','carico']&&(int)$moves[1]['delta']===-3,'registro movimenti: '.json_encode(array_column($moves,'kind')));
// Ricette: la distinta modificata alza bom_version
$prods=catalogProducts($pdo);
$r=catalogRecipeInput(['id'=>'aperitivo','page_ref'=>'fileja-alla-nduja','status'=>'active','serves'=>'6','minutes'=>'10','price'=>'17,90','line'=>[['product'=>'nduja-200','qty'=>'1']],'t'=>['it'=>['name'=>'Aperitivo']]],$prods);
catalogRecipeSave($pdo,$r,'tester',true);catalogRecipeSave($pdo,$r,'tester',false);
check(catalogRecipes($pdo)['aperitivo']['bom_version']===1,'stessa distinta: versione invariata');
$r['lines']=['nduja-200'=>2];catalogRecipeSave($pdo,$r,'tester',false);
$rr=catalogRecipes($pdo)['aperitivo'];check($rr['bom_version']===2&&$rr['lines']===['nduja-200'=>2]&&$rr['version']===3&&$rr['page_ref']==='fileja-alla-nduja','distinta cambiata: nuova versione');
// Pubblicazione: file privato 0600, nessun dato riservato, valido per lo shop
$dir=sys_get_temp_dir().'/twc-cat-'.bin2hex(random_bytes(4));mkdir($dir,0700);
$res=catalogPublish($pdo,$dir,shopCatalog(),'tester');
$file=$dir.'/catalog/published.json';
check($res['products']===1&&$res['recipes']===1&&(fileperms($file)&0777)===0600,'pubblicazione');
$raw=(string)file_get_contents($file);check(!str_contains($raw,'Fornitore Riservato')&&!str_contains($raw,'317'),'nessun dato riservato pubblicato');
$c=shopCatalogFor($dir);check($c['source']==='anagrafica'&&$c['version']===$res['version'],'lo shop usa l\'anagrafica');
check($c['products'][0]['family']==='nduja'&&$c['products'][0]['alias']['it'][0]==="'nduja calabrese"&&$c['recipes'][0]['page']==='fileja-alla-nduja','correlazioni nell\'istantanea per lo shop');
check($c['products'][0]['extra']===['provincia'=>'VV','piccante'=>3,'presidio'=>true]&&!str_contains($raw,'riservata'),'campi del sito: solo quelli pubblici');
check(catalogPublish($pdo,$dir,shopCatalog(),'tester')['version']===$res['version']+1,'versione crescente');
$pdo->exec("UPDATE twc_cat_products SET status='draft'");
invalid(fn()=>catalogPublish($pdo,$dir,shopCatalog(),'tester'),'publish','niente da pubblicare');
catalogUnpublish($dir);check(shopCatalogFor($dir)['version']===shopCatalog()['version'],'ritiro della pubblicazione');
@unlink($dir.'/catalog/published.log');@rmdir($dir.'/catalog/media');rmdir($dir.'/catalog');rmdir($dir);
foreach(['twc_cat_recipe_lines','twc_cat_recipes','twc_cat_lot_moves','twc_cat_lots','twc_cat_products','twc_cat_categories'] as $t)$pdo->exec("DROP TABLE $t");
echo "catalog mysql OK\n";
