<?php
declare(strict_types=1);
require __DIR__.'/../backend/commerce/shop-runtime.php';
function check(bool $v,string $why):void{if(!$v)throw new RuntimeException($why);}
check(shopSameOrigin(['HTTP_ORIGIN'=>'https://staging.upakk.com'],'staging.upakk.com'),'origin ok');
check(!shopSameOrigin(['HTTP_ORIGIN'=>'https://evil.example'],'staging.upakk.com'),'origin evil');
check(!shopSameOrigin(['HTTP_ORIGIN'=>'https://staging.upakk.com.evil.example'],'staging.upakk.com'),'origin suffix');
check(shopSameOrigin(['HTTP_REFERER'=>'https://staging.upakk.com/pacchi/x/'],'staging.upakk.com'),'referer ok');
check(!shopSameOrigin(['HTTP_REFERER'=>'https://staging.upakk.com.evil.example/'],'staging.upakk.com'),'referer suffix');
check(!shopSameOrigin([],'staging.upakk.com'),'no origin');
$dir=sys_get_temp_dir().'/upk-rate-'.bin2hex(random_bytes(4));mkdir($dir,0700);
for($i=0;$i<3;$i++)shopRateLimit($dir,'198.51.100.7',3,10);
$blocked=false;try{shopRateLimit($dir,'198.51.100.7',3,10);}catch(OverflowException){$blocked=true;}check($blocked,'per ip');
shopRateLimit($dir,'198.51.100.8',3,10);
check(!str_contains(file_get_contents($dir.'/shop-rate.lock'),'198.51'),'ip not stored');
check((fileperms($dir.'/shop-rate.lock')&0777)===0600,'lock perms');
unlink($dir.'/shop-rate.lock');rmdir($dir);
echo "Shop origin and rate limit checks passed\n";
