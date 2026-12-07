<?php
declare(strict_types=1);
// Dashboard operativa: azioni e dati delle sezioni "Anagrafica prodotti" (products) e "Lotti e scadenze" (stock).
// Chiamato da operational-auth.php dopo autenticazione, CSRF e controllo della sessione.
require_once __DIR__.'/catalog-core.php';

const CATALOG_ACTIONS = ['catalog_ai_lookup' => 'catalog.manage', 'catalog_ai_translate' => 'catalog.manage', 'catalog_product_save' => 'catalog.manage', 'catalog_category_save' => 'catalog.manage', 'catalog_recipe_save' => 'catalog.manage',
 'catalog_publish' => 'catalog.publish', 'catalog_unpublish' => 'catalog.publish', 'catalog_lot_add' => 'stock.manage', 'catalog_lot_update' => 'stock.manage'];

/** Esegue un'azione dell'anagrafica e reindirizza (PRG). Gli errori del modulo tornano al modulo con i dati inseriti. */
function catalogDispatch(PDO $pdo, string $dir, array $a, string $act): never {
 if (!roleAllows($a['role_id'], CATALOG_ACTIONS[$act] ?? '')) { http_response_code(403); exit('Operazione non autorizzata.'); }
 catalogSchema($pdo);
 $user = (string)$a['username'];
 $back = './?section=products';
 $fail = function (CatalogInvalid $e, string $form, string $to) use ($act, $pdo): never {
  auditEvent($pdo, $act, 'failure');
  $input = $_POST; unset($input['csrf'], $input['action']);
  $_SESSION['catalog_form'] = ['form' => $form, 'input' => $input, 'errors' => $e->errors];
  header('Location: '.$to, true, 303); exit;
 };
 try {
  switch ($act) {
   case 'catalog_ai_lookup':
   case 'catalog_ai_translate':
    require_once __DIR__.'/catalog-ai.php';
    $key = catalogAiKey($dir);
    $isRecipe = ($_POST['kind'] ?? '') === 'recipe';
    $back = $act === 'catalog_ai_lookup' ? './?section=products' : './?section=products'.($isRecipe ? '&tab=recipes' : '').'&edit='.rawurlencode((string)($_POST['id'] ?? ''));
    if ($key === null) throw new CatalogInvalid(['ai' => "L'assistente AI non è ancora configurato sul server (manca la chiave API)."]);
    catalogAiRateLimit($dir, $user);
    @set_time_limit(240);
    try {
     if ($act === 'catalog_ai_lookup') {
      $res = catalogAiLookup($key, (string)($_POST['ai_query'] ?? ''), (string)($_POST['ai_extra'] ?? ''), catalogCategories($pdo), catalogProducts($pdo));
      $_SESSION['catalog_form'] = ['form' => 'catalog_product_save', 'input' => $res['input'], 'errors' => []];
      $_SESSION['catalog_ai'] = $res['meta'];
      auditEvent($pdo, 'catalog_ai_lookup', 'success');
      header('Location: ./?section=products&new=1', true, 303); exit;
     }
     $id = (string)($_POST['id'] ?? '');
     $item = $isRecipe ? (catalogRecipes($pdo)[$id] ?? null) : catalogProduct($pdo, $id);
     if (!$item) throw new CatalogInvalid(['id' => 'Scheda non trovata.']);
     $over = !empty($_POST['overwrite']);
     $langs = array_values(array_filter(['en', 'pl', 'es', 'fr'], fn($l) => $over || empty($item['texts'][$l]['name'])));
     if (!$langs) throw new CatalogInvalid(['ai' => 'Tutte le lingue hanno già un testo: spunta "Rifai anche le traduzioni esistenti" per sostituirle.']);
     $tr = catalogAiTranslate($key, $item['texts']['it'] ?? [], $langs, $isRecipe);
     $in = $isRecipe ? catalogRecipeToInput($item) : catalogProductToInput($item);
     foreach ($tr as $l => $fields) $in['t'][$l] = $over ? $fields : array_merge($fields, array_filter($in['t'][$l] ?? [], fn($v) => $v !== ''));
     $_SESSION['catalog_form'] = ['form' => $isRecipe ? 'catalog_recipe_save' : 'catalog_product_save', 'input' => $in, 'errors' => []];
     auditEvent($pdo, 'catalog_ai_translate', 'success');
     $_SESSION['op_notice'] = 'Traduzioni proposte in '.strtoupper(implode(', ', array_keys($tr))).': controllale nelle sezioni delle lingue e premi Salva. Ingredienti e allergeni vanno riletti da un madrelingua.';
     header('Location: '.$back, true, 303); exit;
    } catch (CatalogAiUnavailable $e) {
     auditEvent($pdo, $act, 'failure');
     error_log('uPakk catalog AI: '.substr($e->getMessage(), 0, 80));
     throw new CatalogInvalid(['ai' => "L'assistente AI non ha risposto (servizio non raggiungibile o troppo lento). Riprova tra poco."]);
    }
   case 'catalog_product_save':
    $isNew = ($_POST['mode'] ?? '') === 'new';
    $back = './?section=products'.($isNew ? '&new=1' : '&edit='.rawurlencode((string)($_POST['id'] ?? '')));
    $cats = array_fill_keys(array_keys(catalogCategories($pdo, true)), true);
    $old = $isNew ? null : catalogProduct($pdo, (string)($_POST['id'] ?? ''));
    if (!$isNew && !$old) throw new CatalogInvalid(['id' => 'Prodotto non trovato.']);
    $images = $old['images'] ?? [];
    $remove = is_array($_POST['photo_remove'] ?? null) ? $_POST['photo_remove'] : [];
    $images = array_values(array_filter($images, fn($f) => !in_array($f, $remove, true)));
    $main = $_POST['photo_main'] ?? '';
    if (is_string($main) && in_array($main, $images, true)) $images = array_values(array_unique([$main, ...$images]));
    $p = catalogProductInput($_POST, $cats, $isNew);
    // Un prodotto usato in ricette attive non può tornare in bozza o archivio finché le ricette restano attive.
    if ($p['status'] !== 'active') {
     $used = array_keys(array_filter(catalogRecipes($pdo), fn($r) => $r['status'] === 'active' && isset($r['lines'][$p['id']])));
     if ($used) throw new CatalogInvalid(['status' => 'Il prodotto è in ricette attive ('.implode(', ', $used).'): disattiva prima le ricette o lascia il prodotto attivo.']);
    }
    if (($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
     if (count($images) >= CATALOG_MAX_IMAGES) throw new CatalogInvalid(['photo' => 'Massimo '.CATALOG_MAX_IMAGES.' foto: rimuovine una prima di caricarne un\'altra.']);
     if (in_array($_FILES['photo']['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) throw new CatalogInvalid(['photo' => 'Foto troppo grande per il server: riducila e riprova.']);
     $images[] = $new = catalogImageStore($_FILES['photo'], $dir, $p['id']);
    }
    try { catalogProductSave($pdo, $p, $images, $user, $isNew); }
    catch (Throwable $e) { if (isset($new)) @unlink($dir.'/catalog/media/'.$new); throw $e; }
    foreach (array_diff($old['images'] ?? [], $images) as $f) if (catalogImageValidName($f)) { catalogImageVariantsRemove($dir.'/catalog/media/'.$f); @unlink($dir.'/catalog/media/'.$f); }
    auditEvent($pdo, 'catalog_product_save', 'success');
    if (isset($new)) catalogImageUploaded($pdo, $dir, $dir.'/catalog/media/'.$new);
    $c = catalogCompleteness($p + ['images' => $images]);
    $_SESSION['op_notice'] = 'Prodotto «'.$p['id'].'» salvato.'.($c['warnings'] ? ' Da completare: '.count($c['warnings']).' punti.' : '').' Ricorda di pubblicare per aggiornare lo shop.';
    header('Location: ./?section=products&edit='.rawurlencode($p['id']), true, 303); exit;
   case 'catalog_category_save':
    $back = './?section=products&tab=categories';
    catalogCategorySave($pdo, $_POST);
    auditEvent($pdo, 'catalog_category_save', 'success');
    $_SESSION['op_notice'] = 'Categoria salvata.';
    header('Location: '.$back, true, 303); exit;
   case 'catalog_recipe_save':
    $isNew = ($_POST['mode'] ?? '') === 'new';
    $back = './?section=products&tab=recipes'.($isNew ? '&new=1' : '&edit='.rawurlencode((string)($_POST['id'] ?? '')));
    $r = catalogRecipeInput($_POST, catalogProducts($pdo));
    catalogRecipeSave($pdo, $r, $user, $isNew);
    auditEvent($pdo, 'catalog_recipe_save', 'success');
    $_SESSION['op_notice'] = 'Ricetta «'.$r['id'].'» salvata. Ricorda di pubblicare per aggiornare lo shop.';
    header('Location: ./?section=products&tab=recipes&edit='.rawurlencode($r['id']), true, 303); exit;
   case 'catalog_publish':
    $back = './?section=products&tab=publish';
    if (($_POST['confirm'] ?? '') !== 'yes') throw new CatalogInvalid(['confirm' => 'Spunta la conferma per pubblicare.']);
    $res = catalogPublish($pdo, $dir, shopCatalog(), $user);
    auditEvent($pdo, 'catalog_publish', 'success');
    $_SESSION['op_notice'] = "Catalogo pubblicato (versione {$res['version']}): {$res['products']} prodotti e {$res['recipes']} ricette. Lo shop si aggiorna subito.";
    header('Location: '.$back, true, 303); exit;
   case 'catalog_unpublish':
    $back = './?section=products&tab=publish';
    if (($_POST['confirm'] ?? '') !== 'yes') throw new CatalogInvalid(['confirm' => 'Spunta la conferma per ritirare la pubblicazione.']);
    catalogUnpublish($dir);
    auditEvent($pdo, 'catalog_unpublish', 'success');
    $_SESSION['op_notice'] = 'Pubblicazione ritirata: lo shop mostra di nuovo i prodotti di prova del repository.';
    header('Location: '.$back, true, 303); exit;
   case 'catalog_lot_add':
    $pid = (string)($_POST['product_id'] ?? '');
    $back = './?section=stock'.($pid !== '' ? '&product='.rawurlencode($pid) : '');
    $prod = catalogProduct($pdo, $pid);
    if (!$prod) throw new CatalogInvalid(['product_id' => 'Scegli il prodotto.']);
    $res = catalogLotInput($_POST, $prod, gmdate('Y-m-d'));
    catalogLotAdd($pdo, $res['data'], $user);
    auditEvent($pdo, 'catalog_lot_add', 'success');
    $_SESSION['op_notice'] = 'Lotto '.$res['data']['lot_code'].' caricato: '.$res['data']['qty'].' pezzi.'.($res['warnings'] ? ' Attenzione: '.implode(' ', $res['warnings']) : '');
    header('Location: ./?section=stock&product='.rawurlencode($pid), true, 303); exit;
   case 'catalog_lot_update':
    $pid = (string)($_POST['product_id'] ?? '');
    $back = './?section=stock&product='.rawurlencode($pid);
    $id = filter_var($_POST['lot_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$id) throw new CatalogInvalid(['lot' => 'Lotto non valido.']);
    $qty = catalogInt($_POST['qty'] ?? '');
    if ($qty === PHP_INT_MIN) throw new CatalogInvalid(['qty' => 'Giacenza: scrivi un numero intero.']);
    $status = is_string($_POST['status'] ?? null) && $_POST['status'] !== '' ? $_POST['status'] : null;
    catalogLotUpdate($pdo, $id, $qty, $status, (string)($_POST['reason'] ?? ''), $user);
    auditEvent($pdo, 'catalog_lot_update', 'success');
    $_SESSION['op_notice'] = 'Lotto aggiornato e registrato nei movimenti.';
    header('Location: '.$back, true, 303); exit;
  }
 } catch (CatalogInvalid $e) {
  $fail($e, $act, $back);
 }
 http_response_code(400); exit('Operazione non valida.');
}

/** Dati per la vista delle due sezioni (solo lettura). */
function catalogViewData(PDO $pdo, string $dir, string $section, array $get, array $a): array {
 catalogSchema($pdo);
 $form = $_SESSION['catalog_form'] ?? null; unset($_SESSION['catalog_form']);
 require_once __DIR__.'/catalog-ai.php';
 $d = ['form' => is_array($form) ? $form : null, 'ai_ready' => catalogAiKey($dir) !== null, 'categories' => catalogCategories($pdo, true), 'products' => catalogProducts($pdo), 'today' => gmdate('Y-m-d'),
  'can' => ['catalog' => roleAllows($a['role_id'], 'catalog.manage'), 'publish' => roleAllows($a['role_id'], 'catalog.publish'), 'stock' => roleAllows($a['role_id'], 'stock.manage')]];
 $d['stock'] = catalogStockMap($pdo, $d['today']);
 $lots = catalogLots($pdo); $d['lots_by'] = [];
 foreach ($lots as $l) $d['lots_by'][$l['product_id']][] = $l;
 if ($section === 'products') {
  $d['tab'] = in_array($get['tab'] ?? '', ['recipes', 'categories', 'publish'], true) ? $get['tab'] : 'products';
  $d['recipes'] = catalogRecipes($pdo);
  $d['shop'] = shopCatalog();
  $d['published'] = shopCatalogPublished($dir);
  $log = @file($dir.'/catalog/published.log', FILE_IGNORE_NEW_LINES) ?: [];
  $d['publish_log'] = array_reverse(array_map(fn($l) => json_decode($l, true) ?: [], array_slice($log, -10)));
  $d['edit'] = is_string($get['edit'] ?? null) ? $get['edit'] : null;
  $d['new'] = ($get['new'] ?? '') === '1';
  $d['ai'] = $d['new'] && is_array($_SESSION['catalog_ai'] ?? null) ? $_SESSION['catalog_ai'] : null;
  unset($_SESSION['catalog_ai']);
  $d['filter'] = ['cat' => is_string($get['cat'] ?? null) ? $get['cat'] : '', 'status' => in_array($get['status'] ?? '', ['draft', 'active', 'archived'], true) ? $get['status'] : '', 'q' => is_string($get['q'] ?? null) ? mb_substr(trim($get['q']), 0, 60) : ''];
 } else {
  $d['product'] = is_string($get['product'] ?? null) && isset($d['products'][$get['product']]) ? $get['product'] : null;
  $d['moves'] = $d['product'] ? catalogLotMoves($pdo, $d['product']) : [];
 }
 return $d;
}

// ---------- Supporto alla vista ----------

function catalogMoney(?int $c): string { return $c === null ? '' : number_format($c / 100, 2, ',', ''); }
function catalogDec(float|int|null $v): string { return $v === null ? '' : rtrim(rtrim(number_format((float)$v, 2, ',', ''), '0'), ','); }

/** Prodotto salvato → stessi campi del modulo (così la vista ha un'unica fonte, anche dopo un errore). */
function catalogProductToInput(array $p): array {
 $n = fn($v) => $v === null ? '' : (string)$v;
 return ['id' => $p['id'], 'ean' => $p['ean'] ?? '', 'status' => $p['status'], 'kind' => $p['kind'], 'category_id' => $p['category_id'], 'pack' => $p['pack'],
  'brand' => $p['brand'], 'producer' => $p['producer'], 'producer_address' => $p['producer_address'], 'origin' => $p['origin'],
  'net_amount' => $n($p['net_amount']), 'net_unit' => $p['net_unit'], 'size_l' => $n($p['size_l']), 'size_w' => $n($p['size_w']), 'size_h' => $n($p['size_h']), 'gross_g' => $n($p['gross_g']),
  'fragile' => $p['fragile'] ? '1' : '', 'heat_sensitive' => $p['heat_sensitive'] ? '1' : '', 'stock_mode' => $p['stock_mode'], 'date_type' => $p['date_type'],
  'shelf_life_days' => $n($p['shelf_life_days']), 'min_residual_days' => $n($p['min_residual_days']), 'price' => catalogMoney($p['price_cents']), 'price_confirmed' => $p['price_confirmed'] ? '1' : '',
  'vat_rate' => (string)$p['vat_rate'], 'cost' => catalogMoney($p['cost_cents']), 'supplier' => $p['supplier'], 'supplier_code' => $p['supplier_code'], 'units_per_case' => $n($p['units_per_case']),
  'min_order' => $p['min_order'], 'sold_single' => $p['sold_single'] ? '1' : '', 'allergens' => $p['allergens'], 'traces' => $p['traces'], 'allergens_none' => $p['allergens_none'] ? '1' : '',
  'nutrition' => array_map('catalogDec', $p['nutrition']), 'compliance' => $p['compliance'], 'unit_value' => catalogMoney($p['unit_value_cents']), 't' => $p['texts'], 'notes' => $p['notes'],
  'family_ref' => $p['family_ref'] ?? '', 'alias' => array_map(fn($l) => implode(', ', $l), $p['alias'] ?? []),
  'x' => array_map(fn($v) => is_bool($v) ? ($v ? '1' : '') : (string)$v, $p['extra'] ?? [])];
}

function catalogRecipeToInput(array $r): array {
 $t = $r['texts'];
 return ['id' => $r['id'], 'status' => $r['status'], 'serves' => (string)$r['serves'], 'minutes' => (string)$r['minutes'], 'price' => catalogMoney($r['price_cents']),
  'price_confirmed' => $r['price_confirmed'] ? '1' : '', 'line' => array_map(fn($pid, $q) => ['product' => $pid, 'qty' => (string)$q], array_keys($r['lines']), array_values($r['lines'])), 't' => $t,
  'page_ref' => $r['page_ref'] ?? ''];
}

function catalogName(array $item, string $lang = 'it'): string { return (string)($item['texts'][$lang]['name'] ?? $item['texts']['it']['name'] ?? $item['id']); }
