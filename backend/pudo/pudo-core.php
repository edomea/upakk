<?php
declare(strict_types=1);
/**
 * uPakk — punti di ritiro InPost: solo PUDO (InPost Point / PaczkoPunkt), mai locker.
 *
 * I dati scaricati vivono nella directory PRIVATA dell'ambiente (<home>/upakk-private/<env>/pudo/),
 * fuori dal webroot: il deploy di staging sostituisce il webroot a ogni rilascio e li cancellerebbe.
 *
 * Formato compatto per paese (pudo-XX.json):
 *   { "v":1, "cc":"PL", "updated":"…", "count":N, "p":[[id, nome, lat, lng, via, cap, città, descrizione, [lun..dom]], …] }
 *   ogni giorno è "09:00-13:00,15:00-19:00" oppure "" (chiuso o non indicato).
 */

require_once __DIR__.'/../site-config.php';

/** Fonti per paese. Solo i paesi presenti qui hanno dati; gli altri risultano "presto disponibili". */
function pudoSources(): array {
 return [
  // Elenco pubblico InPost Polonia, senza token.
  'PL' => ['type' => 'public', 'url' => 'https://api-pl-points.easypack24.net/v1/points'],
  // BE, LU, ES: InPost Global API (OAuth2, credenziali nel config privato) — da attivare.
 ];
}

const PUDO_DAYS = ['monday','tuesday','wednesday','thursday','friday','saturday','sunday'];
const PUDO_INACTIVE = ['NonOperating', 'Disabled', 'Removed', 'Overloaded'];

/** Paesi di consegna del catalogo: stessa lista del checkout. */
function pudoCountries(): array {
 $cat = json_decode((string)file_get_contents(__DIR__.'/../commerce/catalog.json'), true);
 return array_values(array_filter((array)($cat['ship_to'] ?? []), fn($c) => is_string($c) && preg_match('/^[A-Z]{2}$/D', $c)));
}

function pudoDataDir(string $env): string {
 $dir = webCorePrivateDir($env).'/pudo';
 if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('pudo dir');
 return $dir;
}

/** true se il punto è un negozio (PUDO) e non un locker. */
function pudoIsShop(array $it): bool {
 $types = array_map('strval', (array)($it['type'] ?? []));
 if (in_array('pop', $types, true)) return true;
 if (in_array('parcel_locker', $types, true)) return false;
 return false; // tipo sconosciuto: escluso per prudenza
}

function pudoIsActive(array $it): bool { return !in_array((string)($it['status'] ?? ''), PUDO_INACTIVE, true); }

function pudoHours(array $it): array {
 $c = $it['operating_hours_extended']['customer'] ?? null;
 $out = [];
 foreach (PUDO_DAYS as $d) {
  $parts = [];
  foreach ((array)(is_array($c) ? ($c[$d] ?? []) : []) as $s) {
   if (is_array($s) && isset($s['start'], $s['end'])) $parts[] = sprintf('%02d:%02d-%02d:%02d', intdiv((int)$s['start'], 60) % 24, (int)$s['start'] % 60, intdiv((int)$s['end'], 60) % 24, (int)$s['end'] % 60);
  }
  $out[] = implode(',', $parts);
 }
 return $out;
}

function pudoClean(mixed $s, int $max = 160): string {
 $s = trim(preg_replace('/\s+/u', ' ', (string)$s) ?? '');
 $s = preg_replace('/[\x00-\x1F\x7F<>]/u', '', $s) ?? '';
 return mb_substr($s, 0, $max);
}

function pudoCompact(array $it): ?array {
 $lat = $it['location']['latitude'] ?? null; $lng = $it['location']['longitude'] ?? null; $id = $it['name'] ?? null;
 if (!is_string($id) || !preg_match('/^[A-Z0-9_-]{3,32}$/Di', $id) || !is_numeric($lat) || !is_numeric($lng)) return null;
 $ad = is_array($it['address_details'] ?? null) ? $it['address_details'] : [];
 $street = pudoClean(trim(($ad['street'] ?? '').' '.($ad['building_number'] ?? '')));
 if ($street === '') $street = pudoClean($it['address']['line1'] ?? '');
 $desc = pudoClean($it['location_description'] ?? '');
 return [$id, pudoClean($it['display_name'] ?? '') ?: ($desc ?: $id), round((float)$lat, 6), round((float)$lng, 6),
  $street, pudoClean($ad['post_code'] ?? '', 12), pudoClean($ad['city'] ?? '', 80), $desc, pudoHours($it)];
}

/** Filtra e compatta una pagina di risultati InPost. */
function pudoFilterItems(array $items): array {
 $out = [];
 foreach ($items as $it) if (is_array($it) && pudoIsShop($it) && pudoIsActive($it) && ($p = pudoCompact($it))) $out[$p[0]] = $p;
 return $out;
}

function pudoLoad(string $env, string $cc): ?array {
 if (!preg_match('/^[A-Z]{2}$/D', $cc)) return null;
 $f = pudoDataDir($env)."/pudo-$cc.json";
 if (!is_file($f)) return null;
 $d = json_decode((string)file_get_contents($f), true);
 return is_array($d) && is_array($d['p'] ?? null) ? $d : null;
}

function pudoHaversineKm(float $a1, float $o1, float $a2, float $o2): float {
 $h = sin(deg2rad($a2 - $a1) / 2) ** 2 + cos(deg2rad($a1)) * cos(deg2rad($a2)) * sin(deg2rad($o2 - $o1) / 2) ** 2;
 return 2 * 6371.0 * asin(min(1.0, sqrt($h)));
}

/** I PUDO più vicini a un'origine, il primo è il più vicino. */
function pudoNearest(array $points, float $lat, float $lng, int $n = 5): array {
 $pick = function (float $box) use ($points, $lat, $lng): array {
  $r = [];
  foreach ($points as $p) {
   if (abs($p[2] - $lat) > $box || abs($p[3] - $lng) > $box * 1.6) continue;
   $r[] = [$p, pudoHaversineKm($lat, $lng, $p[2], $p[3])];
  }
  return $r;
 };
 $c = $pick(1.5);
 if (count($c) < $n) $c = $pick(180.0);
 usort($c, fn($a, $b) => $a[1] <=> $b[1]);
 return array_map(fn($x) => ['id' => $x[0][0], 'name' => $x[0][1], 'lat' => $x[0][2], 'lng' => $x[0][3], 'street' => $x[0][4],
  'zip' => $x[0][5], 'city' => $x[0][6], 'desc' => $x[0][7], 'hours' => $x[0][8], 'km' => round($x[1], 2)], array_slice($c, 0, $n));
}
