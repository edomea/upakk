<?php
declare(strict_types=1);
// TPS Core — API di www per la migrazione Staging → Live (backend/content/content-promote-api.php).
//   POST /backend/promote-api.php   JSON firmato con la chiave generata sullo staging e incollata su www
//   Dopo la prima installazione: op "pair" con la chiave, accettata se la sua impronta è quella lasciata dall'installazione.
// Risponde solo in produzione e solo se il collegamento è stato attivato dall'Amministratore Tecnico. Nessuna sessione,
// nessun cookie. Dopo 10 richieste respinte in 10 minuti lo stesso indirizzo resta fuori per il resto dei 10 minuti.
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
$send = static function (int $code, array $body): never {
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
};
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $send(405, ['error' => 'solo POST']);
require __DIR__ . '/site-config.php';
$env = webCoreEnvironmentFor($_SERVER);
if ($env === null) $send(403, ['error' => 'ambiente non valido']);
define('WEB_CORE_ENVIRONMENT', $env);
if ($env !== 'production') $send(403, ['error' => 'questo indirizzo è dello staging: usa l\'indirizzo del sito di produzione']);
try {
    $dir = webCorePrivateDir($env);
    require __DIR__ . '/content/content-core.php';
    require __DIR__ . '/content/content-promote-api.php';
    // indirizzi con troppe richieste respinte
    $rate = contentDataDir($dir) . '/promote-rate';
    if (!is_dir($rate)) @mkdir($rate, 0700, true);
    $slot = (string)intdiv(time(), 600);
    $bucket = $rate . '/' . $slot . '-' . substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . $slot . '|' . __DIR__), 0, 24);
    if ((int)@file_get_contents($bucket) >= 10) $send(429, ['error' => 'troppe richieste respinte: riprova fra 10 minuti']);
    $reject = static function (int $code, string $why) use ($bucket, $send, $rate, $slot): never {
        @file_put_contents($bucket, (string)((int)@file_get_contents($bucket) + 1), LOCK_EX);
        foreach (glob($rate . '/*') ?: [] as $f) if (!str_starts_with(basename($f), $slot . '-')) @unlink($f);
        $send($code, ['error' => $why]);
    };
    $link = TpsPromoteLink::load($dir);
    $body = (string)file_get_contents('php://input', false, null, 0, 8 * 1024 * 1024 + 1);
    if (strlen($body) > 8 * 1024 * 1024) $send(413, ['error' => 'richiesta troppo grande']);
    $headers = [];
    foreach (['x-tps-key', 'x-tps-time', 'x-tps-nonce', 'x-tps-signature'] as $h) $headers[$h] = (string)($_SERVER['HTTP_' . strtoupper(str_replace('-', '_', $h))] ?? '');
    if (!$link) {
        // prima installazione: lo staging presenta la chiave la cui impronta ha lasciato l'installazione
        $req = json_decode($body, true, 8);
        if (!is_array($req) || ($req['op'] ?? '') !== 'pair' || !TpsPromoteLink::pairingPending($dir)) $reject(403, 'collegamento non attivo: incolla su www (pannello tecnico, Staging > Opzioni) la chiave generata sullo staging');
        $why = TpsPromoteLink::pair($dir, $req, $headers, $body, contentDataDir($dir) . '/promote-nonces');
        if ($why !== null) $reject(401, $why);
        $send(200, ['ok' => true, 'paired' => true, 'site' => webCoreProjectName(), 'environment' => $env]);
    }
    $why = TpsPromoteLink::verify($link['key'], $headers, $body, contentDataDir($dir) . '/promote-nonces');
    if ($why !== null) $reject(401, $why);
    $req = json_decode($body, true, 64);
    if (!is_array($req)) $send(400, ['error' => 'richiesta non valida']);
    $pdo = webCorePdo(webCoreDatabaseConfig(require $dir . '/config.php', $env));
    $store = contentStore($pdo);
    $receiver = new TpsPromoteReceiver(contentPromotion($pdo, $dir), $store, contentMediaDir(), $dir, ($req['op'] ?? '') === 'apply' ? contentPagesOrNull($store) : null, webCoreProjectName());
    $send(200, $receiver->handle($req));
} catch (TpsContentInvalid $e) {
    $send(422, ['error' => 'dati non validi, nessuna modifica: ' . implode('; ', array_slice($e->errors, 0, 4))]);
} catch (InvalidArgumentException $e) {
    $send(400, ['error' => mb_substr($e->getMessage(), 0, 300)]);
} catch (Throwable $e) {
    error_log('TPS migrazione API: ' . get_class($e) . ' ' . $e->getMessage());
    $send(500, ['error' => 'operazione non riuscita su www, nessuna modifica: ' . mb_substr($e->getMessage(), 0, 200)]);
}
