<?php
declare(strict_types=1);
function webCoreLanguage(?string $header=null):string{
 $header=substr($header??($_SERVER['HTTP_ACCEPT_LANGUAGE']??''),0,4096);$best='it';$weight=-1.0;
 foreach(explode(',',$header) as $part){$p=explode(';',trim($part));$lang=explode('-',strtolower(trim($p[0])))[0];$quality=1.0;foreach(array_slice($p,1) as $param){if(preg_match('/^q=(0(?:\\.\\d{1,3})?|1(?:\\.0{1,3})?)$/D',trim($param),$m))$quality=(float)$m[1];}
 if(in_array($lang,['it','en'],true)&&$quality>0&&$quality>$weight){$best=$lang;$weight=$quality;}}
 return $best;
}
function tr(string $text):string{static $catalog=null;if(webCoreLanguage()!=='en')return $text;$catalog??=require __DIR__.'/i18n-en.php';return $catalog[$text]??$text;}
function te(string $text):string{return htmlspecialchars(tr($text),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
