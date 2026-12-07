<?php
declare(strict_types=1);
// Anagrafica prodotti uPakk: categorie, prodotti (dati del configuratore, etichetta UE 1169/2011, dati commerciali),
// lotti e scadenze (FEFO, tracciabilità), ricette INT'UPAKK con distinta versionata, pubblicazione verso lo shop.
// La pubblicazione scrive <privata>/catalog/published.json nel formato di backend/commerce/shop.json (solo dati pubblici).
require_once __DIR__.'/../commerce/shop-core.php';

const CATALOG_LANGS = ['it', 'en', 'pl', 'es', 'fr'];
const CATALOG_TEXTS = ['name' => 120, 'variant' => 60, 'desc' => 400, 'format' => 60, 'ingredients' => 2000, 'storage' => 300, 'usage' => 600, 'warnings' => 600, 'materials' => 300];
const CATALOG_RECIPE_TEXTS = ['name' => 120, 'desc' => 400, 'procure' => 600, 'steps' => 3000];
const CATALOG_PACKS = ['busta' => 'Busta', 'sottovuoto' => 'Sottovuoto', 'lattina' => 'Lattina', 'latta' => 'Latta', 'brick' => 'Brick', 'scatola' => 'Scatola', 'carta' => 'Incarto di carta', 'piegata' => 'Tessuto piegato', 'altro' => 'Altro'];
const CATALOG_UNITS = ['g' => 'g', 'ml' => 'ml', 'pz' => 'pezzi'];
const CATALOG_VAT = [4, 5, 10, 22];
const CATALOG_DATE_TYPES = ['tmc' => 'Da consumarsi preferibilmente entro (TMC)', 'scadenza' => 'Da consumarsi entro (scadenza)', 'none' => 'Nessuna data (non alimentare)'];
const CATALOG_COMPLIANCE = ['gpsr' => 'Sicurezza prodotti (GPSR)', 'moca' => 'Contatto con alimenti (MOCA)', 'cpnp' => 'Cosmetico notificato (CPNP)', 'tessile' => 'Etichetta tessile (Reg. 1007/2011)'];
// I 14 allergeni del Reg. UE 1169/2011, allegato II. Etichette nelle lingue del sito.
const CATALOG_ALLERGENS = [
 'glutine' => ['Cereali con glutine', 'Cereals containing gluten', 'Zboża zawierające gluten', 'Cereales con gluten', 'Céréales contenant du gluten'],
 'crostacei' => ['Crostacei', 'Crustaceans', 'Skorupiaki', 'Crustáceos', 'Crustacés'],
 'uova' => ['Uova', 'Eggs', 'Jaja', 'Huevos', 'Œufs'],
 'pesce' => ['Pesce', 'Fish', 'Ryby', 'Pescado', 'Poissons'],
 'arachidi' => ['Arachidi', 'Peanuts', 'Orzeszki ziemne', 'Cacahuetes', 'Arachides'],
 'soia' => ['Soia', 'Soybeans', 'Soja', 'Soja', 'Soja'],
 'latte' => ['Latte', 'Milk', 'Mleko', 'Leche', 'Lait'],
 'frutta_guscio' => ['Frutta a guscio', 'Nuts', 'Orzechy', 'Frutos de cáscara', 'Fruits à coque'],
 'sedano' => ['Sedano', 'Celery', 'Seler', 'Apio', 'Céleri'],
 'senape' => ['Senape', 'Mustard', 'Gorczyca', 'Mostaza', 'Moutarde'],
 'sesamo' => ['Sesamo', 'Sesame', 'Sezam', 'Sésamo', 'Sésame'],
 'solfiti' => ['Anidride solforosa e solfiti', 'Sulphites', 'Dwutlenek siarki i siarczyny', 'Sulfitos', 'Sulfites'],
 'lupini' => ['Lupini', 'Lupin', 'Łubin', 'Altramuces', 'Lupin'],
 'molluschi' => ['Molluschi', 'Molluscs', 'Mięczaki', 'Moluscos', 'Mollusques'],
];
const CATALOG_NUTRITION = ['energy_kj' => 'Energia (kJ)', 'energy_kcal' => 'Energia (kcal)', 'fat' => 'Grassi (g)', 'saturates' => 'di cui acidi grassi saturi (g)', 'carbs' => 'Carboidrati (g)', 'sugars' => 'di cui zuccheri (g)', 'fibre' => 'Fibre (g, facoltativo)', 'protein' => 'Proteine (g)', 'salt' => 'Sale (g)'];
const CATALOG_NUTRITION_REQUIRED = ['energy_kj', 'energy_kcal', 'fat', 'saturates', 'carbs', 'sugars', 'protein', 'salt'];
const CATALOG_DEFAULT_CATEGORIES = [
 ['pasta', 'Pasta', 'Pasta', 'Makaron', 'Pasta', 'Pâtes'], ['conserve', 'Conserve', 'Preserves', 'Przetwory', 'Conservas', 'Conserves'],
 ['condimenti', 'Olio e condimenti', 'Oil and dressings', 'Oliwa i dodatki', 'Aceite y condimentos', 'Huile et condiments'],
 ['spezie', 'Spezie e sale', 'Spices and salt', 'Przyprawy i sól', 'Especias y sal', 'Épices et sel'],
 ['forno', 'Forno', 'Bakery', 'Pieczywo', 'Horno', 'Boulangerie'], ['salumi', 'Salumi', 'Cured meats', 'Wędliny', 'Embutidos', 'Charcuterie'],
 ['dolci', 'Dolci', 'Sweets', 'Słodycze', 'Dulces', 'Douceurs'], ['casa', 'Casa e artigianato', 'Home and crafts', 'Dom i rękodzieło', 'Casa y artesanía', 'Maison et artisanat'],
 ['tessili', 'Tessili', 'Textiles', 'Tekstylia', 'Textiles', 'Textiles'], ['cosmetica', 'Cosmetica naturale', 'Natural cosmetics', 'Kosmetyki naturalne', 'Cosmética natural', 'Cosmétique naturelle'],
];
/** Un lotto è vendibile solo se scade oltre questo margine (tempo di spedizione e ritiro). */
const CATALOG_SELL_MARGIN_DAYS = 30;
const CATALOG_EXPIRY_ALERT_DAYS = 60;
const CATALOG_MAX_IMAGES = 4;

final class CatalogInvalid extends InvalidArgumentException {
 /** @param array<string,string> $errors campo => messaggio */
 public function __construct(public readonly array $errors) { parent::__construct('catalog input'); }
}

function catalogSchema(PDO $pdo): void {
 $pdo->exec("CREATE TABLE IF NOT EXISTS twc_cat_categories (
  id VARCHAR(40) PRIMARY KEY, sort SMALLINT NOT NULL DEFAULT 0, names_json TEXT NOT NULL, active TINYINT(1) NOT NULL DEFAULT 1, updated_at DATETIME NOT NULL
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $pdo->exec("CREATE TABLE IF NOT EXISTS twc_cat_products (
  id VARCHAR(60) PRIMARY KEY, ean VARCHAR(14) NULL, status ENUM('draft','active','archived') NOT NULL DEFAULT 'draft',
  category_id VARCHAR(40) NOT NULL, kind ENUM('food','nonfood') NOT NULL, brand VARCHAR(120) NOT NULL DEFAULT '',
  producer VARCHAR(160) NOT NULL DEFAULT '', producer_address VARCHAR(255) NOT NULL DEFAULT '', origin VARCHAR(120) NOT NULL DEFAULT '',
  pack VARCHAR(20) NOT NULL, net_amount INT UNSIGNED NULL, net_unit VARCHAR(4) NOT NULL DEFAULT 'g',
  size_l SMALLINT UNSIGNED NULL, size_w SMALLINT UNSIGNED NULL, size_h SMALLINT UNSIGNED NULL, gross_g INT UNSIGNED NULL,
  fragile TINYINT(1) NOT NULL DEFAULT 0, heat_sensitive TINYINT(1) NOT NULL DEFAULT 0, stock_mode ENUM('lots','free') NOT NULL DEFAULT 'lots',
  date_type ENUM('tmc','scadenza','none') NOT NULL DEFAULT 'tmc', shelf_life_days SMALLINT UNSIGNED NULL, min_residual_days SMALLINT UNSIGNED NULL,
  price_cents INT UNSIGNED NULL, price_confirmed TINYINT(1) NOT NULL DEFAULT 0, vat_rate TINYINT UNSIGNED NOT NULL DEFAULT 10,
  cost_cents INT UNSIGNED NULL, supplier VARCHAR(160) NOT NULL DEFAULT '', supplier_code VARCHAR(60) NOT NULL DEFAULT '',
  units_per_case SMALLINT UNSIGNED NULL, min_order VARCHAR(60) NOT NULL DEFAULT '', sold_single TINYINT(1) NOT NULL DEFAULT 1,
  allergens VARCHAR(255) NOT NULL DEFAULT '', traces VARCHAR(255) NOT NULL DEFAULT '', allergens_none TINYINT(1) NOT NULL DEFAULT 0,
  nutrition_json TEXT NOT NULL, compliance VARCHAR(120) NOT NULL DEFAULT '', unit_value_cents INT UNSIGNED NULL,
  texts_json MEDIUMTEXT NOT NULL, images_json TEXT NOT NULL, notes TEXT NOT NULL,
  family_ref VARCHAR(80) NOT NULL DEFAULT '', alias_json TEXT NULL, extra_json TEXT NULL,
  version INT UNSIGNED NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, updated_by VARCHAR(80) NOT NULL DEFAULT '',
  KEY ix_cat (category_id), KEY ix_status (status)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $pdo->exec("CREATE TABLE IF NOT EXISTS twc_cat_lots (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, product_id VARCHAR(60) NOT NULL, lot_code VARCHAR(40) NOT NULL,
  expiry DATE NULL, received_at DATE NOT NULL, qty_received INT UNSIGNED NOT NULL, qty_available INT UNSIGNED NOT NULL,
  supplier_doc VARCHAR(60) NOT NULL DEFAULT '', cost_cents INT UNSIGNED NULL, status ENUM('ok','blocked','recalled') NOT NULL DEFAULT 'ok',
  notes VARCHAR(255) NOT NULL DEFAULT '', created_at DATETIME NOT NULL, created_by VARCHAR(80) NOT NULL DEFAULT '',
  UNIQUE KEY ux_lot (product_id, lot_code), KEY ix_fefo (product_id, status, expiry)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $pdo->exec("CREATE TABLE IF NOT EXISTS twc_cat_lot_moves (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, lot_id BIGINT UNSIGNED NOT NULL, created_at DATETIME NOT NULL, created_by VARCHAR(80) NOT NULL,
  kind VARCHAR(20) NOT NULL, delta INT NOT NULL, reason VARCHAR(200) NOT NULL DEFAULT '', KEY ix_lot (lot_id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $pdo->exec("CREATE TABLE IF NOT EXISTS twc_cat_recipes (
  id VARCHAR(60) PRIMARY KEY, status ENUM('draft','active','archived') NOT NULL DEFAULT 'draft', serves TINYINT UNSIGNED NOT NULL,
  minutes SMALLINT UNSIGNED NOT NULL, price_cents INT UNSIGNED NULL, price_confirmed TINYINT(1) NOT NULL DEFAULT 0,
  bom_version INT UNSIGNED NOT NULL DEFAULT 1, texts_json MEDIUMTEXT NOT NULL, images_json TEXT NOT NULL, page_ref VARCHAR(80) NOT NULL DEFAULT '',
  version INT UNSIGNED NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, updated_by VARCHAR(80) NOT NULL DEFAULT ''
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $pdo->exec("CREATE TABLE IF NOT EXISTS twc_cat_recipe_lines (
  recipe_id VARCHAR(60) NOT NULL, product_id VARCHAR(60) NOT NULL, qty SMALLINT UNSIGNED NOT NULL, sort TINYINT UNSIGNED NOT NULL,
  PRIMARY KEY (recipe_id, product_id), KEY ix_product (product_id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 // Contratto prodotti TPS v1 (collegamenti con il sito e campi del sito): colonne aggiunte alle tabelle già esistenti.
 // I nomi provvisori del 06/12/2026 (dispensa_ref, recipe_ref) vengono rinominati.
 $has = fn(string $t, string $c): bool => (bool)$pdo->query("SHOW COLUMNS FROM $t LIKE '$c'")->fetch();
 foreach ([['twc_cat_products', 'dispensa_ref', 'family_ref'], ['twc_cat_recipes', 'recipe_ref', 'page_ref']] as [$t, $old, $new])
  if ($has($t, $old) && !$has($t, $new)) $pdo->exec("ALTER TABLE $t CHANGE COLUMN $old $new VARCHAR(80) NOT NULL DEFAULT ''");
 foreach ([['twc_cat_products', 'family_ref', "VARCHAR(80) NOT NULL DEFAULT '' AFTER notes"], ['twc_cat_products', 'alias_json', 'TEXT NULL AFTER family_ref'],
  ['twc_cat_products', 'extra_json', 'TEXT NULL AFTER alias_json'], ['twc_cat_recipes', 'page_ref', "VARCHAR(80) NOT NULL DEFAULT '' AFTER images_json"]] as [$t, $c, $def])
  if (!$has($t, $c)) $pdo->exec("ALTER TABLE $t ADD COLUMN $c $def");
 // Categorie del sito (site.json): aggiunte se mancano, mai modificate (nomi e ordine si cambiano dall'editor).
 $q = $pdo->prepare('INSERT IGNORE INTO twc_cat_categories (id,sort,names_json,active,updated_at) VALUES (?,?,?,1,UTC_TIMESTAMP())');
 foreach (catalogSiteConfig()['categories'] as $i => $c) $q->execute([$c['id'], 500 + $i * 10, json_encode($c['names'], JSON_UNESCAPED_UNICODE)]);
 if ((int)$pdo->query('SELECT COUNT(*) FROM twc_cat_categories')->fetchColumn() === count(catalogSiteConfig()['categories'])) {
  $q = $pdo->prepare('INSERT IGNORE INTO twc_cat_categories (id,sort,names_json,active,updated_at) VALUES (?,?,?,1,UTC_TIMESTAMP())');
  foreach (CATALOG_DEFAULT_CATEGORIES as $i => $c) $q->execute([$c[0], ($i + 1) * 10, json_encode(array_combine(CATALOG_LANGS, array_slice($c, 1)), JSON_UNESCAPED_UNICODE)]);
 }
}

// ---------- Input e validazione (funzioni pure, testate in tests/catalog.php) ----------

function catalogStr(mixed $v, int $max): string {
 $s = is_string($v) ? trim(str_replace("\r\n", "\n", $v)) : '';
 return preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', '', $s) ?? '';
}
function catalogInt(mixed $v): ?int {
 if (is_int($v)) return $v;
 if (!is_string($v) || ($v = trim($v)) === '') return null;
 return preg_match('/^-?\d{1,9}$/D', $v) ? (int)$v : PHP_INT_MIN;
}
/** Euro scritti come "4,50" o "4.50" → centesimi; null se vuoto; PHP_INT_MIN se non valido. */
function catalogCents(mixed $v): ?int {
 if (!is_string($v) || ($v = trim(str_replace(['€', ' '], '', $v))) === '') return null;
 if (!preg_match('/^(\d{1,6})(?:[.,](\d{1,2}))?$/D', $v, $m)) return PHP_INT_MIN;
 return (int)$m[1] * 100 + (int)str_pad($m[2] ?? '0', 2, '0');
}
function catalogDecimal(mixed $v): ?float {
 if (!is_string($v) || ($v = trim($v)) === '') return null;
 $v = str_replace(',', '.', $v);
 return preg_match('/^\d{1,4}(?:\.\d{1,2})?$/D', $v) ? (float)$v : -1.0;
}
function catalogGtinValid(string $g): bool {
 if (!preg_match('/^(\d{8}|\d{12,14})$/D', $g)) return false;
 $d = array_map('intval', str_split($g)); $check = array_pop($d); $sum = 0;
 foreach (array_reverse($d) as $i => $n) $sum += $n * ($i % 2 === 0 ? 3 : 1);
 return (10 - $sum % 10) % 10 === $check;
}
function catalogSlugValid(string $id): bool { return (bool)preg_match('/^[a-z0-9](?:[a-z0-9-]{1,58})[a-z0-9]$/D', $id); }
function catalogCodes(mixed $v, array $allowed): array {
 $v = is_array($v) ? $v : [];
 return array_values(array_filter(array_keys($allowed), fn($k) => in_array($k, $v, true)));
}

/** Testi per lingua da t[lang][campo]; l'italiano è la lingua di base. */
function catalogTextsInput(mixed $raw, array $fields, array &$err): array {
 $out = [];
 foreach (CATALOG_LANGS as $l) foreach ($fields as $f => $max) {
  $v = catalogStr($raw[$l][$f] ?? '', $max);
  if (mb_strlen($v) > $max) { $err["t_{$l}_{$f}"] = "Testo troppo lungo ($f, $l): massimo $max caratteri."; $v = mb_substr($v, 0, $max); }
  if ($v !== '') $out[$l][$f] = $v;
 }
 if (($out['it']['name'] ?? '') === '') $err['t_it_name'] = 'Il nome in italiano è obbligatorio.';
 return $out;
}

/**
 * Normalizza e valida il modulo prodotto. Lancia CatalogInvalid con tutti gli errori del modulo.
 * @param array<string,true> $categories categorie esistenti
 */
/**
 * Configurazione dell'anagrafica del sito (backend/catalog/site.json): significato dei collegamenti e campi aggiuntivi.
 * Senza file valgono i soli campi standard.
 * @return array{family:array,bundle:array,fields:list<array>}
 */
function catalogSiteConfig(?string $file = null): array {
 static $cache = [];
 $file ??= __DIR__.'/site.json';
 if (isset($cache[$file])) return $cache[$file];
 $c = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
 $c = is_array($c) ? $c : [];
 $fields = [];
 foreach (is_array($c['fields'] ?? null) ? $c['fields'] : [] as $f) {
  if (!is_array($f) || !preg_match('/^[a-z][a-z0-9_]{1,30}$/D', (string)($f['key'] ?? '')) || !in_array($f['type'] ?? '', ['text', 'int', 'select', 'bool'], true)) throw new RuntimeException('catalog site field');
  $fields[] = $f + ['label' => $f['key'], 'public' => false];
 }
 $cats = [];
 foreach (is_array($c['categories'] ?? null) ? $c['categories'] : [] as $k) {
  if (!is_array($k) || !preg_match('/^[a-z][a-z0-9-]{1,39}$/D', (string)($k['id'] ?? '')) || !is_string($k['names']['it'] ?? null)) throw new RuntimeException('catalog site category');
  $cats[] = ['id' => $k['id'], 'names' => array_intersect_key((array)$k['names'], array_flip(CATALOG_LANGS))];
 }
 return $cache[$file] = ['categories' => $cats, 'family' => (array)($c['family'] ?? []) + ['label' => 'Pagina della famiglia', 'type' => ''],
  'bundle' => (array)($c['bundle'] ?? []) + ['label' => 'Pagina da cui nasce il box', 'page_type' => ''], 'fields' => $fields];
}

/** Riferimento a una pagina del sito (famiglia del prodotto, pagina del box): slug o vuoto. */
function catalogRefInput(mixed $v, string $key, string $label, array &$err): string {
 $r = strtolower(catalogStr($v ?? '', 80));
 if ($r !== '' && !preg_match('/^[a-z0-9-]{2,80}$/D', $r)) $err[$key] = "$label: solo lettere minuscole, numeri e trattini (lo slug italiano della pagina, es. nduja).";
 return $r;
}

/** Campi aggiuntivi del sito (site.json → fields). Valori vuoti omessi. */
function catalogExtraInput(mixed $raw, array &$err): array {
 $out = [];
 foreach (catalogSiteConfig()['fields'] as $f) {
  $k = $f['key']; $v = is_array($raw) ? ($raw[$k] ?? null) : null;
  if ($f['type'] === 'bool') { if (!empty($v)) $out[$k] = true; continue; }
  $v = catalogStr(is_scalar($v) ? (string)$v : '', 600);
  if ($v === '') { if (!empty($f['required'])) $err['x_'.$k] = $f['label'].': obbligatorio.'; continue; }
  if ($f['type'] === 'int') {
   $n = catalogInt($v);
   if ($n === null || $n === PHP_INT_MIN || $n < (int)($f['min'] ?? PHP_INT_MIN) || $n > (int)($f['max'] ?? PHP_INT_MAX)) { $err['x_'.$k] = $f['label'].': numero non valido.'; continue; }
   $out[$k] = $n;
  } elseif ($f['type'] === 'select') {
   if (!array_key_exists($v, (array)($f['options'] ?? []))) { $err['x_'.$k] = $f['label'].': scegli un valore dall\'elenco.'; continue; }
   $out[$k] = $v;
  } else {
   if (mb_strlen($v) > (int)($f['max'] ?? 300) || preg_match('/[<>]/', $v)) { $err['x_'.$k] = $f['label'].': testo troppo lungo o con < >.'; continue; }
   $out[$k] = $v;
  }
 }
 return $out;
}

/** Nomi con cui la variante compare nei testi del sito, per lingua: una riga o virgole. Max 8 per lingua, 3–60 caratteri. */
function catalogAliasInput(mixed $raw, array &$err): array {
 $out = [];
 foreach (CATALOG_LANGS as $l) {
  $v = is_array($raw) ? catalogStr($raw[$l] ?? '', 600) : '';
  $list = array_values(array_unique(array_filter(array_map('trim', preg_split('/[,\n]+/', $v) ?: []), fn($a) => $a !== '')));
  if (!$list) continue;
  if (count($list) > 8) { $err['alias_'.$l] = 'Nomi nei testi: al massimo 8 per lingua.'; continue; }
  foreach ($list as $a) if (mb_strlen($a) < 3 || mb_strlen($a) > 60 || preg_match('/[<>&"\\\\\x{00}-\x{1f}]/u', $a)) { $err['alias_'.$l] = 'Nomi nei testi: da 3 a 60 caratteri, senza simboli < > & ".'; continue 2; }
  $out[$l] = $list;
 }
 return $out;
}

function catalogProductInput(array $in, array $categories, bool $isNew): array {
 $err = [];
 $id = catalogStr($in['id'] ?? '', 60);
 if (!catalogSlugValid($id)) $err['id'] = 'Codice prodotto: 3–60 caratteri, solo lettere minuscole, numeri e trattini (es. nduja-200).';
 $ean = preg_replace('/\s+/', '', catalogStr($in['ean'] ?? '', 20)) ?? '';
 if ($ean !== '' && !catalogGtinValid($ean)) $err['ean'] = 'Codice a barre EAN/GTIN non valido (8, 12, 13 o 14 cifre con cifra di controllo).';
 $status = in_array($in['status'] ?? '', ['draft', 'active', 'archived'], true) ? $in['status'] : 'draft';
 $kind = ($in['kind'] ?? '') === 'nonfood' ? 'nonfood' : 'food';
 $cat = catalogStr($in['category_id'] ?? '', 40);
 if (!isset($categories[$cat])) $err['category_id'] = 'Scegli una categoria.';
 $pack = array_key_exists($in['pack'] ?? '', CATALOG_PACKS) ? $in['pack'] : '';
 if ($pack === '') $err['pack'] = 'Scegli il tipo di confezione.';
 $int = function (string $k, int $min, int $max, string $label) use ($in, &$err): ?int {
  $v = catalogInt($in[$k] ?? '');
  if ($v !== null && ($v < $min || $v > $max)) { $err[$k] = "$label: valore tra $min e $max."; return null; }
  return $v;
 };
 $p = [
  'id' => $id, 'ean' => $ean === '' ? null : $ean, 'status' => $status, 'category_id' => $cat, 'kind' => $kind,
  'brand' => mb_substr(catalogStr($in['brand'] ?? '', 120), 0, 120), 'producer' => mb_substr(catalogStr($in['producer'] ?? '', 160), 0, 160),
  'producer_address' => mb_substr(catalogStr($in['producer_address'] ?? '', 255), 0, 255), 'origin' => mb_substr(catalogStr($in['origin'] ?? '', 120), 0, 120),
  'pack' => $pack, 'net_amount' => $int('net_amount', 1, 100000, 'Quantità netta'), 'net_unit' => array_key_exists($in['net_unit'] ?? '', CATALOG_UNITS) ? $in['net_unit'] : 'g',
  'size_l' => $int('size_l', 1, 2000, 'Lunghezza (mm)'), 'size_w' => $int('size_w', 1, 2000, 'Larghezza (mm)'), 'size_h' => $int('size_h', 1, 2000, 'Altezza (mm)'),
  'gross_g' => $int('gross_g', 1, 30000, 'Peso lordo (g)'),
  'fragile' => !empty($in['fragile']), 'heat_sensitive' => !empty($in['heat_sensitive']),
  'stock_mode' => ($in['stock_mode'] ?? '') === 'free' ? 'free' : (($in['stock_mode'] ?? '') === 'lots' ? 'lots' : ($kind === 'food' ? 'lots' : 'free')),
  'date_type' => array_key_exists($in['date_type'] ?? '', CATALOG_DATE_TYPES) ? $in['date_type'] : ($kind === 'food' ? 'tmc' : 'none'),
  'shelf_life_days' => $int('shelf_life_days', 1, 3650, 'Durata dalla produzione (giorni)'), 'min_residual_days' => $int('min_residual_days', 0, 3650, 'Vita residua minima all\'arrivo (giorni)'),
  'price_confirmed' => !empty($in['price_confirmed']), 'vat_rate' => in_array((int)($in['vat_rate'] ?? 0), CATALOG_VAT, true) ? (int)$in['vat_rate'] : 10,
  'supplier' => mb_substr(catalogStr($in['supplier'] ?? '', 160), 0, 160), 'supplier_code' => mb_substr(catalogStr($in['supplier_code'] ?? '', 60), 0, 60),
  'units_per_case' => $int('units_per_case', 1, 10000, 'Pezzi per cartone'), 'min_order' => mb_substr(catalogStr($in['min_order'] ?? '', 60), 0, 60),
  'sold_single' => !empty($in['sold_single']),
  'allergens' => catalogCodes($in['allergens'] ?? [], CATALOG_ALLERGENS), 'traces' => catalogCodes($in['traces'] ?? [], CATALOG_ALLERGENS),
  'allergens_none' => !empty($in['allergens_none']), 'compliance' => catalogCodes($in['compliance'] ?? [], CATALOG_COMPLIANCE),
  'notes' => mb_substr(catalogStr($in['notes'] ?? '', 2000), 0, 2000),
 ];
 $p['family_ref'] = catalogRefInput($in['family_ref'] ?? '', 'family_ref', catalogSiteConfig()['family']['label'], $err);
 $p['alias'] = catalogAliasInput($in['alias'] ?? [], $err);
 $p['extra'] = catalogExtraInput($in['x'] ?? [], $err);
 foreach (['price_cents' => 'Prezzo di vendita', 'cost_cents' => 'Costo d\'acquisto', 'unit_value_cents' => 'Valore unitario'] as $k => $label) {
  $c = catalogCents($in[str_replace('_cents', '', $k)] ?? '');
  if ($c === PHP_INT_MIN || ($c !== null && ($c < 0 || $c > 10000000))) { $err[$k] = "$label: scrivi un importo in euro, es. 4,50."; $c = null; }
  $p[$k] = $c;
 }
 if ($p['price_cents'] !== null && $p['price_cents'] < 50) $err['price_cents'] = 'Prezzo di vendita: almeno 0,50 €.';
 $nut = [];
 foreach (CATALOG_NUTRITION as $k => $label) {
  $v = catalogDecimal($in['nutrition'][$k] ?? '');
  if ($v !== null && ($v < 0 || $v > ($k === 'energy_kj' ? 4000 : ($k === 'energy_kcal' ? 1000 : 100)))) { $err["nutrition_$k"] = "$label: valore non valido."; continue; }
  if ($v !== null) $nut[$k] = $v;
 }
 if (isset($nut['saturates'], $nut['fat']) && $nut['saturates'] > $nut['fat']) $err['nutrition_saturates'] = 'I grassi saturi non possono superare i grassi totali.';
 if (isset($nut['sugars'], $nut['carbs']) && $nut['sugars'] > $nut['carbs']) $err['nutrition_sugars'] = 'Gli zuccheri non possono superare i carboidrati.';
 $p['nutrition'] = $nut;
 if ($p['allergens_none'] && $p['allergens']) $err['allergens'] = 'Hai indicato allergeni e anche "nessun allergene": scegli una delle due.';
 $p['texts'] = catalogTextsInput($in['t'] ?? [], CATALOG_TEXTS, $err);
 if ($p['kind'] === 'nonfood') { $p['allergens'] = []; $p['traces'] = []; $p['allergens_none'] = false; $p['nutrition'] = []; }
 if ($p['status'] === 'active') foreach (catalogCompleteness($p + ['images' => []])['blocking'] as $k => $msg) $err['active_'.$k] = 'Per mettere il prodotto in vendita: '.$msg;
 if ($err) throw new CatalogInvalid($err);
 return $p;
}

/**
 * Cosa manca al prodotto. blocking: impedisce lo stato "Attivo" (configuratore ed etichetta obbligatoria);
 * warnings: da completare ma non bloccanti (traduzioni, foto, prezzo da confermare).
 * @return array{blocking:array<string,string>,warnings:array<string,string>}
 */
function catalogCompleteness(array $p): array {
 $b = []; $w = []; $t = $p['texts'] ?? [];
 if (!$p['size_l'] || !$p['size_w'] || !$p['size_h']) $b['size'] = 'misure della confezione (L × P × H in mm).';
 if (!$p['gross_g']) $b['gross'] = 'peso lordo in grammi.';
 if ($p['price_cents'] === null) $b['price'] = 'prezzo di vendita.';
 if (($t['it']['format'] ?? '') === '') $w['format'] = 'formato visibile al cliente (es. "busta da 500 g").';
 if (!$p['net_amount']) $b['net'] = 'quantità netta.';
 if ($p['producer'] === '') $b['producer'] = 'nome del produttore (o di chi immette in commercio).';
 if ($p['kind'] === 'food') {
  if (($t['it']['ingredients'] ?? '') === '') $b['ingredients'] = 'elenco ingredienti in italiano.';
  if (!$p['allergens'] && !$p['allergens_none']) $b['allergens'] = 'allergeni: seleziona quelli presenti oppure "nessun allergene".';
  $missing = array_diff(CATALOG_NUTRITION_REQUIRED, array_keys($p['nutrition'] ?? []));
  if ($missing) $b['nutrition'] = 'dichiarazione nutrizionale completa (energia, grassi, saturi, carboidrati, zuccheri, proteine, sale).';
  if ($p['date_type'] === 'none') $b['date'] = 'tipo di data (TMC o scadenza).';
  if ($p['producer_address'] === '') $b['address'] = 'indirizzo del produttore.';
  if ($p['min_residual_days'] === null) $w['residual'] = 'vita residua minima all\'arrivo (il sourcing chiede almeno 270 giorni).';
  if (($t['it']['storage'] ?? '') === '') $w['storage'] = 'modalità di conservazione.';
 } else {
  if (($t['it']['materials'] ?? '') === '') $w['materials'] = 'materiali e composizione.';
  if (!$p['compliance']) $w['compliance'] = 'conformità del produttore (GPSR, MOCA, CPNP o etichetta tessile).';
 }
 if (!$p['price_confirmed']) $w['price_confirmed'] = 'prezzo da confermare: in produzione il prodotto non è in vendita.';
 if (empty($p['images'])) $w['images'] = 'almeno una foto del prodotto.';
 foreach (['en', 'pl'] as $l) if (($t[$l]['name'] ?? '') === '' || ($p['kind'] === 'food' && ($t[$l]['ingredients'] ?? '') === '')) $w['lang_'.$l] = 'testi in '.strtoupper($l).' (nome'.($p['kind'] === 'food' ? ' e ingredienti, da far rileggere a un madrelingua' : '').').';
 if (($p['fragile'] ?? false) && $p['kind'] === 'food' && in_array($p['pack'], ['altro'], true)) $w['pack'] = 'confezione fragile: preferire latta, busta o sottovuoto.';
 return ['blocking' => $b, 'warnings' => $w];
}

/** Volume stimato e pacco più piccolo che contiene una confezione, con i parametri dello shop. */
function catalogFitInfo(array $p, array $shop): ?array {
 if (!$p['size_l'] || !$p['size_w'] || !$p['size_h']) return null;
 $item = ['size_mm' => [(int)$p['size_l'], (int)$p['size_w'], (int)$p['size_h']], 'fragile' => (bool)$p['fragile']];
 $ml = shopItemMl($item, $shop); $box = null;
 foreach (SHOP_BOX_ORDER as $b) { $in = shopBoxInner($shop, $b, 'IT'); if (shopFitsDims($item['size_mm'], $in['dims'])) { $box = $b; break; } }
 $xl = shopBoxInner($shop, 'XL', 'IT');
 return ['ml' => $ml, 'box' => $box, 'per_xl' => $ml > 0 ? intdiv($xl['usable_ml'], $ml) : 0];
}

function catalogLotInput(array $in, array $product, string $today): array {
 $err = [];
 $code = catalogStr($in['lot_code'] ?? '', 40);
 if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9 .\/_-]{0,39}$/D', $code)) $err['lot_code'] = 'Lotto: 1–40 caratteri (lettere, numeri, spazio, . / _ -).';
 $date = fn(string $k) => ($v = catalogStr($in[$k] ?? '', 10)) !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $v) && checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4)) ? $v : null;
 $received = $date('received_at') ?? $today;
 if ($received > $today) $err['received_at'] = 'La data di arrivo non può essere nel futuro.';
 $expiry = $date('expiry');
 if ($product['date_type'] !== 'none' && $expiry === null) $err['expiry'] = 'Scrivi la data di scadenza o TMC del lotto.';
 if ($expiry !== null && $expiry <= $received) $err['expiry'] = 'La scadenza deve essere successiva all\'arrivo.';
 $qty = catalogInt($in['qty'] ?? '');
 if ($qty === null || $qty < 1 || $qty > 100000) $err['qty'] = 'Quantità ricevuta: numero di pezzi tra 1 e 100000.';
 $cost = catalogCents($in['cost'] ?? '');
 if ($cost === PHP_INT_MIN) { $err['cost'] = 'Costo: importo in euro, es. 2,10.'; $cost = null; }
 if ($err) throw new CatalogInvalid($err);
 $warn = [];
 if ($expiry !== null && $product['min_residual_days'] !== null) {
  $days = (int)((strtotime($expiry.' 00:00 UTC') - strtotime($received.' 00:00 UTC')) / 86400);
  if ($days < (int)$product['min_residual_days']) $warn[] = "Vita residua all'arrivo di $days giorni, sotto il minimo di {$product['min_residual_days']}.";
 }
 return ['data' => ['product_id' => $product['id'], 'lot_code' => $code, 'expiry' => $product['date_type'] === 'none' ? $expiry : $expiry, 'received_at' => $received, 'qty' => $qty,
  'supplier_doc' => mb_substr(catalogStr($in['supplier_doc'] ?? '', 60), 0, 60), 'cost_cents' => $cost, 'notes' => mb_substr(catalogStr($in['notes'] ?? '', 255), 0, 255)], 'warnings' => $warn];
}

/** Ordine di prelievo: prima ciò che scade prima (FEFO); a parità, il lotto arrivato prima. Esclusi bloccati, richiamati, esauriti. */
function catalogFefo(array $lots): array {
 $ok = array_values(array_filter($lots, fn($l) => $l['status'] === 'ok' && (int)$l['qty_available'] > 0));
 usort($ok, fn($a, $b) => [$a['expiry'] === null ? '9999-12-31' : $a['expiry'], $a['received_at'], (int)$a['id']] <=> [$b['expiry'] === null ? '9999-12-31' : $b['expiry'], $b['received_at'], (int)$b['id']]);
 return $ok;
}

/** Lotti da cui prelevare per una spedizione: ordine FEFO, esclusi quelli che scadono entro il margine di spedizione. */
function catalogPickOrder(array $lots, string $today): array {
 $limit = gmdate('Y-m-d', strtotime($today.' 00:00 UTC') + CATALOG_SELL_MARGIN_DAYS * 86400);
 return array_values(array_filter(catalogFefo($lots), fn($l) => $l['expiry'] === null || $l['expiry'] >= $limit));
}

/** Pezzi vendibili: lotti ok, non scaduti entro il margine di spedizione. */
function catalogSellable(array $lots, string $today): int {
 return array_sum(array_map(fn($l) => (int)$l['qty_available'], catalogPickOrder($lots, $today)));
}

function catalogRecipeInput(array $in, array $products): array {
 $err = [];
 $id = catalogStr($in['id'] ?? '', 60);
 if (!catalogSlugValid($id)) $err['id'] = 'Codice ricetta: 3–60 caratteri, lettere minuscole, numeri e trattini.';
 $r = ['id' => $id, 'status' => in_array($in['status'] ?? '', ['draft', 'active', 'archived'], true) ? $in['status'] : 'draft',
  'serves' => catalogInt($in['serves'] ?? ''), 'minutes' => catalogInt($in['minutes'] ?? ''), 'price_confirmed' => !empty($in['price_confirmed'])];
 $r['page_ref'] = catalogRefInput($in['page_ref'] ?? '', 'page_ref', catalogSiteConfig()['bundle']['label'], $err);
 if ($r['serves'] === null || $r['serves'] < 1 || $r['serves'] > 20) $err['serves'] = 'Persone: da 1 a 20.';
 if ($r['minutes'] === null || $r['minutes'] < 1 || $r['minutes'] > 600) $err['minutes'] = 'Tempo: da 1 a 600 minuti.';
 $c = catalogCents($in['price'] ?? '');
 if ($c === PHP_INT_MIN || ($c !== null && $c < 50)) { $err['price_cents'] = 'Prezzo: importo in euro, almeno 0,50.'; $c = null; }
 $r['price_cents'] = $c;
 $lines = [];
 foreach (is_array($in['line'] ?? null) ? $in['line'] : [] as $row) {
  $pid = is_array($row) ? catalogStr($row['product'] ?? '', 60) : '';
  if ($pid === '') continue;
  $q = catalogInt($row['qty'] ?? '1');
  if (!isset($products[$pid])) { $err['line_'.$pid] = "Prodotto «{$pid}» non trovato."; continue; }
  if ($q === null || $q < 1 || $q > 20) { $err['line_'.$pid] = "Quantità di «{$pid}»: da 1 a 20."; continue; }
  if (isset($lines[$pid])) { $err['line_'.$pid] = "«{$pid}» compare due volte: somma le quantità in una riga."; continue; }
  $lines[$pid] = $q;
 }
 if (!$lines) $err['lines'] = 'Una ricetta deve avere almeno un prodotto nel pacco.';
 if (count($lines) > 20) $err['lines'] = 'Massimo 20 prodotti per ricetta.';
 $r['lines'] = $lines;
 $r['texts'] = catalogTextsInput($in['t'] ?? [], CATALOG_RECIPE_TEXTS, $err);
 if ($r['status'] === 'active') {
  if ($r['price_cents'] === null) $err['active_price'] = 'Per attivare la ricetta serve il prezzo.';
  foreach ($lines as $pid => $q) if (($products[$pid]['status'] ?? '') !== 'active') $err['active_'.$pid] = "Per attivare la ricetta, «{$pid}» deve essere un prodotto attivo.";
 }
 if ($err) throw new CatalogInvalid($err);
 return $r;
}

// ---------- Database ----------

function catalogCategories(PDO $pdo, bool $all = false): array {
 $rows = $pdo->query('SELECT id,sort,names_json,active FROM twc_cat_categories'.($all ? '' : ' WHERE active=1').' ORDER BY sort,id')->fetchAll(PDO::FETCH_ASSOC);
 $out = [];
 foreach ($rows as $r) $out[$r['id']] = ['id' => $r['id'], 'sort' => (int)$r['sort'], 'names' => json_decode($r['names_json'], true) ?: [], 'active' => (bool)$r['active']];
 return $out;
}

function catalogCategorySave(PDO $pdo, array $in): void {
 $id = catalogStr($in['id'] ?? '', 40); $err = [];
 if (!preg_match('/^[a-z0-9][a-z0-9-]{1,38}[a-z0-9]$/D', $id)) $err['id'] = 'Codice categoria: 3–40 caratteri, lettere minuscole, numeri e trattini.';
 $names = [];
 foreach (CATALOG_LANGS as $l) { $v = mb_substr(catalogStr($in['name'][$l] ?? '', 60), 0, 60); if ($v !== '') $names[$l] = $v; }
 if (($names['it'] ?? '') === '') $err['name'] = 'Il nome in italiano è obbligatorio.';
 $sort = catalogInt($in['sort'] ?? '0') ?? 0;
 if ($sort < 0 || $sort > 9999) $err['sort'] = 'Ordine: da 0 a 9999.';
 if ($err) throw new CatalogInvalid($err);
 $q = $pdo->prepare('INSERT INTO twc_cat_categories (id,sort,names_json,active,updated_at) VALUES (?,?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE sort=VALUES(sort),names_json=VALUES(names_json),active=VALUES(active),updated_at=UTC_TIMESTAMP()');
 $q->execute([$id, $sort, json_encode($names, JSON_UNESCAPED_UNICODE), empty($in['inactive']) ? 1 : 0]);
}

function catalogRowToProduct(array $r): array {
 $int = fn($v) => $v === null ? null : (int)$v;
 return ['id' => $r['id'], 'ean' => $r['ean'], 'status' => $r['status'], 'category_id' => $r['category_id'], 'kind' => $r['kind'], 'brand' => $r['brand'],
  'producer' => $r['producer'], 'producer_address' => $r['producer_address'], 'origin' => $r['origin'], 'pack' => $r['pack'],
  'net_amount' => $int($r['net_amount']), 'net_unit' => $r['net_unit'], 'size_l' => $int($r['size_l']), 'size_w' => $int($r['size_w']), 'size_h' => $int($r['size_h']),
  'gross_g' => $int($r['gross_g']), 'fragile' => (bool)$r['fragile'], 'heat_sensitive' => (bool)$r['heat_sensitive'], 'stock_mode' => $r['stock_mode'],
  'date_type' => $r['date_type'], 'shelf_life_days' => $int($r['shelf_life_days']), 'min_residual_days' => $int($r['min_residual_days']),
  'price_cents' => $int($r['price_cents']), 'price_confirmed' => (bool)$r['price_confirmed'], 'vat_rate' => (int)$r['vat_rate'], 'cost_cents' => $int($r['cost_cents']),
  'supplier' => $r['supplier'], 'supplier_code' => $r['supplier_code'], 'units_per_case' => $int($r['units_per_case']), 'min_order' => $r['min_order'],
  'sold_single' => (bool)$r['sold_single'], 'allergens' => array_values(array_filter(explode(',', $r['allergens']))), 'traces' => array_values(array_filter(explode(',', $r['traces']))),
  'allergens_none' => (bool)$r['allergens_none'], 'nutrition' => json_decode($r['nutrition_json'], true) ?: [], 'compliance' => array_values(array_filter(explode(',', $r['compliance']))),
  'unit_value_cents' => $int($r['unit_value_cents']), 'texts' => json_decode($r['texts_json'], true) ?: [], 'images' => json_decode($r['images_json'], true) ?: [],
  'family_ref' => (string)($r['family_ref'] ?? ''), 'alias' => json_decode((string)($r['alias_json'] ?? ''), true) ?: [], 'extra' => json_decode((string)($r['extra_json'] ?? ''), true) ?: [],
  'notes' => $r['notes'], 'version' => (int)$r['version'], 'updated_at' => $r['updated_at'], 'updated_by' => $r['updated_by']];
}

function catalogProducts(PDO $pdo): array {
 $out = [];
 foreach ($pdo->query('SELECT * FROM twc_cat_products ORDER BY category_id,id')->fetchAll(PDO::FETCH_ASSOC) as $r) $out[$r['id']] = catalogRowToProduct($r);
 return $out;
}

function catalogProduct(PDO $pdo, string $id): ?array {
 $q = $pdo->prepare('SELECT * FROM twc_cat_products WHERE id=?'); $q->execute([$id]);
 $r = $q->fetch(PDO::FETCH_ASSOC);
 return $r ? catalogRowToProduct($r) : null;
}

/** Salva il prodotto. $images: elenco finale dei file foto. Il codice non si cambia dopo la creazione (ordini e lotti lo usano). */
function catalogProductSave(PDO $pdo, array $p, array $images, string $user, bool $isNew): void {
 $cols = ['ean' => $p['ean'], 'status' => $p['status'], 'category_id' => $p['category_id'], 'kind' => $p['kind'], 'brand' => $p['brand'], 'producer' => $p['producer'],
  'producer_address' => $p['producer_address'], 'origin' => $p['origin'], 'pack' => $p['pack'], 'net_amount' => $p['net_amount'], 'net_unit' => $p['net_unit'],
  'size_l' => $p['size_l'], 'size_w' => $p['size_w'], 'size_h' => $p['size_h'], 'gross_g' => $p['gross_g'], 'fragile' => (int)$p['fragile'], 'heat_sensitive' => (int)$p['heat_sensitive'],
  'stock_mode' => $p['stock_mode'], 'date_type' => $p['date_type'], 'shelf_life_days' => $p['shelf_life_days'], 'min_residual_days' => $p['min_residual_days'],
  'price_cents' => $p['price_cents'], 'price_confirmed' => (int)$p['price_confirmed'], 'vat_rate' => $p['vat_rate'], 'cost_cents' => $p['cost_cents'],
  'supplier' => $p['supplier'], 'supplier_code' => $p['supplier_code'], 'units_per_case' => $p['units_per_case'], 'min_order' => $p['min_order'], 'sold_single' => (int)$p['sold_single'],
  'allergens' => implode(',', $p['allergens']), 'traces' => implode(',', $p['traces']), 'allergens_none' => (int)$p['allergens_none'],
  'nutrition_json' => json_encode((object)$p['nutrition']), 'compliance' => implode(',', $p['compliance']), 'unit_value_cents' => $p['unit_value_cents'],
  'texts_json' => json_encode((object)$p['texts'], JSON_UNESCAPED_UNICODE), 'images_json' => json_encode(array_values($images)), 'notes' => $p['notes'], 'updated_by' => mb_substr($user, 0, 80),
  'family_ref' => $p['family_ref'] ?? '', 'alias_json' => ($p['alias'] ?? []) ? json_encode($p['alias'], JSON_UNESCAPED_UNICODE) : null,
  'extra_json' => ($p['extra'] ?? []) ? json_encode($p['extra'], JSON_UNESCAPED_UNICODE) : null];
 if ($isNew) {
  $q = $pdo->prepare('INSERT INTO twc_cat_products (id,'.implode(',', array_keys($cols)).',version,created_at,updated_at) VALUES (?,'.implode(',', array_fill(0, count($cols), '?')).',1,UTC_TIMESTAMP(),UTC_TIMESTAMP())');
  try { $q->execute([$p['id'], ...array_values($cols)]); }
  catch (PDOException $e) { if (($e->errorInfo[1] ?? 0) === 1062) throw new CatalogInvalid(['id' => 'Esiste già un prodotto con questo codice.']); throw $e; }
  return;
 }
 $q = $pdo->prepare('UPDATE twc_cat_products SET '.implode(',', array_map(fn($k) => "$k=?", array_keys($cols))).',version=version+1,updated_at=UTC_TIMESTAMP() WHERE id=?');
 $q->execute([...array_values($cols), $p['id']]);
 if ($q->rowCount() !== 1) throw new CatalogInvalid(['id' => 'Prodotto non trovato.']);
}

function catalogLots(PDO $pdo, ?string $product = null): array {
 $sql = 'SELECT * FROM twc_cat_lots'.($product !== null ? ' WHERE product_id=?' : '').' ORDER BY product_id, expiry IS NULL, expiry, received_at, id';
 $q = $pdo->prepare($sql); $q->execute($product !== null ? [$product] : []);
 return $q->fetchAll(PDO::FETCH_ASSOC);
}

function catalogLotAdd(PDO $pdo, array $l, string $user): int {
 $pdo->beginTransaction();
 try {
  $q = $pdo->prepare('INSERT INTO twc_cat_lots (product_id,lot_code,expiry,received_at,qty_received,qty_available,supplier_doc,cost_cents,status,notes,created_at,created_by) VALUES (?,?,?,?,?,?,?,?,\'ok\',?,UTC_TIMESTAMP(),?)');
  try { $q->execute([$l['product_id'], $l['lot_code'], $l['expiry'], $l['received_at'], $l['qty'], $l['qty'], $l['supplier_doc'], $l['cost_cents'], $l['notes'], mb_substr($user, 0, 80)]); }
  catch (PDOException $e) { if (($e->errorInfo[1] ?? 0) === 1062) throw new CatalogInvalid(['lot_code' => 'Questo lotto esiste già per il prodotto: usa la rettifica per cambiare la quantità.']); throw $e; }
  $id = (int)$pdo->lastInsertId();
  $pdo->prepare('INSERT INTO twc_cat_lot_moves (lot_id,created_at,created_by,kind,delta,reason) VALUES (?,UTC_TIMESTAMP(),?,\'carico\',?,?)')->execute([$id, mb_substr($user, 0, 80), $l['qty'], $l['supplier_doc']]);
  $pdo->commit();
  return $id;
 } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** Rettifica della giacenza o cambio di stato (blocco, richiamo). Ogni variazione resta nel registro movimenti. */
function catalogLotUpdate(PDO $pdo, int $id, ?int $qty, ?string $status, string $reason, string $user): void {
 $reason = mb_substr(catalogStr($reason, 200), 0, 200);
 if ($reason === '') throw new CatalogInvalid(['reason' => 'Scrivi il motivo (es. inventario, rottura, richiamo del produttore).']);
 if ($status !== null && !in_array($status, ['ok', 'blocked', 'recalled'], true)) throw new CatalogInvalid(['status' => 'Stato non valido.']);
 if ($qty !== null && ($qty < 0 || $qty > 100000)) throw new CatalogInvalid(['qty' => 'Giacenza: da 0 a 100000.']);
 $pdo->beginTransaction();
 try {
  $q = $pdo->prepare('SELECT qty_available,status FROM twc_cat_lots WHERE id=? FOR UPDATE'); $q->execute([$id]);
  $cur = $q->fetch(PDO::FETCH_ASSOC);
  if (!$cur) throw new CatalogInvalid(['lot' => 'Lotto non trovato.']);
  $mv = $pdo->prepare('INSERT INTO twc_cat_lot_moves (lot_id,created_at,created_by,kind,delta,reason) VALUES (?,UTC_TIMESTAMP(),?,?,?,?)');
  if ($qty !== null && $qty !== (int)$cur['qty_available']) {
   $pdo->prepare('UPDATE twc_cat_lots SET qty_available=? WHERE id=?')->execute([$qty, $id]);
   $mv->execute([$id, mb_substr($user, 0, 80), 'rettifica', $qty - (int)$cur['qty_available'], $reason]);
  }
  if ($status !== null && $status !== $cur['status']) {
   $pdo->prepare('UPDATE twc_cat_lots SET status=? WHERE id=?')->execute([$status, $id]);
   $mv->execute([$id, mb_substr($user, 0, 80), $status === 'ok' ? 'sblocco' : $status, 0, $reason]);
  }
  $pdo->commit();
 } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

function catalogLotMoves(PDO $pdo, string $product): array {
 $q = $pdo->prepare('SELECT m.*,l.lot_code FROM twc_cat_lot_moves m JOIN twc_cat_lots l ON l.id=m.lot_id WHERE l.product_id=? ORDER BY m.id DESC LIMIT 100');
 $q->execute([$product]);
 return $q->fetchAll(PDO::FETCH_ASSOC);
}

/** Giacenza vendibile per prodotto (solo prodotti gestiti a lotti). */
function catalogStockMap(PDO $pdo, ?string $today = null): array {
 $today ??= gmdate('Y-m-d');
 $by = [];
 foreach (catalogLots($pdo) as $l) $by[$l['product_id']][] = $l;
 $out = [];
 foreach ($pdo->query("SELECT id FROM twc_cat_products WHERE stock_mode='lots'")->fetchAll(PDO::FETCH_COLUMN) as $id) $out[$id] = catalogSellable($by[$id] ?? [], $today);
 return $out;
}

function catalogRecipes(PDO $pdo): array {
 $out = [];
 foreach ($pdo->query('SELECT * FROM twc_cat_recipes ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $r)
  $out[$r['id']] = ['id' => $r['id'], 'status' => $r['status'], 'serves' => (int)$r['serves'], 'minutes' => (int)$r['minutes'], 'price_cents' => $r['price_cents'] === null ? null : (int)$r['price_cents'],
   'price_confirmed' => (bool)$r['price_confirmed'], 'bom_version' => (int)$r['bom_version'], 'texts' => json_decode($r['texts_json'], true) ?: [], 'images' => json_decode($r['images_json'], true) ?: [],
   'page_ref' => (string)($r['page_ref'] ?? ''), 'lines' => [], 'version' => (int)$r['version'], 'updated_at' => $r['updated_at'], 'updated_by' => $r['updated_by']];
 foreach ($pdo->query('SELECT recipe_id,product_id,qty FROM twc_cat_recipe_lines ORDER BY recipe_id,sort')->fetchAll(PDO::FETCH_ASSOC) as $l)
  if (isset($out[$l['recipe_id']])) $out[$l['recipe_id']]['lines'][$l['product_id']] = (int)$l['qty'];
 return $out;
}

/** Salva la ricetta; se cambia la distinta, sale bom_version (gli ordini conservano la versione acquistata). */
function catalogRecipeSave(PDO $pdo, array $r, string $user, bool $isNew): void {
 $pdo->beginTransaction();
 try {
  $texts = json_encode((object)$r['texts'], JSON_UNESCAPED_UNICODE);
  if ($isNew) {
   $q = $pdo->prepare('INSERT INTO twc_cat_recipes (id,status,serves,minutes,price_cents,price_confirmed,bom_version,texts_json,images_json,page_ref,version,created_at,updated_at,updated_by) VALUES (?,?,?,?,?,?,1,?,\'[]\',?,1,UTC_TIMESTAMP(),UTC_TIMESTAMP(),?)');
   try { $q->execute([$r['id'], $r['status'], $r['serves'], $r['minutes'], $r['price_cents'], (int)$r['price_confirmed'], $texts, $r['page_ref'] ?? '', mb_substr($user, 0, 80)]); }
   catch (PDOException $e) { if (($e->errorInfo[1] ?? 0) === 1062) throw new CatalogInvalid(['id' => 'Esiste già una ricetta con questo codice.']); throw $e; }
  } else {
   $q = $pdo->prepare('SELECT product_id,qty FROM twc_cat_recipe_lines WHERE recipe_id=? ORDER BY sort'); $q->execute([$r['id']]);
   $old = array_map('intval', $q->fetchAll(PDO::FETCH_KEY_PAIR));
   $changed = $old !== $r['lines'];
   $q = $pdo->prepare('UPDATE twc_cat_recipes SET status=?,serves=?,minutes=?,price_cents=?,price_confirmed=?,texts_json=?,page_ref=?,bom_version=bom_version+?,version=version+1,updated_at=UTC_TIMESTAMP(),updated_by=? WHERE id=?');
   $q->execute([$r['status'], $r['serves'], $r['minutes'], $r['price_cents'], (int)$r['price_confirmed'], $texts, $r['page_ref'] ?? '', $changed ? 1 : 0, mb_substr($user, 0, 80), $r['id']]);
   if ($q->rowCount() !== 1) throw new CatalogInvalid(['id' => 'Ricetta non trovata.']);
   $pdo->prepare('DELETE FROM twc_cat_recipe_lines WHERE recipe_id=?')->execute([$r['id']]);
  }
  $q = $pdo->prepare('INSERT INTO twc_cat_recipe_lines (recipe_id,product_id,qty,sort) VALUES (?,?,?,?)'); $i = 0;
  foreach ($r['lines'] as $pid => $qty) $q->execute([$r['id'], $pid, $qty, $i++]);
  $pdo->commit();
 } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

// ---------- Pubblicazione verso lo shop ----------

function catalogDir(string $privateDir, string $sub = ''): string {
 $d = $privateDir.'/catalog'.($sub !== '' ? '/'.$sub : '');
 if (!is_dir($d) && !@mkdir($d, 0700, true) && !is_dir($d)) throw new RuntimeException('catalog dir');
 return $d;
}

/**
 * Istantanea pubblica per lo shop: solo prodotti e ricette attivi, nessun dato riservato (costi, fornitori, note).
 * Usa capienza, spedizione e limiti del file dello shop nel repository.
 */
function catalogSnapshot(array $categories, array $products, array $recipes, array $shop, string $publishedAt, int $version): array {
 $act = array_filter($products, fn($p) => $p['status'] === 'active');
 $pub = [];
 foreach ($act as $p) {
  $pub[] = ['id' => $p['id'], 'cat' => $p['category_id'], 'food' => $p['kind'] === 'food', 'pack' => $p['pack'],
   'size_mm' => [(int)$p['size_l'], (int)$p['size_w'], (int)$p['size_h']], 'gross_g' => (int)$p['gross_g'], 'fragile' => $p['fragile'],
   'price_cents' => (int)$p['price_cents'], 'price_confirmed' => $p['price_confirmed'], 'purchasable' => $p['sold_single'], 'stock_mode' => $p['stock_mode'],
   'heat_sensitive' => $p['heat_sensitive'], 'ean' => $p['ean'], 'brand' => $p['brand'], 'producer' => $p['producer'], 'producer_address' => $p['producer_address'],
   'origin' => $p['origin'], 'net' => ['amount' => $p['net_amount'], 'unit' => $p['net_unit']], 'date_type' => $p['date_type'], 'vat_rate' => $p['vat_rate'],
   'allergens' => $p['allergens'], 'traces' => $p['traces'], 'allergens_none' => $p['allergens_none'], 'nutrition' => (object)$p['nutrition'],
   'compliance' => $p['compliance'], 'texts' => (object)$p['texts'], 'images' => $p['images']]
   + (($p['family_ref'] ?? '') !== '' ? ['family' => $p['family_ref']] : []) + (($p['alias'] ?? []) ? ['alias' => $p['alias']] : [])
   + (($x = catalogPublicExtra($p['extra'] ?? [])) ? ['extra' => $x] : []) + catalogManaged($p);
 }
 $ids = array_flip(array_column($pub, 'id'));
 $rec = [];
 foreach ($recipes as $r) {
  if ($r['status'] !== 'active' || $r['price_cents'] === null || !$r['lines'] || array_diff_key($r['lines'], $ids)) continue;
  $rec[] = ['id' => $r['id'], 'bom_version' => $r['bom_version'], 'serves' => $r['serves'], 'minutes' => $r['minutes'],
   'bom' => array_map(fn($sku, $qty) => ['sku' => $sku, 'qty' => $qty], array_keys($r['lines']), array_values($r['lines'])),
   'price_cents' => $r['price_cents'], 'price_confirmed' => $r['price_confirmed'], 'purchasable' => true, 'texts' => (object)$r['texts'], 'images' => $r['images']]
   + (($r['page_ref'] ?? '') !== '' ? ['page' => $r['page_ref']] : []) + catalogManaged($r);
 }
 $used = array_flip(array_column($pub, 'cat'));
 return ['_note' => 'Generato dall\'anagrafica prodotti della dashboard: non modificare a mano.', 'source' => 'anagrafica', 'currency' => $shop['currency'],
  'version' => $version, 'published_at' => $publishedAt, 'limits' => $shop['limits'], 'capacity' => $shop['capacity'], 'shipping' => $shop['shipping'],
  'categories' => array_values(array_map(fn($c) => ['id' => $c['id'], 'names' => (object)$c['names']], array_filter($categories, fn($c) => isset($used[$c['id']])))),
  'products' => $pub, 'recipes' => $rec];
}

/** Da dove viene la scheda: "repo" se l'ha caricata GitHub (catalog/ del repository), "editor" se è stata scritta a mano nell'editor. */
function catalogManaged(array $item): array {
 return isset($item['updated_by']) ? ['managed' => str_starts_with((string)$item['updated_by'], 'github') ? 'repo' : 'editor'] : [];
}

/** Solo i campi del sito marcati "public" vanno nell'istantanea pubblica. */
function catalogPublicExtra(array $extra): array {
 $pub = array_column(array_filter(catalogSiteConfig()['fields'], fn($f) => !empty($f['public'])), 'key');
 return array_intersect_key($extra, array_flip($pub));
}

/** Valida e scrive l'istantanea (scrittura atomica, 0600). Ritorna il riepilogo. */
function catalogPublish(PDO $pdo, string $privateDir, array $repoShop, string $user): array {
 $cats = catalogCategories($pdo, true); $prods = catalogProducts($pdo); $recs = catalogRecipes($pdo);
 $prev = shopCatalogPublished($privateDir);
 $version = max((int)($prev['version'] ?? 0) + 1, 2);
 $snap = catalogSnapshot($cats, $prods, $recs, $repoShop, gmdate('c'), $version);
 if (!$snap['products']) throw new CatalogInvalid(['publish' => 'Nessun prodotto attivo: metti almeno un prodotto in stato "Attivo" prima di pubblicare.']);
 $json = json_encode($snap, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
 shopCatalogValidate(json_decode($json, true, 32, JSON_THROW_ON_ERROR));
 $path = catalogDir($privateDir).'/published.json';
 $tmp = $path.'.'.bin2hex(random_bytes(6)).'.tmp';
 if (file_put_contents($tmp, $json, LOCK_EX) === false || !chmod($tmp, 0600) || !rename($tmp, $path)) { @unlink($tmp); throw new RuntimeException('publish write'); }
 $log = catalogDir($privateDir).'/published.log';
 @file_put_contents($log, json_encode(['at' => gmdate('c'), 'by' => $user, 'version' => $version, 'products' => count($snap['products']), 'recipes' => count($snap['recipes'])])."\n", FILE_APPEND | LOCK_EX);
 @chmod($log, 0600);
 return ['version' => $version, 'products' => count($snap['products']), 'recipes' => count($snap['recipes'])];
}

/** Ripristina il catalogo del repository (segnaposto): utile se un'istantanea va ritirata. */
function catalogUnpublish(string $privateDir): void { $p = $privateDir.'/catalog/published.json'; if (is_file($p)) unlink($p); }

// ---------- Foto ----------

/** Valida una foto caricata e la salva ridimensionata (max 1600 px, metadati rimossi se GD è disponibile). Ritorna il nome file. */
function catalogImageStore(array $file, string $privateDir, string $productId): string {
 if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '') && !getenv('TWC_TEST_UPLOADS')) throw new CatalogInvalid(['photo' => 'Caricamento della foto non riuscito.']);
 if (($file['size'] ?? 0) > 6 * 1024 * 1024) throw new CatalogInvalid(['photo' => 'Foto troppo grande: massimo 6 MB.']);
 $info = @getimagesize($file['tmp_name']);
 $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
 if (!$info || !isset($types[$info[2]]) || $info[0] < 200 || $info[1] < 200 || $info[0] > 12000 || $info[1] > 12000) throw new CatalogInvalid(['photo' => 'Usa una foto JPG, PNG o WebP di almeno 200 × 200 pixel.']);
 $name = $productId.'-'.bin2hex(random_bytes(6));
 $dir = catalogDir($privateDir, 'media');
 if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
  $src = @imagecreatefromstring((string)file_get_contents($file['tmp_name']));
  if (!$src) throw new CatalogInvalid(['photo' => 'Foto non leggibile.']);
  $w = imagesx($src); $h = imagesy($src); $s = min(1, 1600 / max($w, $h));
  $dst = imagecreatetruecolor(max(1, (int)round($w * $s)), max(1, (int)round($h * $s)));
  imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
  imagecopyresampled($dst, $src, 0, 0, 0, 0, imagesx($dst), imagesy($dst), $w, $h);
  $name .= '.jpg';
  if (!imagejpeg($dst, $dir.'/'.$name, 85)) throw new RuntimeException('image write');
 } else {
  $name .= '.'.$types[$info[2]];
  if (!copy($file['tmp_name'], $dir.'/'.$name)) throw new RuntimeException('image copy');
 }
 chmod($dir.'/'.$name, 0600);
 return $name;
}

/** Varianti responsive di una foto (contratto images.variants del Core): cancellate con la foto. */
function catalogImageVariantsRemove(string $file): void {
 require_once dirname(__DIR__).'/image-variants.php';
 TpsImageVariants::remove($file);
}

/** Foto appena caricata: il plugin delle varianti, se acceso, le crea subito (errori non bloccanti: ci riprova il cron). */
function catalogImageUploaded(PDO $pdo, string $privateDir, string $file): void {
 require_once dirname(__DIR__).'/image-variants.php';
 TpsImageVariants::configure($privateDir);
 if (!TpsImageVariants::active() || !function_exists('twcOperationalRuntime') || !is_file($file)) return;
 TpsImageVariants::notify(twcOperationalRuntime($pdo, $privateDir), $file);
}

/**
 * Larghezze delle varianti WebP di ogni foto del catalogo (solo se il plugin delle varianti è acceso).
 * @param list<string> $files @return array<string,list<int>>
 */
function catalogImageVariantWidths(string $privateDir, array $files): array {
 require_once dirname(__DIR__).'/image-variants.php';
 TpsImageVariants::configure($privateDir);
 if (!TpsImageVariants::active()) return [];
 $out = [];
 foreach (array_unique($files) as $f) {
  if (!is_string($f) || !catalogImageValidName($f)) continue;
  $w = array_column(TpsImageVariants::files(catalogDir($privateDir, 'media').'/'.$f)['webp'] ?? [], 'w');
  if ($w) $out[$f] = $w;
 }
 return $out;
}

function catalogImageValidName(string $f): bool { return (bool)preg_match('/^[a-z0-9-]{3,60}-[a-f0-9]{12}\.(jpg|png|webp)$/D', $f); }
