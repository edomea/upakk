<?php
declare(strict_types=1);
require __DIR__.'/../backend/commerce/commerce-core.php';
require __DIR__.'/../backend/commerce/shop-core.php';
function check(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
function throws(callable $f,string $why):void{try{$f();}catch(Throwable){return;}throw new RuntimeException('expected failure: '.$why);}
$pdo=new PDO('mysql:host=127.0.0.1;port=3306;dbname=twc_ci;charset=utf8mb4','twc_ci','ci-only-password',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
$pdo->exec('DROP TABLE IF EXISTS twc_shop_events');$pdo->exec('DROP TABLE IF EXISTS twc_shop_orders');
commerceSchema($pdo);commerceSchema($pdo);
$key=random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
$cat=commerceCatalog();$quote=commerceQuote($cat,'settimana-calabrese','staging');
$co=commerceValidateCheckout(['country'=>'PL','locker'=>'KRA01M Rynek','phone'=>'+48601000000','terms'=>'1'],$cat);
$id=commerceCreateOrder($pdo,$quote,$co,'staging',$key);
$raw=$pdo->query("SELECT * FROM twc_shop_orders WHERE id='$id'")->fetch(PDO::FETCH_ASSOC);
check($raw['status']==='created'&&(int)$raw['amount_cents']===10000,'created');
check(!str_contains($raw['locker_cipher'],'KRA01')&&!str_contains($raw['phone_cipher'],'601000'),'personal data encrypted at rest');
commerceAttachPayPal($pdo,$id,'PPORDER0001');
throws(fn()=>commerceAttachPayPal($pdo,$id,'PPORDER0002'),'attach twice');
throws(fn()=>commerceMarkPaid($pdo,'PPORDER0001','CAPTURE0001',9999,'EUR',[],$key),'amount mismatch');
throws(fn()=>commerceMarkPaid($pdo,'PPORDER0001','CAPTURE0001',10000,'USD',[],$key),'currency mismatch');
check(commerceMarkPaid($pdo,'PPORDER0001','CAPTURE0001',10000,'EUR',['email'=>'r@example.test','name'=>'Rosa'],$key)==='paid','paid');
check(commerceMarkPaid($pdo,'PPORDER0001','CAPTURE0001',10000,'EUR',[],$key)==='already','idempotent replay');
throws(fn()=>commerceMarkPaid($pdo,'PPORDER0001','CAPTURE9999',10000,'EUR',[],$key),'different capture');
throws(fn()=>commerceMarkPaid($pdo,'UNKNOWN0001','CAPTURE0001',10000,'EUR',[],$key),'unknown order');
check(!commerceSetStatus($pdo,'PPORDER0001',['created'],'cancelled'),'paid not cancellable');
check(commerceSetStatus($pdo,'PPORDER0001',['paid'],'refunded'),'refund');
check(commerceRecordEvent($pdo,'paypal','WH-1','PAYMENT.CAPTURE.COMPLETED',$id,'paid'),'event first');
check(!commerceRecordEvent($pdo,'paypal','WH-1','PAYMENT.CAPTURE.COMPLETED',$id,'paid'),'event replay');
$list=commerceOrderList($pdo,$key);check($list[0]['locker']==='KRA01M Rynek'&&$list[0]['payer_email']==='r@example.test'&&!isset($list[0]['phone_cipher']),'decrypted list');
check(commerceOrderList($pdo,random_bytes(32))[0]['locker']==='(non leggibile)','wrong key');
// UPAKK su misura: ordine con istantanea della composizione (nessun dato personale nell'istantanea)
$pdo->exec('DROP TABLE IF EXISTS twc_shop_order_compositions');shopCartSchema($pdo);shopCartSchema($pdo);
$shop=shopCatalog();$sq=shopQuote($shop,shopParseCart([['type'=>'recipe','id'=>'fileja-nduja','qty'=>1],['type'=>'product','id'=>'olio-evo-bio-500','qty'=>1]],$shop),'IT','staging');
check($sq['ok'],'cart quote ok');
$cid=commerceCreateOrder($pdo,['id'=>'upakk-'.$sq['box'],'name'=>shopOrderLabel($sq),'amount_cents'=>$sq['total_cents'],'currency'=>'EUR'],commerceValidateCheckout(['country'=>'IT','locker'=>'MI123 Via Roma','phone'=>'+393331234567','terms'=>'1'],$cat),'staging',$key);
shopSaveComposition($pdo,$cid,$sq,$shop);
$snap=$pdo->query("SELECT * FROM twc_shop_order_compositions WHERE order_id='$cid'")->fetch(PDO::FETCH_ASSOC);
$j=json_decode($snap['composition_json'],true);
check($j['total_cents']===$sq['total_cents']&&count($j['lines'])===2&&$snap['box']===$sq['box'],'composition snapshot');
check(!str_contains($snap['composition_json'],'3331234567')&&!str_contains($snap['composition_json'],'MI123'),'no personal data in snapshot');
throws(fn()=>shopSaveComposition($pdo,$cid,$sq,$shop),'snapshot immutable');
$pdo->exec('DROP TABLE twc_shop_order_compositions');
$pdo->exec('DROP TABLE twc_shop_events');$pdo->exec('DROP TABLE twc_shop_orders');
echo "Commerce MySQL order lifecycle checks passed\n";
