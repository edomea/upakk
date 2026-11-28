<?php
require __DIR__.'/../backend/rbac-core.php';require __DIR__.'/../backend/authenticator-label.php';
if(authenticatorIssuer('upakk.com','editor','production')!=='upakk.com - ED')throw new RuntimeException('fallback');
if(authenticatorIssuer('example.org','operational_admin','staging','Alex')!=='example.org - Alex - STG')throw new RuntimeException('nickname');
if(authenticatorIssuer('example.org','technical_admin','production','  ')!=='example.org - AT')throw new RuntimeException('blank');
$codes=[];foreach(array_keys(roleCatalog()) as $role)$codes[]=roleAbbreviation($role);if(count(array_unique($codes))!==count($codes))throw new RuntimeException('duplicate code');
foreach([['bad/host','editor','production'],['example.org','invalid','production'],['example.org','editor','production','bad:name']] as $x){try{authenticatorIssuer(...$x);throw new RuntimeException('invalid accepted');}catch(InvalidArgumentException $e){}}
echo "Authenticator nickname checks passed\n";
