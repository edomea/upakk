<?php
declare(strict_types=1);
// Anagrafica da GitHub (contratto prodotti TPS v1, docs/tps/PUBBLICAZIONI.md).
// I prodotti e i box pubblicati da chat e provider stanno nel repository: catalog/products/<id>.json, catalog/boxes/<id>.json,
// foto in catalog/images/. Gli stessi controlli dell'editor dell'e-commerce (catalogProductInput, catalogRecipeInput):
// un file che il modulo rifiuterebbe viene rifiutato anche qui, in CI e sul server.
//  - catalogFilesLoad(): legge e valida tutti i file (nessun database: usato anche in CI)
//  - catalogFilesSnapshot(): istantanea pubblica per la build del sito, uguale a quella che il server pubblicherà
//  - catalogFilesImport(): sul server, porta i file nell'anagrafica senza sovrascrivere le modifiche fatte a mano nell'editor
require_once __DIR__.'/catalog-core.php';

const CATALOG_FILE_CONTRACT = 1;
/** Chiavi ammesse in un file prodotto. Costi, fornitori e note non stanno mai nel repository pubblico: solo nell'editor. */
const CATALOG_FILE_PRODUCT_KEYS = ['contract', 'id', 'status', 'demo', 'kind', 'category', 'ean', 'brand', 'producer', 'origin', 'pack', 'net', 'size_mm', 'gross_g',
 'fragile', 'heat_sensitive', 'stock_mode', 'date_type', 'shelf_life_days', 'min_residual_days', 'price', 'sold_single', 'allergens', 'traces', 'allergens_none',
 'nutrition', 'compliance', 'family', 'alias', 'extra', 'texts', 'images'];
const CATALOG_FILE_BOX_KEYS = ['contract', 'id', 'status', 'demo', 'page', 'serves', 'minutes', 'price', 'bom', 'texts', 'images'];
const CATALOG_FILE_PRIVATE_KEYS = ['supplier', 'supplier_code', 'cost', 'cost_cents', 'units_per_case', 'min_order', 'notes', 'lots', 'stock'];
const CATALOG_FILE_USER = 'github';

final class CatalogFileError extends RuntimeException {
 /** @param array<string,list<string>> $errors file => messaggi */
 public function __construct(public readonly array $errors) { parent::__construct('catalog files'); }
}

/** Euro leggibili dal modulo (690 → "6,90"). */
function catalogFileEuro(mixed $cents): string { return is_int($cents) ? number_format($cents / 100, 2, ',', '') : ''; }

/** Controlli di forma comuni: contratto, chiavi ammesse, dati riservati, regole dei dati di prova. */
function catalogFileShape(array $f, array $allowed, string $kind): array {
 $e = [];
 if (($f['contract'] ?? null) !== CATALOG_FILE_CONTRACT) $e[] = 'contract: deve essere '.CATALOG_FILE_CONTRACT.'.';
 foreach (array_keys($f) as $k) {
  if (in_array($k, CATALOG_FILE_PRIVATE_KEYS, true)) $e[] = "$k: dato riservato, vietato nel repository pubblico (si inserisce solo dall'editor dell'e-commerce).";
  elseif (!in_array($k, $allowed, true) && !str_starts_with((string)$k, '_')) $e[] = "$k: campo sconosciuto nel contratto v1.";
 }
 if (array_key_exists('demo', $f) && !is_bool($f['demo'])) $e[] = 'demo: true o false.';
 if (!empty($f['demo'])) {
  if (!empty($f['price']['confirmed'])) $e[] = 'demo: un prodotto di prova non può avere il prezzo confermato.';
  if ($kind === 'product' && ($f['ean'] ?? null) !== null && !preg_match('/^2\d{12}$/D', (string)$f['ean'])) $e[] = 'ean: nei dati di prova solo codici interni (13 cifre che iniziano con 2) o null, mai codici reali.';
 }
 foreach (['texts' => 'texts', 'alias' => 'alias'] as $k) if (isset($f[$k])) {
  if (!is_array($f[$k]) || ($f[$k] && array_is_list($f[$k]))) { $e[] = "$k: oggetto per lingua."; continue; }
  foreach (array_keys($f[$k]) as $l) if (!in_array($l, CATALOG_LANGS, true)) $e[] = "$k.$l: lingua non prevista (".implode(', ', CATALOG_LANGS).').';
 }
 $texts = $kind === 'product' ? CATALOG_TEXTS : CATALOG_RECIPE_TEXTS;
 foreach (is_array($f['texts'] ?? null) ? $f['texts'] : [] as $l => $t) {
  if (!is_array($t)) { $e[] = "texts.$l: oggetto."; continue; }
  foreach ($t as $k => $v) {
   if (!array_key_exists($k, $texts)) $e[] = "texts.$l.$k: testo non previsto (".implode(', ', array_keys($texts)).').';
   elseif (!is_string($v) && !($k === 'procure' && is_array($v) && array_is_list($v))) $e[] = "texts.$l.$k: testo.";
  }
 }
 if (!is_string($f['texts']['it']['name'] ?? null) || trim($f['texts']['it']['name']) === '') $e[] = 'texts.it.name: il nome in italiano è obbligatorio.';
 if (isset($f['images'])) {
  if (!is_array($f['images']) || !array_is_list($f['images']) || count($f['images']) > CATALOG_MAX_IMAGES) $e[] = 'images: elenco di al massimo '.CATALOG_MAX_IMAGES.' foto.';
  else foreach ($f['images'] as $i) if (!is_string($i) || !preg_match('/^[a-z0-9-]{3,60}-[0-9]{1,2}\.(jpg|png|webp)$/D', $i) || !str_starts_with($i, ($f['id'] ?? '').'-')) $e[] = 'images: nome «<id>-<n>.jpg» (es. '.($f['id'] ?? 'nduja-200').'-1.jpg) in catalog/images/.';
 }
 return $e;
}

/** File prodotto → dati del modulo dell'editor (stessi nomi di catalog-view.php). */
function catalogFileProductForm(array $f): array {
 $t = [];
 foreach ((array)($f['texts'] ?? []) as $l => $x) $t[$l] = (array)$x;
 return ['id' => $f['id'] ?? '', 'status' => $f['status'] ?? 'draft', 'kind' => $f['kind'] ?? 'food', 'category_id' => $f['category'] ?? '', 'ean' => (string)($f['ean'] ?? ''),
  'brand' => $f['brand'] ?? '', 'producer' => $f['producer']['name'] ?? '', 'producer_address' => $f['producer']['address'] ?? '', 'origin' => $f['origin'] ?? '',
  'pack' => $f['pack'] ?? '', 'net_amount' => (string)($f['net']['amount'] ?? ''), 'net_unit' => $f['net']['unit'] ?? 'g',
  'size_l' => (string)($f['size_mm'][0] ?? ''), 'size_w' => (string)($f['size_mm'][1] ?? ''), 'size_h' => (string)($f['size_mm'][2] ?? ''), 'gross_g' => (string)($f['gross_g'] ?? ''),
  'fragile' => !empty($f['fragile']) ? '1' : '', 'heat_sensitive' => !empty($f['heat_sensitive']) ? '1' : '', 'stock_mode' => $f['stock_mode'] ?? '',
  'date_type' => $f['date_type'] ?? '', 'shelf_life_days' => (string)($f['shelf_life_days'] ?? ''), 'min_residual_days' => (string)($f['min_residual_days'] ?? ''),
  'price' => catalogFileEuro($f['price']['cents'] ?? null), 'price_confirmed' => !empty($f['price']['confirmed']) ? '1' : '', 'vat_rate' => (string)($f['price']['vat'] ?? ''),
  'sold_single' => ($f['sold_single'] ?? true) ? '1' : '', 'allergens' => (array)($f['allergens'] ?? []), 'traces' => (array)($f['traces'] ?? []),
  'allergens_none' => !empty($f['allergens_none']) ? '1' : '', 'nutrition' => array_map(fn($v) => is_scalar($v) ? str_replace('.', ',', (string)$v) : '', (array)($f['nutrition'] ?? [])),
  'compliance' => (array)($f['compliance'] ?? []), 'family_ref' => $f['family'] ?? '',
  'alias' => array_map(fn($l) => is_array($l) ? implode(', ', $l) : '', (array)($f['alias'] ?? [])),
  'x' => array_map(fn($v) => is_bool($v) ? ($v ? '1' : '') : (is_scalar($v) ? (string)$v : ''), (array)($f['extra'] ?? [])), 't' => $t];
}

/** File box → dati del modulo delle ricette. */
function catalogFileBoxForm(array $f): array {
 $t = [];
 foreach ((array)($f['texts'] ?? []) as $l => $x) { $x = (array)$x; if (is_array($x['procure'] ?? null)) $x['procure'] = implode("\n", $x['procure']); $t[$l] = $x; }
 return ['id' => $f['id'] ?? '', 'status' => $f['status'] ?? 'draft', 'page_ref' => $f['page'] ?? '', 'serves' => (string)($f['serves'] ?? ''), 'minutes' => (string)($f['minutes'] ?? ''),
  'price' => catalogFileEuro($f['price']['cents'] ?? null), 'price_confirmed' => !empty($f['price']['confirmed']) ? '1' : '',
  'line' => array_map(fn($l) => ['product' => is_array($l) ? (string)($l['sku'] ?? '') : '', 'qty' => is_array($l) ? (string)($l['qty'] ?? '') : ''], is_array($f['bom'] ?? null) ? $f['bom'] : []), 't' => $t];
}

/** Nome con cui la foto del repository viene conservata nell'anagrafica: deterministico (stessa foto → stesso nome). */
function catalogFileImageName(string $id, string $path): string { return $id.'-'.substr(sha1_file($path) ?: '', 0, 12).'.jpg'; }

/**
 * Legge e valida catalog/. Errori di tutti i file insieme (CatalogFileError), così chi pubblica li corregge in una volta.
 * @param array<string,array> $categories categorie disponibili (id => …)
 * @return array{products:array<string,array>,boxes:array<string,array>,demo:array<string,true>,images:array<string,list<array{0:string,1:string}>>}
 */
function catalogFilesLoad(string $dir, array $categories): array {
 $err = []; $products = []; $boxes = []; $demo = []; $images = [];
 $read = function (string $file) use (&$err): ?array {
  $name = 'catalog/'.basename(dirname($file)).'/'.basename($file);
  if (filesize($file) > 200000) { $err[$name][] = 'file troppo grande (massimo 200 KB).'; return null; }
  try { $f = json_decode((string)file_get_contents($file), true, 16, JSON_THROW_ON_ERROR); }
  catch (JsonException $e) { $err[$name][] = 'JSON non valido: '.$e->getMessage(); return null; }
  if (!is_array($f) || array_is_list($f)) { $err[$name][] = 'il file deve contenere un oggetto JSON.'; return null; }
  if (($f['id'] ?? null) !== basename($file, '.json')) $err[$name][] = 'id: deve essere uguale al nome del file ('.basename($file, '.json').').';
  return $f;
 };
 $files = fn(string $sub) => is_dir("$dir/$sub") ? (glob("$dir/$sub/*.json") ?: []) : [];
 foreach ($files('products') as $file) {
  $name = 'catalog/products/'.basename($file);
  if (!($f = $read($file))) continue;
  foreach (catalogFileShape($f, CATALOG_FILE_PRODUCT_KEYS, 'product') as $m) $err[$name][] = $m;
  try { $p = catalogProductInput(catalogFileProductForm($f), $categories, true); }
  catch (CatalogInvalid $e) { foreach ($e->errors as $k => $m) $err[$name][] = "$k: $m"; continue; }
  $imgs = [];
  foreach (is_array($f['images'] ?? null) ? $f['images'] : [] as $i) {
   $path = "$dir/images/$i";
   if (!is_string($i) || !is_file($path)) { $err[$name][] = "images: catalog/images/$i non trovato."; continue; }
   $info = @getimagesize($path);
   if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $info[0] < 600 || $info[1] < 600 || filesize($path) > 4 * 1024 * 1024)
    { $err[$name][] = "images: $i deve essere JPG, PNG o WebP di almeno 600 × 600 pixel e al massimo 4 MB."; continue; }
   $imgs[] = [$i, catalogFileImageName($p['id'], $path)];
  }
  if (isset($err[$name])) continue;
  $p['images'] = array_column($imgs, 1);
  $products[$p['id']] = $p; $images[$p['id']] = $imgs;
  if (!empty($f['demo'])) $demo[$p['id']] = true;
 }
 foreach ($files('boxes') as $file) {
  $name = 'catalog/boxes/'.basename($file);
  if (!($f = $read($file))) continue;
  foreach (catalogFileShape($f, CATALOG_FILE_BOX_KEYS, 'box') as $m) $err[$name][] = $m;
  if (isset($products[$f['id'] ?? ''])) $err[$name][] = 'id: esiste già un prodotto con questo codice.';
  try { $r = catalogRecipeInput(catalogFileBoxForm($f), $products); }
  catch (CatalogInvalid $e) { foreach ($e->errors as $k => $m) $err[$name][] = "$k: $m"; continue; }
  if (isset($err[$name])) continue;
  if (empty($f['demo'])) foreach (array_keys($r['lines']) as $sku) if (isset($demo[$sku])) $err[$name][] = "bom: «{$sku}» è un prodotto di prova, quindi anche il box deve essere demo: true.";
  if (isset($err[$name])) continue;
  $r['images'] = [];
  $boxes[$r['id']] = $r;
  if (!empty($f['demo'])) $demo[$r['id']] = true;
 }
 if ($err) { ksort($err); throw new CatalogFileError($err); }
 return ['products' => $products, 'boxes' => $boxes, 'demo' => $demo, 'images' => $images];
}

/** Categorie predefinite e del sito (site.json), per controllare i file senza database (CI). */
function catalogDefaultCategories(): array {
 $out = [];
 foreach (CATALOG_DEFAULT_CATEGORIES as $i => $c) $out[$c[0]] = ['id' => $c[0], 'sort' => ($i + 1) * 10, 'names' => array_combine(CATALOG_LANGS, array_slice($c, 1)), 'active' => true];
 foreach (catalogSiteConfig()['categories'] as $i => $c) $out[$c['id']] ??= ['id' => $c['id'], 'sort' => 500 + $i * 10, 'names' => $c['names'], 'active' => true];
 return $out;
}

/** In produzione i dati di prova non esistono: né nell'istantanea né nell'anagrafica. */
function catalogFilesForEnv(array $set, string $env): array {
 if ($env !== 'production') return $set;
 foreach (['products', 'boxes', 'images'] as $k) $set[$k] = array_diff_key($set[$k], $set['demo']);
 $set['demo'] = [];
 return $set;
}

/** Istantanea per la build del sito, dai soli file del repository (stesso formato di catalogPublish). */
function catalogFilesSnapshot(string $dir, array $shop, string $env, int $version = 1): array {
 $set = catalogFilesForEnv(catalogFilesLoad($dir, catalogDefaultCategories()), $env);
 $snap = catalogSnapshot(catalogDefaultCategories(), $set['products'], array_map(fn($r) => $r + ['bom_version' => 1], $set['boxes']), $shop, gmdate('c'), $version);
 $snap['_note'] = 'Generato in CI dai file catalog/ del repository (contratto prodotti TPS v1): non modificare a mano.';
 foreach ($snap['products'] as &$p) $p += ['managed' => 'repo'] + (isset($set['demo'][$p['id']]) ? ['demo' => true] : []);
 foreach ($snap['recipes'] as &$r) $r += ['managed' => 'repo'] + (isset($set['demo'][$r['id']]) ? ['demo' => true] : []);
 unset($p, $r);
 return shopCatalogValidate(json_decode(json_encode($snap, JSON_THROW_ON_ERROR), true));
}

/** Confronto fra il prodotto del file e quello nel database, sui soli campi che il file governa. */
function catalogFileSame(array $a, array $b, array $skip): bool {
 $n = function (array $x) use ($skip) { $x = array_diff_key($x, array_flip($skip)); ksort($x); return json_encode($x); };
 return $n($a) === $n($b);
}

/**
 * Porta i file nell'anagrafica del server. Regole (docs/tps/PUBBLICAZIONI.md §4):
 *  - nuovo nel repository → creato; uguale → nulla; cambiato → aggiornato (updated_by "github").
 *  - modificato a mano nell'editor dopo l'ultimo caricamento (updated_by diverso da "github") → NON sovrascritto: conflitto da risolvere nel repository.
 *  - tolto dal repository ma caricato da GitHub → archiviato (mai cancellato: lotti e ordini restano).
 *  - dati riservati (fornitore, costi, note) e lotti restano quelli dell'editor.
 *  - staging: per i prodotti di prova a lotti senza giacenza, un lotto di prova (DEMO-…) per poterli mettere nel carrello.
 * @return array{created:list<string>,updated:list<string>,same:int,archived:list<string>,conflicts:list<string>,demo_lots:list<string>}
 */
function catalogFilesImport(PDO $pdo, string $dir, string $privateDir, string $env, string $today, bool $force = false): array {
 $set = catalogFilesForEnv(catalogFilesLoad($dir, catalogCategories($pdo, true)), $env);
 $out = ['created' => [], 'updated' => [], 'same' => 0, 'archived' => [], 'conflicts' => [], 'demo_lots' => []];
 $mine = fn(?array $row) => $row !== null && str_starts_with((string)$row['updated_by'], CATALOG_FILE_USER);
 $privateKeys = ['supplier', 'supplier_code', 'cost_cents', 'units_per_case', 'min_order', 'notes', 'unit_value_cents'];
 $meta = ['version', 'updated_at', 'updated_by', 'images'];
 foreach ($set['products'] as $id => $p) {
  $row = catalogProduct($pdo, $id);
  $imgs = [];
  foreach ($set['images'][$id] as [$src, $name]) {
   $dst = catalogDir($privateDir, 'media').'/'.$name;
   if (!is_file($dst)) catalogFileImageCopy("$dir/images/$src", $dst);
   $imgs[] = $name;
  }
  if ($row === null) { catalogProductSave($pdo, $p, $imgs, CATALOG_FILE_USER, true); $out['created'][] = $id; continue; }
  if (!$mine($row) && !$force) { if (!catalogFileSame($p, $row, array_merge($privateKeys, $meta, ['id']))) $out['conflicts'][] = $id; continue; }
  $keep = array_intersect_key($row, array_flip($privateKeys));
  $next = $keep + $p;
  if (catalogFileSame($next, $row, $meta) && $row['images'] === $imgs) { $out['same']++; continue; }
  catalogProductSave($pdo, $next, $imgs, CATALOG_FILE_USER, false);
  $out['updated'][] = $id;
 }
 $prods = catalogProducts($pdo);
 foreach ($set['boxes'] as $id => $r) {
  $all = catalogRecipes($pdo); $row = $all[$id] ?? null;
  if ($row === null) { catalogRecipeSave($pdo, $r, CATALOG_FILE_USER, true); $out['created'][] = $id; continue; }
  if (!$mine($row) && !$force) { if (!catalogFileSame($r, $row, array_merge($meta, ['bom_version']))) $out['conflicts'][] = $id; continue; }
  if (catalogFileSame($r, $row, array_merge($meta, ['bom_version']))) { $out['same']++; continue; }
  catalogRecipeSave($pdo, $r, CATALOG_FILE_USER, false);
  $out['updated'][] = $id;
 }
 // Tolti dal repository: archiviati se li aveva caricati GitHub
 foreach ($prods as $id => $row) if (!isset($set['products'][$id]) && $mine($row) && $row['status'] !== 'archived') {
  catalogProductSave($pdo, ['status' => 'archived'] + $row, $row['images'], CATALOG_FILE_USER, false); $out['archived'][] = $id;
 }
 foreach (catalogRecipes($pdo) as $id => $row) if (!isset($set['boxes'][$id]) && $mine($row) && $row['status'] !== 'archived') {
  catalogRecipeSave($pdo, ['status' => 'archived'] + $row, CATALOG_FILE_USER, false); $out['archived'][] = $id;
 }
 if ($env === 'staging') foreach (array_keys($set['demo']) as $id) {
  $p = catalogProduct($pdo, $id);
  if (!$p || $p['stock_mode'] !== 'lots' || $p['status'] !== 'active' || catalogSellable(catalogLots($pdo, $id), $today) > 0) continue;
  $days = max(120, (int)($p['shelf_life_days'] ?? 0));
  $code = 'DEMO-'.str_replace('-', '', $today);
  try {
   catalogLotAdd($pdo, catalogLotInput(['lot_code' => $code, 'expiry' => gmdate('Y-m-d', strtotime("$today 00:00 UTC") + $days * 86400), 'received_at' => $today,
    'qty' => '50', 'supplier_doc' => 'Dati di prova (staging)'], $p, $today)['data'], CATALOG_FILE_USER);
   $out['demo_lots'][] = $id;
  } catch (CatalogInvalid) { /* lotto del giorno già presente */ }
 }
 return $out;
}

/** Copia una foto del repository nell'archivio dell'anagrafica, ridimensionata come quelle caricate dall'editor (max 1600 px, JPG, senza metadati). */
function catalogFileImageCopy(string $src, string $dst): void {
 if (function_exists('imagecreatefromstring') && function_exists('imagejpeg') && ($im = @imagecreatefromstring((string)file_get_contents($src)))) {
  $w = imagesx($im); $h = imagesy($im); $s = min(1, 1600 / max($w, $h));
  $out = imagecreatetruecolor(max(1, (int)round($w * $s)), max(1, (int)round($h * $s)));
  imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
  imagecopyresampled($out, $im, 0, 0, 0, 0, imagesx($out), imagesy($out), $w, $h);
  if (!imagejpeg($out, $dst, 85)) throw new RuntimeException('image write');
 } elseif (!copy($src, $dst)) throw new RuntimeException('image copy');
 chmod($dst, 0600);
}
