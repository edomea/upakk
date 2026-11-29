<?php
declare(strict_types=1);
/**
 * uPakk — sincronizzazione punti InPost (solo PUDO). SOLO da riga di comando (cron cPanel).
 *
 *   php backend/pudo/sync.php staging              aggiorna i paesi con dati più vecchi di 20 ore
 *   php backend/pudo/sync.php staging --force      aggiorna comunque
 *   php backend/pudo/sync.php staging --only=ES    un solo paese
 *
 * IT, PL: elenchi pubblici InPost. ES, BE, NL, LU: InPost Global API (location/v1/points), con le
 * credenziali in <dir privata>/inpost-global.json; senza credenziali quei paesi vengono saltati.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/pudo-core.php';

$env = $argv[1] ?? '';
$force = in_array('--force', $argv, true);
$only = null;
foreach ($argv as $a) if (str_starts_with($a, '--only=')) $only = strtoupper(substr($a, 7));
if (!in_array($env, ['staging', 'production'], true)) { fwrite(STDERR, "Uso: php sync.php staging|production [--force] [--only=XX]\n"); exit(2); }

const PUDO_PER_PAGE = 500;
const PUDO_MAX_PAGES = 400;
const PUDO_FRESH_SECONDS = 20 * 3600;
const PUDO_MIN_KEEP = 0.5;

function pudoLog(string $m): void { echo '['.date('c')."] $m\n"; }

/** @return array{0:int,1:?array} */
function pudoHttp(string $method, string $url, array $headers = [], ?string $body = null): array {
 $ch = curl_init($url);
 $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90, CURLOPT_HTTPHEADER => array_merge(['Accept: application/json'], $headers),
  CURLOPT_USERAGENT => 'uPakk-pudo-sync/1.1 (+https://upakk.com)'];
 if ($method === 'POST') { $opt[CURLOPT_POST] = true; $opt[CURLOPT_POSTFIELDS] = (string)$body; }
 curl_setopt_array($ch, $opt);
 $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
 $j = is_string($res) ? json_decode($res, true) : null;
 return [$code, is_array($j) ? $j : null];
}

function pudoFetchPublic(string $url, string $cc): ?array {
 $points = [];
 for ($page = 1; $page <= PUDO_MAX_PAGES; $page++) {
  [$code, $j] = pudoHttp('GET', $url.'?per_page='.PUDO_PER_PAGE.'&page='.$page);
  if ($code !== 200 || $j === null) { pudoLog("HTTP $code pagina $page"); return null; }
  $points += pudoFilterItems((array)($j['items'] ?? []), $cc);
  if ($page >= (int)($j['total_pages'] ?? $page)) break;
  usleep(200000);
 }
 return $points;
}

function pudoGlobalToken(array $cred): ?string {
 static $cache = [];
 $k = $cred['base'].'|'.$cred['client_id'];
 if (isset($cache[$k]) && $cache[$k][1] > time() + 60) return $cache[$k][0];
 [$code, $j] = pudoHttp('POST', $cred['base'].'/oauth2/token',
  ['Content-Type: application/x-www-form-urlencoded', 'Authorization: Basic '.base64_encode($cred['client_id'].':'.$cred['secret'])],
  http_build_query(['grant_type' => 'client_credentials', 'scope' => 'openid api:points:read']));
 if ($code !== 200 || !is_string($j['access_token'] ?? null)) { pudoLog("Global API: token non ottenuto (HTTP $code)"); return null; }
 $cache[$k] = [$j['access_token'], time() + (int)($j['expires_in'] ?? 300)];
 return $j['access_token'];
}

function pudoFetchGlobal(array $cred, string $cc): ?array {
 $points = [];
 $query = ['country' => $cc, 'type' => 'PUDO', 'perPage' => PUDO_PER_PAGE];
 for ($page = 1; $page <= PUDO_MAX_PAGES; $page++) {
  $token = pudoGlobalToken($cred);
  if ($token === null) return null;
  [$code, $j] = pudoHttp('GET', $cred['base'].'/location/v1/points?'.http_build_query($query + ['page' => $page]),
   ['Authorization: Bearer '.$token, 'X-Request-Id: '.bin2hex(random_bytes(16))]);
  if ($code === 400 && $page === 1 && isset($query['type'])) { pudoLog("$cc: filtro type rifiutato, riprovo filtrando qui"); unset($query['type']); $page = 0; continue; }
  if ($code !== 200 || $j === null) { pudoLog("$cc: HTTP $code pagina $page"); return null; }
  foreach ((array)($j['items'] ?? []) as $it) if (is_array($it) && ($p = pudoGlobalCompact($it, $cc))) $points[$p[0]] = $p;
  if ($page === 1) pudoLog("$cc: ".(int)($j['count'] ?? 0).' punti totali nella risposta, '.(int)($j['totalPages'] ?? 1).' pagine');
  if ($page >= (int)($j['totalPages'] ?? $j['total_pages'] ?? $page)) break;
  usleep(200000);
 }
 return $points;
}

$dir = pudoDataDir($env);
$cred = pudoGlobalCredentials($env);
$allowed = pudoCountries();
foreach (pudoSources() as $cc => $src) {
 if ($only !== null && $cc !== $only) continue;
 if (!in_array($cc, $allowed, true)) continue;
 $file = "$dir/pudo-$cc.json";
 $oldV = is_file($file) ? (int)(json_decode((string)file_get_contents($file), true)['v'] ?? 1) : 0;
 if (!$force && $oldV >= PUDO_DATA_VERSION && filemtime($file) > time() - PUDO_FRESH_SECONDS) { pudoLog("$cc: dati freschi, nulla da fare"); continue; }
 if ($src['type'] === 'global' && $cred === null) { pudoLog("$cc: credenziali InPost Global non configurate, saltato"); continue; }
 pudoLog("$cc: download");
 $points = $src['type'] === 'public' ? pudoFetchPublic($src['url'], $cc) : pudoFetchGlobal($cred, $cc);
 if (!$points) { pudoLog("$cc: download non riuscito o nessun PUDO, dati precedenti mantenuti"); continue; }
 $old = is_file($file) ? (int)(json_decode((string)file_get_contents($file), true)['count'] ?? 0) : 0;
 if ($oldV >= PUDO_DATA_VERSION && $old > 0 && count($points) < $old * PUDO_MIN_KEEP) { pudoLog("$cc: ".count($points)." punti contro $old: file NON aggiornato"); continue; }
 $tmp = "$file.tmp";
 file_put_contents($tmp, json_encode(['v' => PUDO_DATA_VERSION, 'cc' => $cc, 'updated' => date('c'), 'count' => count($points), 'p' => array_values($points)],
  JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
 chmod($tmp, 0600);
 rename($tmp, $file);
 $lockers = count(array_filter($points, fn($p) => $p[9] === 'L'));
 pudoLog("$cc: ".count($points)." punti salvati (".(count($points) - $lockers)." negozi, $lockers locker)");
}
