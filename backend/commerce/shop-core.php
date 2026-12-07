<?php
declare(strict_types=1);
// UPAKK — shop su misura (docs/upakk-modello-funzionale.md): ricette INT'UPAKK e prodotti singoli nello stesso UPAKK.
// Il backend è l'autorità su prezzi, disponibilità e capienza: il browser invia solo [tipo, id, quantità].
// Stesso algoritmo di src/lib/shop-quote.js (stima nel browser); la parità è verificata da tests/fixtures/shop-quotes.json.

const SHOP_BOX_ORDER = ['regular', 'medium', 'XL'];

function shopCatalog(?string $path = null): array {
 $path ??= __DIR__.'/shop.json';
 $raw = is_file($path) ? file_get_contents($path) : false;
 if (!is_string($raw) || strlen($raw) > 2000000) throw new RuntimeException('shop catalog');
 return shopCatalogValidate(json_decode($raw, true, 32, JSON_THROW_ON_ERROR));
}

/** Catalogo pubblicato dall'anagrafica prodotti (dashboard), se presente: <privata>/catalog/published.json. */
function shopCatalogPublished(string $privateDir): ?array {
 $p = $privateDir.'/catalog/published.json';
 if (!is_file($p)) return null;
 try { return shopCatalog($p); }
 catch (Throwable $e) { error_log('UPAKK shop: catalogo pubblicato non valido, uso quello del repository'); return null; }
}

/** Catalogo in uso: quello pubblicato dall'anagrafica, altrimenti i segnaposto del repository. */
function shopCatalogFor(string $privateDir): array { return shopCatalogPublished($privateDir) ?? shopCatalog(); }

function shopCatalogValidate(mixed $c): array {
 if (!is_array($c)) throw new RuntimeException('shop shape');
 if (($c['currency'] ?? null) !== 'EUR' || !is_array($c['products'] ?? null) || !is_array($c['recipes'] ?? null) || !is_array($c['capacity']['boxes'] ?? null)) throw new RuntimeException('shop shape');
 $cap = $c['capacity'];
 if (!is_int($cap['wall_mm'] ?? null) || !is_int($cap['reserve_pct'] ?? null) || $cap['reserve_pct'] < 0 || $cap['reserve_pct'] > 80) throw new RuntimeException('shop capacity');
 if (!is_int($cap['fragile_factor'] ?? null) && !is_float($cap['fragile_factor'] ?? null)) throw new RuntimeException('shop fragile');
 $boxes = array_column($cap['boxes'], 'id');
 if ($boxes !== SHOP_BOX_ORDER) throw new RuntimeException('shop boxes');
 foreach ($cap['boxes'] as $b) if (!shopValidDims($b['outer_mm'] ?? null) || !is_int($b['max_g'] ?? null) || !is_int($b['packaging_g'] ?? null)) throw new RuntimeException('shop box');
 $skus = [];
 foreach ($c['products'] as $p) {
  shopValidItem($p, $skus);
  if (!shopValidDims($p['size_mm'] ?? null) || !is_int($p['gross_g'] ?? null) || $p['gross_g'] < 1 || !is_bool($p['fragile'] ?? null) || !is_bool($p['food'] ?? null)) throw new RuntimeException('shop product');
  if (!in_array($p['stock_mode'] ?? 'free', ['lots', 'free'], true)) throw new RuntimeException('shop stock mode');
  shopValidLinks($p);
  $skus[$p['id']] = true;
 }
 $ids = $skus;
 foreach ($c['recipes'] as $r) {
  shopValidItem($r, $ids);
  if (!is_array($r['bom'] ?? null) || !$r['bom'] || !is_int($r['bom_version'] ?? null)) throw new RuntimeException('shop bom');
  foreach ($r['bom'] as $b) if (!isset($skus[$b['sku'] ?? '']) || !is_int($b['qty'] ?? null) || $b['qty'] < 1 || $b['qty'] > 20) throw new RuntimeException('shop bom line');
  shopValidLinks($r);
  $ids[$r['id']] = true;
 }
 foreach ($c['shipping']['cents'] ?? [] as $cc => $row) {
  if (!preg_match('/^[A-Z]{2}$/D', (string)$cc)) throw new RuntimeException('shop shipping');
  foreach (SHOP_BOX_ORDER as $b) if (!is_int($row[$b] ?? null) || $row[$b] < 0) throw new RuntimeException('shop shipping cents');
 }
 return $c;
}

function shopValidDims(mixed $d): bool {
 return is_array($d) && count($d) === 3 && array_is_list($d) && !array_filter($d, fn($v) => !is_int($v) || $v < 1 || $v > 2000);
}

function shopValidItem(mixed $p, array $seen): void {
 if (!is_array($p) || !is_string($p['id'] ?? null) || !preg_match('/^[a-z0-9-]{3,60}$/D', $p['id']) || isset($seen[$p['id']])) throw new RuntimeException('shop id');
 if (!is_int($p['price_cents'] ?? null) || $p['price_cents'] < 50 || $p['price_cents'] > 100000) throw new RuntimeException('shop price');
 if (!is_bool($p['price_confirmed'] ?? null) || !is_bool($p['purchasable'] ?? null)) throw new RuntimeException('shop flags');
}

/**
 * Collegamenti con il sito e campi del sito (contratto prodotti TPS v1, docs/tps/PUBBLICAZIONI.md), tutti facoltativi:
 * family = pagina del sito che descrive la famiglia del prodotto (su uPakk la scheda della dispensa),
 * page = pagina da cui nasce il box (su uPakk la ricetta), alias = nomi con cui la variante compare nei testi,
 * per lingua (max 8 per lingua, 3–60 caratteri, solo testo), extra = campi aggiuntivi pubblici del sito (valori semplici).
 */
function shopValidLinks(array $p): void {
 if (array_key_exists('extra', $p)) {
  if (!is_array($p['extra']) || $p['extra'] && array_is_list($p['extra']) || count($p['extra']) > 20) throw new RuntimeException('shop extra');
  foreach ($p['extra'] as $k => $v) if (!preg_match('/^[a-z][a-z0-9_]{1,30}$/D', (string)$k) || !(is_int($v) || is_bool($v) || is_string($v) && mb_strlen($v) <= 300 && !preg_match('/[<>]/', $v))) throw new RuntimeException('shop extra');
 }
 foreach (['family', 'page'] as $k) if (array_key_exists($k, $p) && (!is_string($p[$k]) || !preg_match('/^[a-z0-9-]{2,80}$/D', $p[$k]))) throw new RuntimeException('shop link ' . $k);
 if (!array_key_exists('alias', $p)) return;
 if (!is_array($p['alias']) || array_is_list($p['alias']) && $p['alias']) throw new RuntimeException('shop alias');
 foreach ($p['alias'] as $lang => $list) {
  if (!preg_match('/^[a-z]{2}$/D', (string)$lang) || !is_array($list) || !array_is_list($list) || count($list) > 8) throw new RuntimeException('shop alias');
  foreach ($list as $a) if (!is_string($a) || mb_strlen($a) < 3 || mb_strlen($a) > 60 || preg_match('/[<>&"\\\\\x{00}-\x{1f}]/u', $a)) throw new RuntimeException('shop alias');
 }
}

/** Righe del carrello dal browser: lista di [type, id, qty]. Nessun prezzo o misura viene accettato dal client. */
function shopParseCart(mixed $raw, array $c): array {
 if (is_string($raw)) {
  if (strlen($raw) > 8000) throw new InvalidArgumentException('cart size');
  $raw = json_decode($raw, true, 4);
 }
 if (!is_array($raw) || !array_is_list($raw)) throw new InvalidArgumentException('cart');
 if (count($raw) > $c['limits']['max_lines']) throw new InvalidArgumentException('cart lines');
 $out = [];
 foreach ($raw as $l) {
  $type = $l['type'] ?? null; $id = $l['id'] ?? null; $qty = $l['qty'] ?? null;
  if (!in_array($type, ['recipe', 'product'], true) || !is_string($id) || !preg_match('/^[a-z0-9-]{3,60}$/D', $id)) throw new InvalidArgumentException('cart line');
  if (!is_int($qty) || $qty < 1 || $qty > $c['limits']['max_qty']) throw new InvalidArgumentException('cart qty');
  $key = $type.':'.$id;
  if (isset($out[$key])) throw new InvalidArgumentException('cart duplicate');
  $out[$key] = ['type' => $type, 'id' => $id, 'qty' => $qty];
 }
 return array_values($out);
}

function shopBoxInner(array $c, string $box, string $cc): array {
 foreach ($c['capacity']['boxes'] as $b) if ($b['id'] === $box) break;
 $outer = $c['capacity']['country_overrides'][$cc][$box]['outer_mm'] ?? $b['outer_mm'];
 $w = 2 * $c['capacity']['wall_mm'];
 $inner = array_map(fn($v) => max(0, $v - $w), $outer);
 rsort($inner);
 $mm3 = $inner[0] * $inner[1] * $inner[2];
 return ['dims' => $inner, 'usable_ml' => intdiv($mm3 * (100 - $c['capacity']['reserve_pct']), 100000), 'max_g' => $b['max_g'], 'packaging_g' => $b['packaging_g']];
}

/** Volume stimato di una confezione in ml (arrotondato per eccesso), con maggiorazione di protezione se fragile. */
function shopItemMl(array $p, array $c): int {
 [$a, $b, $h] = $p['size_mm'];
 $f = $p['fragile'] ? (int)round($c['capacity']['fragile_factor'] * 1000) : 1000;
 return intdiv($a * $b * $h * $f + 999999, 1000000);
}

function shopFitsDims(array $size, array $inner): bool {
 rsort($size);
 return $size[0] <= $inner[0] && $size[1] <= $inner[1] && $size[2] <= $inner[2];
}

/**
 * Preventivo del carrello: espansione ricette in SKU (quantità sommate, provenienza conservata), capienza, pacco, prezzi.
 * Non lancia eccezioni per righe sconosciute: le segnala in reasons, così il cliente può correggere.
 * $stock: pezzi vendibili per SKU (solo con l'anagrafica); null = nessun controllo di giacenza.
 */
function shopQuote(array $c, array $lines, string $cc, string $env, ?array $stock = null): array {
 $products = array_column($c['products'], null, 'id');
 $recipes = array_column($c['recipes'], null, 'id');
 $reasons = []; $outLines = []; $skus = []; $subtotal = 0; $confirmed = true;
 foreach ($lines as $l) {
  $item = $l['type'] === 'recipe' ? ($recipes[$l['id']] ?? null) : ($products[$l['id']] ?? null);
  if (!$item || !$item['purchasable']) { $reasons[] = ['code' => 'unavailable', 'type' => $l['type'], 'id' => $l['id']]; continue; }
  if ($env === 'production' && !$item['price_confirmed']) { $reasons[] = ['code' => 'unconfirmed', 'type' => $l['type'], 'id' => $l['id']]; continue; }
  $confirmed = $confirmed && $item['price_confirmed'];
  $subtotal += $item['price_cents'] * $l['qty'];
  $outLines[] = ['type' => $l['type'], 'id' => $l['id'], 'qty' => $l['qty'], 'unit_cents' => $item['price_cents'], 'total_cents' => $item['price_cents'] * $l['qty']]
   + ($l['type'] === 'recipe' ? ['bom_version' => $item['bom_version']] : []);
  $bom = $l['type'] === 'recipe' ? $item['bom'] : [['sku' => $item['id'], 'qty' => 1]];
  foreach ($bom as $b) {
   $skus[$b['sku']] ??= ['sku' => $b['sku'], 'qty' => 0, 'from' => []];
   $skus[$b['sku']]['qty'] += $b['qty'] * $l['qty'];
   $skus[$b['sku']]['from'][] = ['type' => $l['type'], 'id' => $l['id'], 'qty' => $b['qty'] * $l['qty']];
  }
 }
 // Giacenza (anagrafica con lotti): pezzi vendibili per prodotto gestito a lotti.
 if ($stock !== null) foreach ($skus as $s) {
  if (($products[$s['sku']]['stock_mode'] ?? 'free') !== 'lots') continue;
  $have = (int)($stock[$s['sku']] ?? 0);
  if ($s['qty'] > $have) $reasons[] = ['code' => 'stock', 'id' => $s['sku'], 'available' => $have];
 }
 $volume = 0; $weight = 0;
 foreach ($skus as $s) { $volume += shopItemMl($products[$s['sku']], $c) * $s['qty']; $weight += $products[$s['sku']]['gross_g'] * $s['qty']; }
 $largest = SHOP_BOX_ORDER[count(SHOP_BOX_ORDER) - 1];
 $box = null;
 foreach (SHOP_BOX_ORDER as $id) {
  $in = shopBoxInner($c, $id, $cc);
  if ($volume > $in['usable_ml'] || $weight + $in['packaging_g'] > $in['max_g']) continue;
  foreach ($skus as $s) if (!shopFitsDims($products[$s['sku']]['size_mm'], $in['dims'])) continue 2;
  $box = $id; break;
 }
 $big = shopBoxInner($c, $largest, $cc);
 if (!$skus && !$reasons) $reasons[] = ['code' => 'empty'];
 if ($skus && $box === null) {
  if ($volume > $big['usable_ml']) $reasons[] = ['code' => 'volume', 'over_ml' => $volume - $big['usable_ml']];
  if ($weight + $big['packaging_g'] > $big['max_g']) $reasons[] = ['code' => 'weight', 'over_g' => $weight + $big['packaging_g'] - $big['max_g']];
  foreach ($skus as $s) if (!shopFitsDims($products[$s['sku']]['size_mm'], $big['dims'])) $reasons[] = ['code' => 'dimension', 'id' => $s['sku']];
 }
 $shipBox = $box ?? $largest;
 $shipping = $c['shipping']['cents'][$cc][$shipBox] ?? null;
 if ($shipping === null) $reasons[] = ['code' => 'country', 'cc' => $cc];
 $confirmed = $confirmed && ($c['shipping']['confirmed'] ?? false) && ($c['capacity']['confirmed'] ?? false);
 if ($env === 'production' && !$confirmed && $skus) $reasons[] = ['code' => 'unconfirmed_rules'];
 return [
  'ok' => !$reasons && $box !== null,
  'country' => $cc,
  'lines' => $outLines,
  'skus' => array_values($skus),
  'volume_ml' => $volume,
  'usable_ml' => $big['usable_ml'],
  'residual_ml' => $big['usable_ml'] - $volume,
  'fill_pct' => $big['usable_ml'] > 0 ? (int)round($volume * 100 / $big['usable_ml']) : 0,
  'gross_g' => $weight,
  'box' => $box,
  'shops_only' => (bool)array_filter($skus, fn($s) => !empty($products[$s['sku']]['heat_sensitive'])),
  'subtotal_cents' => $subtotal,
  'shipping_cents' => $shipping ?? 0,
  'total_cents' => $subtotal + ($shipping ?? 0),
  'confirmed' => $confirmed,
  'reasons' => $reasons,
 ];
}

/** Riepilogo per PayPal e per l'elenco ordini (senza dati personali). */
function shopOrderLabel(array $quote): string {
 $n = array_sum(array_column($quote['lines'], 'qty'));
 return mb_substr('UPAKK '.($quote['box'] ?? '').' su misura - '.$n.' articoli', 0, 120);
}

function shopCartSchema(PDO $pdo): void {
 $pdo->exec("CREATE TABLE IF NOT EXISTS twc_shop_order_compositions (
  order_id CHAR(32) PRIMARY KEY,
  created_at DATETIME NOT NULL,
  catalog_version INT UNSIGNED NOT NULL,
  box VARCHAR(12) NOT NULL,
  composition_json MEDIUMTEXT NOT NULL
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** Istantanea immutabile di composizione, prezzi e regole al momento dell'ordine (nessun dato personale). */
function shopSaveComposition(PDO $pdo, string $orderId, array $quote, array $c): void {
 $snap = ['lines' => $quote['lines'], 'skus' => $quote['skus'], 'volume_ml' => $quote['volume_ml'], 'gross_g' => $quote['gross_g'],
  'subtotal_cents' => $quote['subtotal_cents'], 'shipping_cents' => $quote['shipping_cents'], 'total_cents' => $quote['total_cents'],
  'country' => $quote['country'], 'rules' => ['reserve_pct' => $c['capacity']['reserve_pct'], 'fragile_factor' => $c['capacity']['fragile_factor'], 'wall_mm' => $c['capacity']['wall_mm']]];
 $q = $pdo->prepare('INSERT INTO twc_shop_order_compositions (order_id,created_at,catalog_version,box,composition_json) VALUES (?,UTC_TIMESTAMP(),?,?,?)');
 $q->execute([$orderId, (int)$c['version'], (string)$quote['box'], json_encode($snap, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
}
