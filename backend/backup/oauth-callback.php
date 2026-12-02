<?php
declare(strict_types=1);
// Ritorno da Google dopo "Collega Google Drive". Il cookie del pannello è SameSite=Strict e non arriva da un sito esterno:
// questa pagina non usa la sessione, ma lo stato monouso (10 minuti) salvato nella cartella privata quando l'amministratore,
// già autenticato con password e TOTP, ha avviato il collegamento.
ini_set('display_errors', '0');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
require __DIR__.'/../site-config.php';
require __DIR__.'/backup-core.php';
$env = webCoreRequireEnvironment();
$ok = false; $msg = 'Collegamento non riuscito.';
try {
 $state = $_GET['state'] ?? null; $code = $_GET['code'] ?? null;
 if (isset($_GET['error'])) throw new RuntimeException('autorizzazione negata su Google');
 if (!is_string($state) || !preg_match('/^[a-f0-9]{64}$/D', $state) || !is_string($code) || strlen($code) > 2048) throw new RuntimeException('richiesta non valida');
 bkpOauthFinish(webCorePrivateDir($env), $state, $code, webCoreHost($env), 'bkpHttp');
 $ok = true; $msg = 'Google Drive collegato. I backup verranno salvati nella cartella creata dal pannello.';
} catch (Throwable $e) {
 error_log('TPS backup OAuth failure '.get_class($e));
 $msg = 'Collegamento non riuscito: '.htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8').'. Riprova dal pannello.';
}
http_response_code($ok ? 200 : 400);
?><!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Google Drive</title><link rel="stylesheet" href="../backend.css"></head>
<body><main><h1><?= $ok ? 'Fatto' : 'Attenzione' ?></h1><p role="status"><?= $msg ?></p><p><a href="../?section=backup">Torna al pannello: Backup &amp; Recovery</a></p></main></body></html>
