<?php
declare(strict_types=1);
// Anagrafica prodotti: validazione del modulo, completezza per la vendita, lotti/FEFO, ricette, istantanea per lo shop.
require __DIR__.'/../backend/catalog/catalog-core.php';
function check(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
function invalid(callable $f,string $field,string $why):void{try{$f();}catch(CatalogInvalid $e){check(isset($e->errors[$field]),$why.' → '.json_encode($e->errors,JSON_UNESCAPED_UNICODE));return;}throw new RuntimeException('expected invalid: '.$why);}
$cats=['conserve'=>true,'casa'=>true];
$food=['id'=>'nduja-200','ean'=>'8001234567897','status'=>'active','kind'=>'food','category_id'=>'conserve','pack'=>'sottovuoto','producer'=>'Salumificio Esempio','producer_address'=>'Via Roma 1, Spilinga (VV)',
 'net_amount'=>'200','net_unit'=>'g','size_l'=>'140','size_w'=>'90','size_h'=>'50','gross_g'=>'230','price'=>'6,90','price_confirmed'=>'1','vat_rate'=>'10','cost'=>'3,17',
 'date_type'=>'tmc','min_residual_days'=>'270','sold_single'=>'1','allergens'=>[],'allergens_none'=>'1',
 'nutrition'=>['energy_kj'=>'1950','energy_kcal'=>'470','fat'=>'45','saturates'=>'16,5','carbs'=>'2','sugars'=>'1','protein'=>'14','salt'=>'3,2'],
 't'=>['it'=>['name'=>"'Nduja di Spilinga",'format'=>'sottovuoto da 200 g','ingredients'=>'Carne di suino, peperoncino (30%), sale.','storage'=>'Conservare in luogo fresco e asciutto.'],'en'=>['name'=>"'Nduja",'ingredients'=>'Pork, chilli, salt.'],'pl'=>['name'=>"'Nduja",'ingredients'=>'Wieprzowina, papryczka, sól.']]];
$p=catalogProductInput($food,$cats,true);
check($p['price_cents']===690&&$p['cost_cents']===317&&$p['nutrition']['saturates']===16.5&&$p['stock_mode']==='lots','normalizzazione prodotto');
check(catalogCompleteness($p+['images'=>['x.jpg']])['blocking']===[],'prodotto completo');
check(array_keys(catalogCompleteness($p+['images'=>[]])['warnings'])===['images'],'avviso foto: '.json_encode(catalogCompleteness($p+['images'=>[]])['warnings']));
// Attivo senza dati obbligatori dell'etichetta: bloccato
$x=$food;unset($x['t']['it']['ingredients']);invalid(fn()=>catalogProductInput($x,$cats,true),'active_ingredients','ingredienti obbligatori per attivare');
$x=$food;$x['allergens_none']='';invalid(fn()=>catalogProductInput($x,$cats,true),'active_allergens','allergeni dichiarati');
$x=$food;unset($x['nutrition']['salt']);invalid(fn()=>catalogProductInput($x,$cats,true),'active_nutrition','tabella nutrizionale');
$x=$food;$x['size_h']='';invalid(fn()=>catalogProductInput($x,$cats,true),'active_size','misure per il configuratore');
// In bozza gli stessi dati possono mancare
$x=$food;$x['status']='draft';unset($x['t']['it']['ingredients'],$x['nutrition']);$x['size_h']='';check(catalogProductInput($x,$cats,true)['status']==='draft','bozza incompleta ammessa');
// Errori di formato
foreach([['id','Nduja 200','id'],['ean','8001234567890','ean'],['category_id','vini','category_id'],['price','4,999','price_cents'],['size_l','0','size_l'],['gross_g','99999','gross_g']] as [$k,$v,$f]){$x=$food;$x[$k]=$v;invalid(fn()=>catalogProductInput($x,$cats,true),$f,"$k=$v");}
$x=$food;$x['allergens']=['latte'];invalid(fn()=>catalogProductInput($x,$cats,true),'allergens','allergeni e "nessun allergene" insieme');
$x=$food;$x['nutrition']['saturates']='50';invalid(fn()=>catalogProductInput($x,$cats,true),'nutrition_saturates','saturi > grassi');
$x=$food;$x['allergens']=['latte','inventato'];$x['allergens_none']='';check(catalogProductInput($x,$cats,true)['allergens']===['latte'],'codici allergeni filtrati');
$x=$food;unset($x['t']['it']['name']);invalid(fn()=>catalogProductInput($x,$cats,true),'t_it_name','nome italiano obbligatorio');
check(catalogGtinValid('8001234567897')&&catalogGtinValid('4006381333931')&&catalogGtinValid('96385074')&&!catalogGtinValid('8001234567890'),'EAN');
check(catalogCents('4,5')===450&&catalogCents('12')===1200&&catalogCents('')===null&&catalogCents('abc')===PHP_INT_MIN,'importi');
// Non alimentare: niente etichetta alimentare, giacenza libera di default
$nf=['id'=>'tagliere-ulivo','status'=>'active','kind'=>'nonfood','category_id'=>'casa','pack'=>'carta','producer'=>'Bottega Esempio','net_amount'=>'1','net_unit'=>'pz','size_l'=>'300','size_w'=>'150','size_h'=>'20','gross_g'=>'450','price'=>'29','sold_single'=>'1','allergens'=>['latte'],'nutrition'=>['fat'=>'1'],'t'=>['it'=>['name'=>"Tagliere d'ulivo",'materials'=>'Legno di ulivo']]];
$q=catalogProductInput($nf,$cats,true);
check($q['stock_mode']==='free'&&$q['date_type']==='none'&&$q['allergens']===[]&&$q['nutrition']===[],'non alimentare');
// Spazio nel pacco con i parametri dello shop
$shop=shopCatalog();$fit=catalogFitInfo($p,$shop);
check($fit['ml']===630&&$fit['box']==='regular'&&$fit['per_xl']>100,'ingombro: '.json_encode($fit));
// Lotti: scadenza obbligatoria per gli alimentari, vita residua, FEFO, vendibilità
$lot=catalogLotInput(['lot_code'=>'L2611A','expiry'=>'2027-03-01','received_at'=>'2026-11-30','qty'=>'24','supplier_doc'=>'DDT 15'],$p+['id'=>'nduja-200'],'2026-11-30');
check($lot['data']['qty']===24&&count($lot['warnings'])===1,'lotto con vita residua sotto il minimo: '.json_encode($lot['warnings'],JSON_UNESCAPED_UNICODE));
invalid(fn()=>catalogLotInput(['lot_code'=>'L1','qty'=>'5'],$p,'2026-11-30'),'expiry','scadenza obbligatoria');
invalid(fn()=>catalogLotInput(['lot_code'=>'L1','qty'=>'5','expiry'=>'2026-11-01'],$p,'2026-11-30'),'expiry','scadenza nel passato');
invalid(fn()=>catalogLotInput(['lot_code'=>'L1','qty'=>'5','expiry'=>'2027-11-01','received_at'=>'2026-12-25'],$p,'2026-11-30'),'received_at','arrivo nel futuro');
invalid(fn()=>catalogLotInput(['lot_code'=>'<x>','qty'=>'5','expiry'=>'2027-11-01'],$p,'2026-11-30'),'lot_code','codice lotto');
check(catalogLotInput(['lot_code'=>'T1','qty'=>'3'],$q,'2026-11-30')['data']['expiry']===null,'non alimentare senza scadenza');
$lots=[['id'=>1,'status'=>'ok','qty_available'=>5,'expiry'=>'2027-06-01','received_at'=>'2026-10-01'],['id'=>2,'status'=>'ok','qty_available'=>3,'expiry'=>'2027-01-10','received_at'=>'2026-11-01'],
 ['id'=>3,'status'=>'blocked','qty_available'=>9,'expiry'=>'2026-12-31','received_at'=>'2026-09-01'],['id'=>4,'status'=>'ok','qty_available'=>0,'expiry'=>'2026-12-20','received_at'=>'2026-09-01'],
 ['id'=>5,'status'=>'ok','qty_available'=>4,'expiry'=>'2026-12-15','received_at'=>'2026-09-01']];
check(array_column(catalogFefo($lots),'id')===[5,2,1],'FEFO: prima ciò che scade prima, esclusi bloccati ed esauriti');
check(array_column(catalogPickOrder($lots,'2026-11-30'),'id')===[2,1],'prelievo: escluso il lotto non spedibile');
check(catalogSellable($lots,'2026-11-30')===8,'vendibili: escluso il lotto che scade entro 30 giorni');
// Ricette: distinta valida, prodotti attivi per attivarla
$prods=['nduja-200'=>['status'=>'active'],'tagliere-ulivo'=>['status'=>'draft']];
$r=catalogRecipeInput(['id'=>'aperitivo','status'=>'active','serves'=>'6','minutes'=>'10','price'=>'17,90','line'=>[['product'=>'nduja-200','qty'=>'2'],['product'=>'','qty'=>'1']],'t'=>['it'=>['name'=>'Aperitivo','procure'=>"qualcosa da bere"]]],$prods);
check($r['lines']===['nduja-200'=>2]&&$r['price_cents']===1790,'ricetta');
invalid(fn()=>catalogRecipeInput(['id'=>'aperitivo','status'=>'active','serves'=>'6','minutes'=>'10','price'=>'9','line'=>[['product'=>'tagliere-ulivo','qty'=>'1']],'t'=>['it'=>['name'=>'A']]],$prods),'active_tagliere-ulivo','ricetta attiva con prodotto in bozza');
invalid(fn()=>catalogRecipeInput(['id'=>'aperitivo','serves'=>'6','minutes'=>'10','line'=>[],'t'=>['it'=>['name'=>'A']]],$prods),'lines','ricetta vuota');
invalid(fn()=>catalogRecipeInput(['id'=>'aperitivo','serves'=>'6','minutes'=>'10','line'=>[['product'=>'nduja-200','qty'=>'1'],['product'=>'nduja-200','qty'=>'1']],'t'=>['it'=>['name'=>'A']]],$prods),'line_nduja-200','prodotto ripetuto');
// Istantanea: solo attivi, nessun dato riservato, valida per lo shop, preventivo funzionante
$all=['nduja-200'=>$p+['images'=>['nduja-200-0123456789ab.jpg']],'tagliere-ulivo'=>$q+['images'=>[]],'bozza-x'=>array_merge($q,['id'=>'bozza-x','status'=>'draft'])+['images'=>[]]];
$recipes=['aperitivo'=>$r+['bom_version'=>3,'images'=>[]],'ricetta-bozza'=>array_merge($r,['id'=>'ricetta-bozza','status'=>'draft'])+['bom_version'=>1,'images'=>[]],'ricetta-orfana'=>array_merge($r,['id'=>'ricetta-orfana','lines'=>['bozza-x'=>1]])+['bom_version'=>1,'images'=>[]]];
$snap=catalogSnapshot(['conserve'=>['id'=>'conserve','names'=>['it'=>'Conserve']],'casa'=>['id'=>'casa','names'=>['it'=>'Casa']],'vuota'=>['id'=>'vuota','names'=>['it'=>'Vuota']]],$all,$recipes,$shop,'2026-11-30T20:00:00+00:00',7);
$json=json_encode($snap,JSON_UNESCAPED_UNICODE);
check(count($snap['products'])===2&&array_column($snap['recipes'],'id')===['aperitivo'],'solo attivi e ricette con prodotti attivi');
check(array_column($snap['categories'],'id')===['conserve','casa'],'solo categorie usate');
foreach(['cost_cents','supplier','"notes"','317'] as $secret)check(!str_contains($json,$secret),'dato riservato nell\'istantanea: '.$secret);
$c2=shopCatalogValidate(json_decode($json,true));
$quote=shopQuote($c2,[['type'=>'recipe','id'=>'aperitivo','qty'=>1]],'IT','staging',['nduja-200'=>1]);
check(!$quote['ok']&&$quote['reasons'][0]['code']==='stock','giacenza dall\'anagrafica');
check(shopQuote($c2,[['type'=>'recipe','id'=>'aperitivo','qty'=>1]],'IT','staging',['nduja-200'=>10])['ok'],'preventivo con catalogo pubblicato');
check(catalogImageValidName('nduja-200-0123456789ab.jpg')&&!catalogImageValidName('../x-0123456789ab.jpg')&&!catalogImageValidName('nduja-200-0123456789ab.php'),'nomi foto');
// File pubblicato: lo shop lo usa al posto dei segnaposto, e torna ai segnaposto se il file è guasto
$tmp=sys_get_temp_dir().'/twc-cat-'.bin2hex(random_bytes(4));mkdir($tmp.'/catalog',0700,true);
check(shopCatalogFor($tmp)['version']===$shop['version'],'senza pubblicazione: segnaposto del repository');
file_put_contents($tmp.'/catalog/published.json',$json);check(shopCatalogFor($tmp)['source']==='anagrafica','catalogo pubblicato in uso');
file_put_contents($tmp.'/catalog/published.json','{"rotto":');check(shopCatalogFor($tmp)['version']===$shop['version'],'file guasto: si torna ai segnaposto');
catalogUnpublish($tmp);rmdir($tmp.'/catalog');rmdir($tmp);
echo "catalog OK\n";
