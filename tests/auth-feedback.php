<?php
require __DIR__.'/../backend/auth-feedback.php';$_SESSION=['auth_error'=>true];ob_start();authErrorDialog();$s=ob_get_clean();if(!str_contains($s,'Autenticazione errata')||isset($_SESSION['auth_error']))throw new RuntimeException('flash');ob_start();authErrorDialog();if(ob_get_clean()!=='')throw new RuntimeException('repeat');echo "Authentication feedback checks passed\n";
