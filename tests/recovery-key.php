<?php
declare(strict_types=1);
// Exercise the actual pure helper without bootstrapping the hosting endpoint.
$src=file_get_contents(__DIR__.'/../backend/index.php');
$start=strpos($src,'function recoveryMatches(');
$end=strpos($src,'function recoveryState(',$start);
if($start===false||$end===false)throw new RuntimeException('helper missing');
eval(substr($src,$start,$end-$start));
$key=str_repeat('a',64);$hash=password_hash($key,PASSWORD_ARGON2ID);
if(!recoveryMatches([$hash],$key)||recoveryMatches([$hash],str_repeat('b',64))||recoveryMatches([], $key)||recoveryMatches([$hash],'invalid'))throw new RuntimeException('recovery fixture failed');
echo "Recovery key helper passed\n";
