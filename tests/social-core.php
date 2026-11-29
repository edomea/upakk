<?php
declare(strict_types=1);
require __DIR__.'/../backend/social/social-core.php';
function check(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
function throws(callable $f,string $why):void{try{$f();}catch(Throwable){return;}throw new RuntimeException($why);}
$rules=socialRules();
$pkg=json_decode(file_get_contents(__DIR__.'/fixtures/social-package.json'),true,32,JSON_THROW_ON_ERROR);
$cfg=['graph_version'=>'v99.0','facebook_page_id'=>'111','instagram_user_id'=>'222'];
$host='upakk.com';

// Pacchetto valido esportato dal Social Studio
$plan=socialDispatch($pkg,$rules,$host,$cfg);
check($plan['dry_run']===true,'dry run');
check(count($plan['jobs'])===4,'4 canali');
$by=array_column($plan['jobs'],null,'channel');
check($by['facebook']['requests'][0]['url']==='https://graph.facebook.com/v99.0/111/feed','fb feed');
check(str_contains($by['facebook']['requests'][0]['body']['link'],'utm_source=facebook'),'fb utm');
check($by['instagram']['requests'][0]['body']['image_url']==='https://upakk.com/campagne/domenica.jpg','ig container');
check(end($by['instagram']['requests'])['url']==='https://graph.facebook.com/v99.0/222/media_publish','ig publish');
check($by['tiktok']['requests'][1]['body']['post_info']['privacy_level']==='SELF_ONLY','tiktok private finché non auditato');
check($by['whatsapp']['mode']==='manual' && str_starts_with($by['whatsapp']['requests'][0]['url'],'https://wa.me/?text='),'wa manuale');
// Nessun token nel piano
check(!preg_match('/EAA|access_token|Bearer/i',json_encode($plan)),'nessun token');
// Idempotenza: stessa revisione, stesse chiavi; testo cambiato, chiavi diverse
check(socialDispatch($pkg,$rules,$host,$cfg)['jobs'][0]['idempotency_key']===$plan['jobs'][0]['idempotency_key'],'idempotente');
$p2=$pkg;$p2['posts'][0]['text'].=' ';check(socialDispatch($p2,$rules,$host,$cfg)['revision']!==$plan['revision'],'revisione cambia');
// Pubblicazione reale bloccata
throws(fn()=>socialDispatch($pkg,$rules,$host,$cfg,true),'live bloccato');
// Validazioni
$bad=$pkg;$bad['schema']='x';throws(fn()=>socialValidatePackage($bad,$rules,$host),'schema');
$bad=$pkg;$bad['campaign']['landing']='https://evil.example/campagne/esempio-domenica-calabrese/';throws(fn()=>socialValidatePackage($bad,$rules,$host),'landing esterna');
$bad=$pkg;$bad['posts'][0]['media']=['https://evil.example/a.jpg'];throws(fn()=>socialValidatePackage($bad,$rules,$host),'media esterni');
$bad=$pkg;$bad['posts'][0]['media']=['http://upakk.com/a.jpg'];throws(fn()=>socialValidatePackage($bad,$rules,$host),'media http');
$bad=$pkg;$bad['posts'][0]['text']=str_repeat('a',2201);throws(fn()=>socialValidatePackage($bad,$rules,$host),'ig troppo lungo');
$bad=$pkg;$bad['posts'][0]['text']=implode(' ',array_map(fn($i)=>"#t$i",range(1,31)));throws(fn()=>socialValidatePackage($bad,$rules,$host),'troppi hashtag');
$bad=$pkg;$bad['posts'][]=$pkg['posts'][1];throws(fn()=>socialValidatePackage($bad,$rules,$host),'canale duplicato');
$bad=$pkg;$bad['posts'][1]['link']=str_replace('utm_source=facebook','utm_source=instagram',$bad['posts'][1]['link']);throws(fn()=>socialValidatePackage($bad,$rules,$host),'utm incoerenti');
$bad=$pkg;$bad['posts'][0]['format']='live';throws(fn()=>socialValidatePackage($bad,$rules,$host),'formato');
$bad=$pkg;$bad['posts'][0]['media']=[];throws(fn()=>socialValidatePackage($bad,$rules,$host),'ig senza media');
$bad=$pkg;$bad['posts'][0]['channel']='x';throws(fn()=>socialValidatePackage($bad,$rules,$host),'canale ignoto');
throws(fn()=>socialDispatch($pkg,$rules,$host,['graph_version'=>'latest']),'versione graph');
// Carosello e TikTok auditato
$c=$pkg;$c['posts'][0]['format']='carousel';$c['posts'][0]['media']=['https://upakk.com/a.jpg','https://upakk.com/b.mp4'];
$r=socialDispatch($c,$rules,$host,$cfg)['jobs'][0]['requests'];
check($r[1]['body']['media_type']==='VIDEO' && $r[2]['body']['media_type']==='CAROUSEL','carosello');
check(socialDispatch($pkg,$rules,$host,$cfg+['tiktok_audited'=>true])['jobs'][2]['requests'][1]['body']['post_info']['privacy_level']==='{creator_choice}','tiktok auditato');
echo "social-core OK\n";
