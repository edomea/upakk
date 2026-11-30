<?php
declare(strict_types=1);
// Bootstrap condiviso dell'API shop: directory privata, DB, chiave di istanza, configurazione PayPal.
require_once __DIR__.'/../site-config.php';
require_once __DIR__.'/commerce-core.php';
require_once __DIR__.'/paypal-client.php';
require_once __DIR__.'/shop-core.php';

function shopValidPrivate(string $path, int $mode): bool { return !is_link($path) && realpath($path) === $path && (fileperms($path) & 0777) === $mode; }

/** @return array{env:string,dir:string,pdo:PDO,key:string,paypal:array,catalog:array,shop:array} */
function shopRuntime(string $env): array {
 umask(0077);
 $dir = webCorePrivateDir($env);
 if (!shopValidPrivate($dir, 0700) || !shopValidPrivate(dirname($dir), 0700) || !shopValidPrivate($dir.'/config.php', 0600)) throw new RuntimeException('private');
 ob_start();
 try { $cfg = require $dir.'/config.php'; } finally { ob_end_clean(); }
 $db = webCoreDatabaseConfig($cfg, $env);
 if (!is_array($cfg['paypal'] ?? null)) throw new RuntimeException('paypal config');
 $keyPath = $dir.'/app.key';
 if (!is_file($keyPath) || !shopValidPrivate($keyPath, 0600)) throw new RuntimeException('key');
 $key = file_get_contents($keyPath);
 if (!is_string($key)) throw new RuntimeException('key');
 $key = webCoreDecodeKey($key);
 $pdo = webCorePdo($db);
 commerceSchema($pdo);
 shopCartSchema($pdo);
 return ['env' => $env, 'dir' => $dir, 'pdo' => $pdo, 'key' => $key, 'paypal' => $cfg['paypal'], 'catalog' => commerceCatalog(), 'shop' => shopCatalogFor($dir)];
}

/** Limite tentativi: per IP (hash, mai in chiaro) e globale, finestra 10 minuti. $bucket separa i contatori (es. preventivi). */
function shopRateLimit(string $dir, string $ip, int $perIp = 20, int $global = 300, string $bucket = 'shop'): void {
 if (!preg_match('/^[a-z]{2,16}$/D', $bucket)) throw new RuntimeException('rate bucket');
 $path = $dir.'/'.$bucket.'-rate.lock';
 $f = fopen($path, 'c+');
 if (!$f || !flock($f, LOCK_EX)) throw new RuntimeException('rate');
 try {
  chmod($path, 0600);
  $now = time(); $data = json_decode((string)stream_get_contents($f), true);
  $data = is_array($data) ? array_values(array_filter($data, fn($e) => is_array($e) && is_int($e[0] ?? null) && $e[0] > $now - 600)) : [];
  $who = substr(hash('sha256', $ip.'|'.gmdate('Y-m-d')), 0, 16);
  $mine = count(array_filter($data, fn($e) => ($e[1] ?? '') === $who));
  if ($mine >= $perIp || count($data) >= $global) throw new OverflowException('rate');
  $data[] = [$now, $who];
  rewind($f); ftruncate($f, 0); fwrite($f, json_encode($data)); fflush($f);
 } finally { flock($f, LOCK_UN); fclose($f); }
}

/** Il checkout accetta solo POST provenienti dalle pagine del sito stesso. */
function shopSameOrigin(array $server, string $host): bool {
 $expected = 'https://'.$host;
 $origin = $server['HTTP_ORIGIN'] ?? null;
 if (is_string($origin) && $origin !== '' && $origin !== 'null') return hash_equals($expected, $origin);
 $ref = $server['HTTP_REFERER'] ?? null;
 return is_string($ref) && str_starts_with($ref, $expected.'/');
}
