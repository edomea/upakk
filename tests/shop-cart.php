<?php
declare(strict_types=1);
// Shop su misura: catalogo, parsing del carrello dal browser, preventivo identico alla stima JS (fixture condivisa).
require __DIR__.'/../backend/commerce/shop-core.php';
function check(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
function throws(callable $f,string $why):void{try{$f();}catch(Throwable){return;}throw new RuntimeException('expected failure: '.$why);}
$c=shopCatalog();
check(count($c['recipes'])>=1&&count($c['products'])>=4,'catalogo shop');
// Parità con src/lib/shop-quote.js
$fx=json_decode((string)file_get_contents(__DIR__.'/fixtures/shop-quotes.json'),true,32,JSON_THROW_ON_ERROR);
foreach($fx as $k){
 $lines=shopParseCart(json_encode($k['lines']),$c);
 $got=shopQuote($c,$lines,$k['cc'],$k['env'],$k['stock']??null);
 check(json_encode($got)===json_encode($k['expect']),'parità JS/PHP: '.$k['name']);
}
// Il browser non può imporre prezzi, misure o righe anomale
$ok=[['type'=>'recipe','id'=>'fileja-nduja','qty'=>1]];
check(shopParseCart($ok,$c)===$ok,'carrello valido');
check(!isset(shopParseCart([['type'=>'product','id'=>'nduja-200','qty'=>2,'price_cents'=>1]],$c)[0]['price_cents']),'prezzo dal client ignorato');
foreach([
 [['type'=>'box','id'=>'x-y-z','qty'=>1]],[['type'=>'product','id'=>'../etc','qty'=>1]],[['type'=>'product','id'=>'nduja-200','qty'=>0]],
 [['type'=>'product','id'=>'nduja-200','qty'=>13]],[['type'=>'product','id'=>'nduja-200','qty'=>'2']],
 [['type'=>'product','id'=>'nduja-200','qty'=>1],['type'=>'product','id'=>'nduja-200','qty'=>1]],['a'=>1],'non json',
] as $bad)throws(fn()=>shopParseCart($bad,$c),json_encode($bad));
throws(fn()=>shopParseCart(array_fill(0,41,['type'=>'product','id'=>'nduja-200','qty'=>1]),$c),'troppe righe');
throws(fn()=>shopParseCart(str_repeat('x',8001),$c),'payload enorme');
// Catalogo non valido
$tmp=tempnam(sys_get_temp_dir(),'shop');
$bad=$c;$bad['recipes'][0]['bom'][0]['sku']='inesistente';file_put_contents($tmp,json_encode($bad));throws(fn()=>shopCatalog($tmp),'bom con SKU sconosciuto');
$bad=$c;$bad['capacity']['boxes']=array_reverse($bad['capacity']['boxes']);file_put_contents($tmp,json_encode($bad));throws(fn()=>shopCatalog($tmp),'ordine misure');
$bad=$c;$bad['products'][1]['id']=$bad['products'][0]['id'];file_put_contents($tmp,json_encode($bad));throws(fn()=>shopCatalog($tmp),'SKU duplicato');
unlink($tmp);
// Etichetta ordine senza dati personali
$q=shopQuote($c,$ok,'IT','staging');check(shopOrderLabel($q)==='UPAKK '.$q['box'].' su misura - 1 articoli'&&!preg_match('/@|\d{6,}/',shopOrderLabel($q)),'etichetta ordine');
echo "shop cart OK\n";
