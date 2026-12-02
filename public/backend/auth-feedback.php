<?php
declare(strict_types=1);
function authErrorDialog():void{
 if(!($_SESSION['auth_error']??false))return;unset($_SESSION['auth_error']);
 echo '<dialog id="auth-error-dialog" aria-labelledby="auth-error-title"><h2 id="auth-error-title">Autenticazione errata</h2><p>Le credenziali o il codice di autenticazione non sono validi. Riprova.</p><form method="dialog"><button>OK</button></form></dialog><p class="auth-error-fallback" role="alert">Autenticazione errata. Riprova.</p>';
}
