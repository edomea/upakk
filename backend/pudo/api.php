<?php
declare(strict_types=1);
/**
 * uPakk — API pubblica dei punti di ritiro InPost (solo PUDO).
 *
 *   GET ?action=points&cc=PL                     tutti i PUDO del paese (per la mappa)
 *   GET ?action=nearest&cc=PL&q=indirizzo&n=5    i più vicini a un indirizzo o CAP (&kind=P negozi, &kind=L locker)
 *   GET ?action=nearest&cc=PL&lat=..&lng=..&n=5  i più vicini a una posizione
 *
 * Usata dalla pagina "Punti di ritiro" e dal checkout: stessa ricerca, stessi criteri.
 */
ini_set('display_errors', '0');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
require __DIR__.'/pudo-core.php';

$env = webCoreRequireEnvironment();

function pudoOut(int $code, array $body, string $cache = 'no-store'): never {
 http_response_code($code);
 header('Content-Type: application/json; charset=utf-8');
 header('Cache-Control: '.$cache);
 echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
 exit;
}

/** Geocodifica con Nominatim (OpenStreetMap): cache su file privato, al massimo 1 richiesta al secondo. */
function pudoGeocode(string $env, string $q, string $cc): ?array {
 $dir = pudoDataDir($env).'/geocode';
 if (!is_dir($dir)) @mkdir($dir, 0700, true);
 $key = $dir.'/'.hash('sha256', strtolower($cc.'|'.$q)).'.json';
 if (is_file($key) && filemtime($key) > time() - 90 * 86400) return json_decode((string)file_get_contents($key), true);
 $lock = fopen($dir.'/.lock', 'c');
 if ($lock && flock($lock, LOCK_EX)) { $last = (float)stream_get_contents($lock); $wait = 1.05 - (microtime(true) - $last); if ($wait > 0) usleep((int)($wait * 1e6)); }
 $ch = curl_init('https://nominatim.openstreetmap.org/search?'.http_build_query(['q' => $q, 'countrycodes' => strtolower($cc), 'format' => 'jsonv2', 'limit' => 1]));
 curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_USERAGENT => 'uPakk/1.0 (https://upakk.com)']);
 $body = curl_exec($ch); curl_close($ch);
 if ($lock) { ftruncate($lock, 0); rewind($lock); fwrite($lock, (string)microtime(true)); flock($lock, LOCK_UN); fclose($lock); }
 $j = is_string($body) ? json_decode($body, true) : null;
 if (!is_array($j) || !isset($j[0]['lat'], $j[0]['lon'])) return null;
 $res = ['lat' => (float)$j[0]['lat'], 'lng' => (float)$j[0]['lon']];
 @file_put_contents($key, json_encode($res));
 return $res;
}

try {
 if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') pudoOut(405, ['error' => 'method']);
 $action = is_string($_GET['action'] ?? null) ? $_GET['action'] : '';
 $cc = is_string($_GET['cc'] ?? null) ? strtoupper($_GET['cc']) : '';
 if (!in_array($cc, pudoCountries(), true)) pudoOut(400, ['error' => 'country']);
 $doc = pudoLoad($env, $cc);
 if ($doc === null) pudoOut(404, ['error' => 'no_data', 'cc' => $cc]);
 // Blocco stagionale: con il blocco attivo i locker del paese non si vedono né si possono scegliere.
 $blocked = pudoLockersBlocked(pudoSeasonLoad($env), $cc);
 $doc['p'] = pudoSeasonFilter($doc['p'], $blocked);
 $seasonal = isset(PUDO_SEASON_DEFAULTS[$cc]);

 if ($action === 'points') {
  $etag = '"'.substr(hash('sha256', (string)($doc['updated'] ?? '').($blocked ? '|L-off' : '')), 0, 16).'"';
  header('ETag: '.$etag);
  if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) { http_response_code(304); exit; }
  if (str_contains((string)($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''), 'gzip') && function_exists('ob_gzhandler')) ob_start('ob_gzhandler');
  pudoOut(200, ['cc' => $cc, 'updated' => $doc['updated'] ?? null, 'count' => count($doc['p']), 'lockers_blocked' => $blocked, 'p' => $doc['p']], $seasonal ? 'public, max-age=600' : 'public, max-age=3600');
 }

 if ($action === 'nearest') {
  $n = max(1, min(10, (int)($_GET['n'] ?? 5)));
  $lat = $_GET['lat'] ?? null; $lng = $_GET['lng'] ?? null;
  if (is_string($lat) && is_string($lng) && is_numeric($lat) && is_numeric($lng) && abs((float)$lat) <= 90 && abs((float)$lng) <= 180) {
   $o = ['lat' => (float)$lat, 'lng' => (float)$lng];
  } else {
   $q = is_string($_GET['q'] ?? null) ? pudoClean($_GET['q'], 200) : '';
   if (mb_strlen($q) < 2) pudoOut(400, ['error' => 'query']);
   $o = pudoGeocode($env, $q, $cc);
   if ($o === null) pudoOut(404, ['error' => 'not_found']);
  }
  $kind = in_array($_GET['kind'] ?? '', ['P', 'L'], true) ? $_GET['kind'] : null;
  pudoOut(200, ['origin' => $o, 'updated' => $doc['updated'] ?? null, 'points' => pudoNearest($doc['p'], $o['lat'], $o['lng'], $n, $kind)]);
 }
 pudoOut(400, ['error' => 'action']);
} catch (Throwable $e) {
 error_log('uPakk pudo: '.get_class($e));
 pudoOut(500, ['error' => 'server']);
}
