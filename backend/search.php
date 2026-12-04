<?php
declare(strict_types=1);
// TPS Core — ricerca nel sito, risposta pubblica in JSON per la pagina dei risultati del tema (views/Search.astro).
//   GET /backend/search.php?q=<parole>&lang=<lingua>
// Solo lettura dell'indice (backend/content/content-search.php). Nessun cookie, nessuna sessione; le ricerche non si
// registrano. Limite di richieste per indirizzo (impronta non reversibile, cancellata a ogni minuto).
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
$send = static function (int $code, array $body, int $cache = 0): never {
    http_response_code($code);
    header($cache > 0 ? "Cache-Control: public, max-age=$cache" : 'Cache-Control: no-store');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
};
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') $send(405, ['error' => 'solo GET']);
require __DIR__ . '/site-config.php';
$env = webCoreEnvironmentFor($_SERVER);
if ($env === null) $send(403, ['error' => 'ambiente non valido']);
define('WEB_CORE_ENVIRONMENT', $env);
$q = $_GET['q'] ?? '';
$lang = $_GET['lang'] ?? '';
if (!is_string($q) || !is_string($lang) || !preg_match('/^[a-z]{2}$/D', $lang) || mb_strlen($q) > 100) $send(400, ['error' => 'richiesta non valida']);
try {
    $dir = webCorePrivateDir($env);
    // limite: 60 ricerche al minuto per indirizzo
    $rate = $dir . '/search-rate';
    if (!is_dir($rate)) @mkdir($rate, 0700, true);
    $bucket = $rate . '/' . gmdate('YmdHi') . '-' . substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . gmdate('YmdHi') . '|' . __DIR__), 0, 24);
    $n = (int)@file_get_contents($bucket) + 1;
    @file_put_contents($bucket, (string)$n, LOCK_EX);
    if ($n > 60) $send(429, ['error' => 'troppe ricerche: riprova fra un minuto']);
    if (random_int(1, 50) === 1) foreach (glob($rate . '/*') ?: [] as $f) if (!str_starts_with(basename($f), gmdate('YmdHi'))) @unlink($f);
    require __DIR__ . '/content/content-core.php';
    $pdo = webCorePdo(webCoreDatabaseConfig(require $dir . '/config.php', $env));
    $send(200, (new TpsSearch($pdo))->search($q, $lang) + ['q' => $q], 60);
} catch (Throwable $e) {
    error_log('TPS ricerca: ' . get_class($e) . ' ' . $e->getMessage());
    $send(503, ['error' => 'ricerca non disponibile']);
}
