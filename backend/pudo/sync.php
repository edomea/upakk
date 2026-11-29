<?php
declare(strict_types=1);
/**
 * uPakk — sincronizzazione punti InPost (solo PUDO). SOLO da riga di comando (cron cPanel).
 *
 *   php backend/pudo/sync.php staging          aggiorna se i dati hanno più di 20 ore
 *   php backend/pudo/sync.php staging --force  aggiorna comunque
 *
 * Il cron è orario (workflow "cPanel - cron punti di ritiro"): lo script esce subito se i dati sono freschi,
 * quindi la prima esecuzione avviene entro un'ora e poi in pratica una volta al giorno.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/pudo-core.php';

$env = $argv[1] ?? '';
$force = in_array('--force', $argv, true);
if (!in_array($env, ['staging', 'production'], true)) { fwrite(STDERR, "Uso: php sync.php staging|production [--force]\n"); exit(2); }

const PUDO_PER_PAGE = 500;
const PUDO_MAX_PAGES = 200;
const PUDO_FRESH_SECONDS = 20 * 3600;
const PUDO_MIN_KEEP = 0.5;

function pudoLog(string $m): void { echo '['.date('c')."] $m\n"; }

function pudoGet(string $url): ?array {
 $ch = curl_init($url);
 curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => ['Accept: application/json'],
  CURLOPT_USERAGENT => 'uPakk-pudo-sync/1.0 (+https://upakk.com)']);
 $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
 if (!is_string($body) || $code !== 200) { pudoLog("HTTP $code"); return null; }
 $j = json_decode($body, true);
 return is_array($j) ? $j : null;
}

$dir = pudoDataDir($env);
foreach (pudoSources() as $cc => $src) {
 $file = "$dir/pudo-$cc.json";
 if (!$force && is_file($file) && filemtime($file) > time() - PUDO_FRESH_SECONDS) { pudoLog("$cc: dati freschi, nulla da fare"); continue; }
 if (($src['type'] ?? '') !== 'public') continue;
 pudoLog("$cc: download");
 $points = [];
 for ($page = 1; $page <= PUDO_MAX_PAGES; $page++) {
  $j = pudoGet($src['url'].'?per_page='.PUDO_PER_PAGE.'&page='.$page);
  if ($j === null) { $points = null; break; }
  $points += pudoFilterItems((array)($j['items'] ?? []));
  if ($page >= (int)($j['total_pages'] ?? $page)) break;
  usleep(200000);
 }
 if (!$points) { pudoLog("$cc: download non riuscito, dati precedenti mantenuti"); continue; }
 $old = is_file($file) ? (int)(json_decode((string)file_get_contents($file), true)['count'] ?? 0) : 0;
 if ($old > 0 && count($points) < $old * PUDO_MIN_KEEP) { pudoLog("$cc: ".count($points)." punti contro $old: file NON aggiornato"); continue; }
 $tmp = "$file.tmp";
 file_put_contents($tmp, json_encode(['v' => 1, 'cc' => $cc, 'updated' => date('c'), 'count' => count($points), 'p' => array_values($points)],
  JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
 chmod($tmp, 0600);
 rename($tmp, $file);
 pudoLog("$cc: ".count($points)." punti PUDO salvati");
}
