<?php
declare(strict_types=1);
require __DIR__.'/../backend/commerce/commerce-core.php';
require __DIR__.'/../backend/commerce/paypal-client.php';
function check(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
function throws(callable $f,string $why):void{try{$f();}catch(Throwable){return;}throw new RuntimeException('expected failure: '.$why);}
$cat=commerceCatalog();
check(count($cat['packs'])===4,'four packs');
check(commerceQuote($cat,'settimana-calabrese','production')['amount_cents']===10000,'confirmed price');
check(commerceQuote($cat,'aperitivo-amici','staging')['amount_cents']===7500,'staging provisional');
throws(fn()=>commerceQuote($cat,'aperitivo-amici','production'),'unconfirmed in production');
throws(fn()=>commerceQuote($cat,'inesistente','staging'),'unknown pack');
throws(fn()=>commerceQuote($cat,['settimana-calabrese'],'staging'),'array pack');
$ok=['country'=>'PL','locker'=>'  WAW01M   Marszałkowska ','phone'=>'+48 501 234 567','terms'=>'1'];
$v=commerceValidateCheckout($ok,$cat);check($v['locker']==='WAW01M Marszałkowska'&&$v['phone']==='+48501234567','normalized');
foreach([['country'=>'FR'],['country'=>'BE'],['locker'=>'<script>'],['locker'=>'ab'],['phone'=>'abc'],['terms'=>null],['phone'=>'+3247012345678901234']] as $bad)throws(fn()=>commerceValidateCheckout(array_merge($ok,$bad),$cat),json_encode($bad));
check(commerceFormatAmount(10000)==='100.00'&&commerceFormatAmount(7505)==='75.05','format');
check(commerceParseAmount('100.00')===10000&&commerceParseAmount('75.5')===7550&&commerceParseAmount('75')===7500,'parse');
check(commerceParseAmount('-1')===null&&commerceParseAmount('1e3')===null&&commerceParseAmount(100)===null,'parse rejects');
$tmp=tempnam(sys_get_temp_dir(),'cat');file_put_contents($tmp,json_encode(['currency'=>'EUR','ship_to'=>['BE'],'packs'=>[['id'=>'x-y','name'=>'n','price_cents'=>50,'price_confirmed'=>true,'purchasable'=>true,'size'=>'XL']]]));throws(fn()=>commerceCatalog($tmp),'price too low');unlink($tmp);

// PayPal client con trasporto finto
$calls=[];
$fake=function(string $m,string $u,array $h,string $b)use(&$calls){$calls[]=[$m,$u,$h,$b];
 if(str_ends_with($u,'/v1/oauth2/token'))return [200,json_encode(['access_token'=>'tok'])];
 if(str_ends_with($u,'/v2/checkout/orders'))return [201,json_encode(['id'=>'5O190127TN364715T','links'=>[['rel'=>'payer-action','href'=>'https://www.sandbox.paypal.com/checkoutnow?token=5O190127TN364715T']]])];
 if(str_ends_with($u,'/capture'))return [201,json_encode(['id'=>'5O190127TN364715T','status'=>'COMPLETED','payer'=>['email_address'=>'a@example.test','name'=>['given_name'=>'Rosa','surname'=>'Bianchi']],'purchase_units'=>[['payments'=>['captures'=>[['id'=>'3C679366HH908993F','status'=>'COMPLETED','amount'=>['value'=>'100.00','currency_code'=>'EUR']]]]]]])];
 if(str_ends_with($u,'/verify-webhook-signature'))return [200,json_encode(['verification_status'=>str_contains($b,'"forged"')?'FAILURE':'SUCCESS'])];
 return [404,'{}'];};
$cfg=['mode'=>'sandbox','client_id'=>str_repeat('A',40),'secret'=>str_repeat('s',40)];
throws(fn()=>PayPalClient::forEnvironment(['mode'=>'live']+$cfg,'staging',$fake),'live in staging');
throws(fn()=>PayPalClient::forEnvironment($cfg,'production',$fake),'sandbox in production');
$pp=PayPalClient::forEnvironment($cfg,'staging',$fake);
[$id,$url]=$pp->createOrder('abc123','UPAKK - Settimana',10000,'EUR','https://staging.upakk.com/r','https://staging.upakk.com/c','UPAKK');
check($id==='5O190127TN364715T','order id');
$create=$calls[1];check(str_starts_with($create[1],'https://api-m.sandbox.paypal.com/'),'sandbox api');
check(in_array('PayPal-Request-Id: create-abc123',$create[2],true),'idempotency header');
$body=json_decode($create[3],true);check($body['purchase_units'][0]['amount']==['currency_code'=>'EUR','value'=>'100.00'],'amount in payload');
check($body['purchase_units'][0]['custom_id']==='abc123'&&$body['intent']==='CAPTURE','payload');
check(count(array_filter($calls,fn($c)=>str_ends_with($c[1],'/token')))===1,'token cached');
check(!$pp->isApproveUrl('https://www.paypal.com/checkoutnow')&&!$pp->isApproveUrl('https://evil.example/x')&&!$pp->isApproveUrl('http://www.sandbox.paypal.com/x')&&!$pp->isApproveUrl('https://u@www.sandbox.paypal.com/x'),'approve host');
$cap=$pp->captureOrder('5O190127TN364715T');check($cap['capture_id']==='3C679366HH908993F'&&$cap['amount_cents']===10000&&$cap['payer']['name']==='Rosa Bianchi','capture');
throws(fn()=>$pp->captureOrder('../x'),'bad id');
throws(fn()=>PayPalClient::normalizeCapture(['status'=>'PENDING']),'pending capture');
$hdr=['PayPal-Auth-Algo'=>'SHA256withRSA','PayPal-Cert-Url'=>'https://api.paypal.com/cert','PayPal-Transmission-Id'=>'t','PayPal-Transmission-Sig'=>'s','PayPal-Transmission-Time'=>'2026-11-28T00:00:00Z'];
check($pp->verifyWebhook($hdr,'{"id":"WH-1"}','8PT597110X687430LKGECATA'),'webhook ok');
check(!$pp->verifyWebhook($hdr,'{"id":"forged"}','8PT597110X687430LKGECATA'),'webhook forged');
check(!$pp->verifyWebhook(array_slice($hdr,0,3,true),'{"id":"WH-1"}','8PT597110X687430LKGECATA'),'missing headers');
check(!$pp->verifyWebhook($hdr,'not json','8PT597110X687430LKGECATA'),'bad body');
// Lingue: solo quelle dichiarate, altrimenti italiano; percorsi di esito per lingua
check(commerceLocale('pl')['paypal']==='pl-PL'&&commerceLocale('pl')['thanks']==='/pl/zamowienie/dziekujemy/','locale pl');
check(commerceLocale('xx')['code']==='it'&&commerceLocale(null)['thanks']==='/ordine/grazie/','locale default');
check(commerceLocale(['en'])['code']==='it','locale non string');
foreach(['it','en','es','fr','pl'] as $l)check(isset(commerceLocales()['locales'][$l]),"locale $l");
check(in_array('PL',commerceCatalog(__DIR__.'/../backend/commerce/catalog.json')['ship_to'],true),'Polonia tra i paesi');
check(commerceValidateCheckout(['country'=>'PL','locker'=>'WAW01M','phone'=>'+48 501 234 567','terms'=>'1'],['ship_to'=>['PL']])['phone']==='+48501234567','checkout Polonia');
// Punto di ritiro dalla mappa: paese dal punto, riepilogo "CODICE | nome | indirizzo", codice estraibile per il robot
$pc=['pudo_id'=>'KRA01APP','pudo_cc'=>'PL','pudo_name'=>' Żabka  Rynek ','pudo_address'=>'Rynek 1, 31-001 Kraków','phone'=>'+48 501 234 567','terms'=>'1'];
$v=commerceValidateCheckout($pc,['ship_to'=>['IT','PL']]);
check($v['country']==='PL'&&$v['pudo_id']==='KRA01APP'&&$v['locker']==='KRA01APP | Żabka Rynek | Rynek 1, 31-001 Kraków','pudo checkout');
check(commercePickupId($v['locker'])==='KRA01APP'&&commercePickupId('WAW01M Marszałkowska')==='WAW01M Marszałkowska','pudo id');
foreach([['pudo_cc'=>'IT','country'=>'PL'],['pudo_cc'=>'FR'],['pudo_id'=>'<x>'],['pudo_id'=>['a']],['pudo_cc'=>'pl']] as $b){$t=false;try{commerceValidateCheckout($b+$pc,['ship_to'=>['IT','PL']]);}catch(InvalidArgumentException){$t=true;}check($t,'pudo invalid '.json_encode($b));}
check(commerceValidateCheckout(['pudo_name'=>'<b>x</b>']+$pc,['ship_to'=>['PL']])['locker']==='KRA01APP | Rynek 1, 31-001 Kraków','pudo name markup dropped');
check(commercePickupKnown([['KRA01APP','x'],['WAW02M','y']],'WAW02M')&&!commercePickupKnown([['KRA01APP']],'NOPE'),'pudo known');
check(commerceLocale('es')['code']==='it'&&commerceLocale('fr')['code']==='it'&&commerceLocale('en')['code']==='en','lingue nascoste: esito ordine in italiano');
echo "Commerce catalog, checkout and PayPal client checks passed\n";
