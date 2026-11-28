<?php
require __DIR__.'/../backend/account-invite.php';
$a=invitationToken();$b=invitationToken();if($a===$b||strlen($a)!==64)throw new RuntimeException('random');
if(invitationUrl('https://example.test/backend/',$a)!=='https://example.test/backend/?invite='.$a)throw new RuntimeException('url');
try{invitationUrl('http://example.test/backend/',$a);throw new RuntimeException('unsafe URL');}catch(InvalidArgumentException $e){}
echo "Invitation primitive checks passed\n";
