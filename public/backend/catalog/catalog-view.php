<?php
// Vista delle sezioni "Anagrafica prodotti" e "Lotti e scadenze" (inclusa da operational-view.php).
// Niente script né stili in linea (CSP della dashboard): stile in catalog-v1.css.
if (!isset($catalogView, $section, $a)) { http_response_code(403); exit; }
$d = $catalogView;
$h = fn($s): string => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$csrf = '<input type="hidden" name="csrf" value="'.$h($_SESSION['csrf']).'">';
$langs = ['it' => 'Italiano', 'en' => 'English', 'pl' => 'Polski', 'es' => 'Español', 'fr' => 'Français'];
$catName = fn(string $id): string => $d['categories'][$id]['names']['it'] ?? $id;
$statusLabel = ['draft' => 'Bozza', 'active' => 'Attivo', 'archived' => 'Archiviato'];
$form = $d['form'];
$errors = $form['errors'] ?? [];
$notice = $_SESSION['op_notice'] ?? null; unset($_SESSION['op_notice']);

// Campi del modulo: leggono da $in (dati salvati o, dopo un errore, quelli appena inseriti).
$in = [];
$get = function (string $path) use (&$in) { $v = $in; foreach (explode('.', $path) as $k) { if (!is_array($v) || !array_key_exists($k, $v)) return null; $v = $v[$k]; } return $v; };
$nameOf = fn(string $path): string => preg_replace('/\.([^.]+)/', '[$1]', $path);
$bad = fn(string ...$keys): string => array_intersect_key($errors, array_flip($keys)) ? ' aria-invalid="true"' : '';
$text = function (string $path, string $label, array $o = []) use ($get, $nameOf, $h, $bad): void {
 $type = $o['type'] ?? 'text'; $v = $get($path);
 $attrs = ''; foreach (['maxlength', 'min', 'max', 'step', 'pattern', 'inputmode', 'placeholder', 'autocomplete'] as $k) if (isset($o[$k])) $attrs .= ' '.$k.'="'.$h($o[$k]).'"';
 echo '<label class="cat-field'.(isset($o['wide']) ? ' cat-wide' : '').'"><span>'.$h($label).'</span><input type="'.$h($type).'" name="'.$h($nameOf($path)).'" value="'.$h(is_scalar($v) ? $v : '').'"'.$attrs.(!empty($o['required']) ? ' required' : '').(!empty($o['readonly']) ? ' readonly' : '').$bad($o['err'] ?? $path).'>'.(isset($o['hint']) ? '<small>'.$h($o['hint']).'</small>' : '').'</label>';
};
$area = function (string $path, string $label, array $o = []) use ($get, $nameOf, $h, $bad): void {
 $v = $get($path);
 echo '<label class="cat-field cat-wide"><span>'.$h($label).'</span><textarea name="'.$h($nameOf($path)).'" rows="'.(int)($o['rows'] ?? 3).'" maxlength="'.(int)($o['maxlength'] ?? 2000).'"'.$bad($o['err'] ?? $path).'>'.$h(is_string($v) ? $v : '').'</textarea>'.(isset($o['hint']) ? '<small>'.$h($o['hint']).'</small>' : '').'</label>';
};
$select = function (string $path, string $label, array $options, array $o = []) use ($get, $nameOf, $h, $bad): void {
 $v = (string)($get($path) ?? ($o['default'] ?? ''));
 echo '<label class="cat-field"><span>'.$h($label).'</span><select name="'.$h($nameOf($path)).'"'.(!empty($o['required']) ? ' required' : '').$bad($o['err'] ?? $path).'>';
 if (isset($o['empty'])) echo '<option value="">'.$h($o['empty']).'</option>';
 foreach ($options as $k => $lab) echo '<option value="'.$h($k).'"'.((string)$k === $v ? ' selected' : '').'>'.$h($lab).'</option>';
 echo '</select>'.(isset($o['hint']) ? '<small>'.$h($o['hint']).'</small>' : '').'</label>';
};
$check = function (string $path, string $label, ?string $hint = null) use ($get, $nameOf, $h): void {
 echo '<label class="cat-check"><input type="checkbox" name="'.$h($nameOf($path)).'" value="1"'.(($get($path) ?? '') !== '' ? ' checked' : '').'> <span>'.$h($label).(isset($hint) ? '<small>'.$h($hint).'</small>' : '').'</span></label>';
};
$multi = function (string $path, array $options) use ($get, $nameOf, $h): void {
 $sel = (array)($get($path) ?? []);
 foreach ($options as $k => $lab) echo '<label class="cat-check"><input type="checkbox" name="'.$h($nameOf($path)).'[]" value="'.$h($k).'"'.(in_array($k, $sel, true) ? ' checked' : '').'> <span>'.$h(is_array($lab) ? $lab[0] : $lab).'</span></label>';
};
$errorBox = function (string $formName) use ($form, $errors, $h): void {
 if (!$errors || ($form['form'] ?? '') !== $formName) return;
 echo '<div class="cat-errors" role="alert"><strong>Controlla questi punti:</strong><ul>';
 foreach ($errors as $m) echo '<li>'.$h($m).'</li>';
 echo '</ul><p>I dati inseriti sono stati conservati: correggi e salva di nuovo.</p></div>';
};
$badge = fn(string $cls, string $txt): string => '<span class="cat-badge cat-'.$h($cls).'">'.$h($txt).'</span>';
$expiryBadge = function (?string $expiry) use ($d, $badge): string {
 if ($expiry === null) return '';
 $days = (int)((strtotime($expiry.' 00:00 UTC') - strtotime($d['today'].' 00:00 UTC')) / 86400);
 if ($days < 0) return $badge('bad', 'scaduto');
 if ($days < CATALOG_SELL_MARGIN_DAYS) return $badge('bad', "scade tra $days gg: non vendibile");
 if ($days < CATALOG_EXPIRY_ALERT_DAYS) return $badge('warn', "scade tra $days gg");
 return '';
};
$img = fn(string $f, string $alt = ''): string => catalogImageValidName($f) ? '<img src="../shop/api.php?action=img&amp;f='.$h($f).'" alt="'.$h($alt).'" loading="lazy" width="64" height="64">' : '';
?>
<?php if ($notice): ?><p role="status" class="panel cat-notice"><?= $h($notice) ?></p><?php endif; ?>

<?php if ($section === 'products'): $tab = $d['tab']; ?>
<section class="panel cat-head">
 <h2>Anagrafica prodotti</h2>
 <p>Tutti i dati dei prodotti in un solo posto: misure e pesi per il configuratore del pacco, etichetta alimentare (Reg. UE 1169/2011), dati commerciali e foto. Lo shop si aggiorna quando premi <strong>Pubblica</strong>.</p>
 <nav class="cat-tabs" aria-label="Anagrafica">
  <?php foreach (['products' => 'Prodotti ('.count($d['products']).')', 'recipes' => 'Ricette INT\'UPAKK ('.count($d['recipes']).')', 'categories' => 'Categorie ('.count($d['categories']).')', 'publish' => 'Pubblicazione'] as $t => $label): ?>
   <a href="?section=products&amp;tab=<?= $h($t) ?>"<?= $tab === $t ? ' aria-current="page"' : '' ?>><?= $h($label) ?></a>
  <?php endforeach; ?>
 </nav>
</section>

<?php if ($tab === 'products' && ($d['new'] || $d['edit'] !== null)):
 $isNew = $d['new'];
 $prod = $isNew ? null : ($d['products'][$d['edit']] ?? null);
 if (!$isNew && !$prod): ?><section class="panel"><p>Prodotto non trovato. <a href="?section=products">Torna all'elenco</a></p></section><?php else:
 $in = ($form['form'] ?? '') === 'catalog_product_save' ? $form['input'] : ($prod ? catalogProductToInput($prod) : ['status' => 'draft', 'kind' => 'food', 'sold_single' => '1', 'vat_rate' => '10', 'net_unit' => 'g', 'date_type' => 'tmc', 'min_residual_days' => '270', 'stock_mode' => 'lots']);
 $comp = $prod ? catalogCompleteness($prod) : null;
 $fit = $prod ? catalogFitInfo($prod, $d['shop']) : null;
?>
<section class="panel cat-form-panel">
 <p><a href="?section=products">← Elenco prodotti</a></p>
 <h2><?= $isNew ? 'Nuovo prodotto' : $h(catalogName($prod)).' <small>'.$h($prod['id']).' · versione '.(int)$prod['version'].' · modificato il '.$h($prod['updated_at']).' UTC da '.$h($prod['updated_by']).'</small>' ?></h2>
 <?php $errorBox('catalog_product_save'); $errorBox('catalog_ai_translate'); ?>
 <?php if ($isNew && $d['ai']): $m = $d['ai']; ?>
  <div class="cat-aibox" role="status">
   <p><strong>Proposta dell'assistente AI</strong> per «<?= $h($m['query']) ?>» — affidabilità <?= $badge($m['confidence'] === 'alta' ? 'ok' : ($m['confidence'] === 'media' ? 'warn' : 'bad'), $m['confidence']) ?><?= $m['found'] ? '' : ' '.$badge('bad', 'prodotto non identificato con certezza') ?></p>
   <p>È una <strong>bozza da verificare</strong>: confronta ingredienti, allergeni e valori nutrizionali con l'etichetta che hai in mano, poi misura e pesa la confezione. Prezzo, costo e fornitore restano da inserire.</p>
   <?php if ($m['verify']): ?><p><strong>Da controllare:</strong></p><ul><?php foreach ($m['verify'] as $v): ?><li><?= $h($v) ?></li><?php endforeach; ?></ul><?php endif; ?>
   <?php if ($m['sources']): ?><details><summary>Fonti consultate (<?= count($m['sources']) ?>)</summary><ul><?php foreach ($m['sources'] as $src): ?><li><a href="<?= $h($src['url']) ?>" target="_blank" rel="noopener noreferrer"><?= $h($src['title']) ?></a></li><?php endforeach; ?></ul></details><?php endif; ?>
  </div>
 <?php endif; ?>
 <?php if (!$isNew && $d['ai_ready']): ?>
  <form method="post" class="cat-inline cat-ai-tr" data-ai="Traduzione in corso…"><?= $csrf ?><input type="hidden" name="id" value="<?= $h($prod['id']) ?>"><input type="hidden" name="kind" value="product">
   <button name="action" value="catalog_ai_translate">Traduci con l'AI le lingue mancanti</button>
   <label class="cat-check"><input type="checkbox" name="overwrite" value="1"> <span>Rifai anche le traduzioni esistenti</span></label>
   <span class="cat-help" data-ai-status hidden>Claude sta traducendo dai testi italiani salvati…</span>
  </form>
 <?php endif; ?>
 <?php if ($comp): ?>
  <div class="cat-status">
   <p><?= $badge($prod['status'] === 'active' ? 'ok' : ($prod['status'] === 'draft' ? 'warn' : 'muted'), $statusLabel[$prod['status']]) ?>
   <?= $comp['blocking'] ? $badge('bad', count($comp['blocking']).' dati obbligatori mancanti') : $badge('ok', 'Dati obbligatori completi') ?>
   <?= $comp['warnings'] ? $badge('warn', count($comp['warnings']).' da completare') : '' ?>
   <?php if ($fit): ?><span class="cat-fit">Ingombro stimato <?= $h(number_format($fit['ml'] / 1000, 2, ',', '')) ?> L · entra già nel pacco <strong><?= $h($fit['box'] ?? 'nessuno') ?></strong> · circa <?= (int)$fit['per_xl'] ?> pezzi in un XL</span><?php endif; ?></p>
   <?php if ($comp['blocking'] || $comp['warnings']): ?><details<?= $comp['blocking'] ? ' open' : '' ?>><summary>Cosa manca</summary><ul>
    <?php foreach ($comp['blocking'] as $m): ?><li><strong>Obbligatorio:</strong> <?= $h($m) ?></li><?php endforeach; ?>
    <?php foreach ($comp['warnings'] as $m): ?><li>Da completare: <?= $h($m) ?></li><?php endforeach; ?>
   </ul></details><?php endif; ?>
  </div>
 <?php endif; ?>
 <form method="post" enctype="multipart/form-data" class="cat-form"><?= $csrf ?>
  <input type="hidden" name="mode" value="<?= $isNew ? 'new' : 'edit' ?>">
  <fieldset><legend>1. Identificazione</legend><div class="cat-grid">
   <?php $text('id', 'Codice prodotto', ['required' => true, 'maxlength' => 60, 'pattern' => '[a-z0-9][a-z0-9-]{1,58}[a-z0-9]', 'readonly' => !$isNew, 'hint' => $isNew ? 'Minuscole, numeri e trattini, es. nduja-200. Non si cambia più: lo usano ordini e lotti.' : 'Il codice non si cambia: lo usano ordini e lotti.']); ?>
   <?php $text('ean', 'Codice a barre (EAN)', ['maxlength' => 14, 'inputmode' => 'numeric', 'hint' => 'Facoltativo, dalla confezione.']); ?>
   <?php $select('status', 'Stato', $statusLabel, ['hint' => '"Attivo" = pubblicabile nello shop; richiede i dati obbligatori.']); ?>
   <?php $select('category_id', 'Categoria', array_map(fn($c) => $c['names']['it'] ?? $c['id'], $d['categories']), ['required' => true, 'empty' => '— scegli —']); ?>
   <?php $select('kind', 'Tipo di prodotto', ['food' => 'Alimentare', 'nonfood' => 'Non alimentare (artigianato, casa, cosmetica)']); ?>
   <?php $text('brand', 'Marchio', ['maxlength' => 120]); ?>
  </div></fieldset>

  <fieldset><legend>2. Nomi e testi per il cliente</legend>
   <p class="cat-help">L'italiano è obbligatorio. Negli ingredienti scrivi gli allergeni tra asterischi, es. <code>farina di *grano*</code>: nello shop e sulle etichette compaiono in grassetto. Ingredienti e allergeni tradotti vanno riletti da un madrelingua.</p>
   <?php foreach ($langs as $l => $lname): ?>
    <details class="cat-lang"<?= $l === 'it' || array_filter(array_keys($errors), fn($k) => str_starts_with($k, "t_$l")) ? ' open' : '' ?>><summary><?= $h($lname) ?><?= ($get("t.$l.name") ?? '') === '' ? ' — da compilare' : ' — '.$h($get("t.$l.name")) ?></summary><div class="cat-grid">
     <?php $text("t.$l.name", 'Nome', ['maxlength' => 120, 'required' => $l === 'it', 'err' => "t_{$l}_name"]); ?>
     <?php $text("t.$l.variant", 'Variante (se l\'ingrediente ha più tipi in vendita)', ['maxlength' => 60, 'placeholder' => $l === 'it' ? 'affumicata' : '', 'err' => "t_{$l}_variant"]); ?>
     <?php $text("t.$l.format", 'Formato visibile', ['maxlength' => 60, 'placeholder' => $l === 'it' ? 'busta da 500 g' : '', 'err' => "t_{$l}_format"]); ?>
     <?php $area("t.$l.desc", 'Descrizione breve', ['maxlength' => 400, 'rows' => 2]); ?>
     <?php $area("t.$l.ingredients", 'Ingredienti (alimentari)', ['maxlength' => 2000, 'rows' => 3]); ?>
     <?php $area("t.$l.storage", 'Modalità di conservazione', ['maxlength' => 300, 'rows' => 2]); ?>
     <?php $area("t.$l.usage", 'Modalità d\'uso / preparazione', ['maxlength' => 600, 'rows' => 2]); ?>
     <?php $area("t.$l.warnings", 'Avvertenze', ['maxlength' => 600, 'rows' => 2]); ?>
     <?php $area("t.$l.materials", 'Materiali e composizione (non alimentari)', ['maxlength' => 300, 'rows' => 2]); ?>
    </div></details>
   <?php endforeach; ?>
  </fieldset>

  <?php $site = catalogSiteConfig(); ?>
  <fieldset><legend>Collegamenti con il sito</legend>
   <p class="cat-help">Collega il prodotto alla pagina del sito che ne descrive la famiglia (<?= $h($site['family']['label']) ?>, slug italiano<?= isset($site['family']['example']) ? ', es. <code>'.$h($site['family']['example']).'</code>' : '' ?>): il prodotto compare in quella pagina, nelle pagine che la citano e negli articoli che lo nominano, e lo shop rimanda a tutte queste pagine. Se la famiglia ha più varianti in vendita, compila anche <em>Variante</em> nei testi e i nomi con cui la variante compare negli articoli. Regole: <code>docs/tps/PUBBLICAZIONI.md</code>.</p>
   <div class="cat-grid">
   <?php $text('family_ref', $site['family']['label'], ['maxlength' => 80, 'pattern' => '[a-z0-9-]{2,80}', 'placeholder' => (string)($site['family']['example'] ?? '')]); ?>
   <?php foreach ($langs as $l => $lname) $text("alias.$l", "Nomi nei testi — $lname", ['maxlength' => 600, 'err' => "alias_$l", 'hint' => $l === 'it' ? 'Separati da virgole. Lascia vuoto se basta il nome della pagina della famiglia.' : null]); ?>
   </div>
  </fieldset>
  <?php if ($site['fields']): ?>
  <fieldset><legend>Campi di questo sito</legend><div class="cat-grid">
   <?php foreach ($site['fields'] as $f) {
    $lab = $f['label'].(empty($f['public']) ? ' — non pubblicato' : '');
    if ($f['type'] === 'select') $select('x.'.$f['key'], $lab, (array)$f['options'], ['empty' => '—', 'err' => 'x_'.$f['key']]);
    elseif ($f['type'] === 'bool') $check('x.'.$f['key'], $lab);
    elseif ($f['type'] === 'int') $text('x.'.$f['key'], $lab, ['type' => 'number', 'min' => $f['min'] ?? null, 'max' => $f['max'] ?? null, 'err' => 'x_'.$f['key']]);
    else $text('x.'.$f['key'], $lab, ['maxlength' => (int)($f['max'] ?? 300), 'err' => 'x_'.$f['key']]);
   } ?>
  </div></fieldset>
  <?php endif; ?>

  <fieldset><legend>3. Produttore e origine</legend><div class="cat-grid">
   <?php $text('producer', 'Produttore (o chi immette in commercio)', ['maxlength' => 160]); ?>
   <?php $text('producer_address', 'Indirizzo del produttore', ['maxlength' => 255, 'wide' => true]); ?>
   <?php $text('origin', 'Origine / provenienza', ['maxlength' => 120, 'hint' => 'Obbligatoria per alcuni prodotti (es. olio, miele).']); ?>
  </div></fieldset>

  <fieldset><legend>4. Confezione, misure e peso — per il configuratore del pacco</legend>
   <p class="cat-help">Misura la confezione chiusa, nel suo punto più largo. Da questi dati lo shop calcola lo spazio nel pacco e il pacco da usare.</p>
   <div class="cat-grid">
   <?php $select('pack', 'Tipo di confezione', CATALOG_PACKS, ['required' => true, 'empty' => '— scegli —', 'hint' => 'Niente vetro né ceramica (regole InPost).']); ?>
   <?php $text('net_amount', 'Quantità netta', ['type' => 'number', 'min' => 1, 'max' => 100000]); ?>
   <?php $select('net_unit', 'Unità', CATALOG_UNITS); ?>
   <?php $text('size_l', 'Lunghezza (mm)', ['type' => 'number', 'min' => 1, 'max' => 2000]); ?>
   <?php $text('size_w', 'Larghezza (mm)', ['type' => 'number', 'min' => 1, 'max' => 2000]); ?>
   <?php $text('size_h', 'Altezza (mm)', ['type' => 'number', 'min' => 1, 'max' => 2000]); ?>
   <?php $text('gross_g', 'Peso lordo (g)', ['type' => 'number', 'min' => 1, 'max' => 30000, 'hint' => 'Prodotto con la sua confezione.']); ?>
   </div>
   <div class="cat-checks">
   <?php $check('fragile', 'Fragile', 'Nel pacco occupa il '.(int)round(($d['shop']['capacity']['fragile_factor'] - 1) * 100).'% di spazio in più per le protezioni.'); ?>
   <?php $check('heat_sensitive', 'Teme il caldo', 'Gli ordini che lo contengono vanno solo nei negozi InPost, mai nei locker.'); ?>
   </div>
  </fieldset>

  <fieldset class="cat-food"><legend>5. Etichetta alimentare (solo alimentari)</legend>
   <div class="cat-grid">
   <?php $select('date_type', 'Tipo di data', CATALOG_DATE_TYPES); ?>
   <?php $text('shelf_life_days', 'Durata dalla produzione (giorni)', ['type' => 'number', 'min' => 1, 'max' => 3650]); ?>
   <?php $text('min_residual_days', 'Vita residua minima all\'arrivo (giorni)', ['type' => 'number', 'min' => 0, 'max' => 3650, 'hint' => 'Il sourcing chiede 270–365 giorni. Al carico del lotto il sistema avvisa se è sotto.']); ?>
   </div>
   <h3>Allergeni presenti</h3>
   <div class="cat-checks cat-cols"><?php $multi('allergens', CATALOG_ALLERGENS); ?></div>
   <div class="cat-checks"><?php $check('allergens_none', 'Nessuno dei 14 allergeni', 'Spunta solo se l\'etichetta del produttore lo conferma.'); ?></div>
   <details<?= $get('traces') ? ' open' : '' ?>><summary>Può contenere tracce di… (facoltativo)</summary><div class="cat-checks cat-cols"><?php $multi('traces', CATALOG_ALLERGENS); ?></div></details>
   <h3>Dichiarazione nutrizionale per 100 g / 100 ml</h3>
   <div class="cat-grid cat-nutri"><?php foreach (CATALOG_NUTRITION as $k => $label) $text("nutrition.$k", $label, ['inputmode' => 'decimal', 'maxlength' => 7, 'err' => "nutrition_$k"]); ?></div>
  </fieldset>

  <fieldset class="cat-nonfood"><legend>6. Non alimentari</legend>
   <div class="cat-checks cat-cols"><?php $multi('compliance', CATALOG_COMPLIANCE); ?></div>
   <div class="cat-grid"><?php $text('unit_value', 'Valore unitario (€) per l\'assicurazione', ['inputmode' => 'decimal', 'err' => 'unit_value_cents', 'hint' => 'InPost risarcisce al massimo 25 € per evento.']); ?></div>
  </fieldset>

  <fieldset><legend>7. Prezzo, IVA e acquisto</legend><div class="cat-grid">
   <?php $text('price', 'Prezzo di vendita (€, IVA inclusa)', ['inputmode' => 'decimal', 'err' => 'price_cents', 'placeholder' => '6,90']); ?>
   <?php $select('vat_rate', 'Aliquota IVA', array_combine(array_map('strval', CATALOG_VAT), array_map(fn($v) => $v.'%', CATALOG_VAT))); ?>
   <?php $text('cost', 'Costo d\'acquisto (€) — riservato', ['inputmode' => 'decimal', 'err' => 'cost_cents', 'hint' => 'Non va mai sul sito.']); ?>
   <?php $text('supplier', 'Fornitore — riservato', ['maxlength' => 160]); ?>
   <?php $text('supplier_code', 'Codice articolo del fornitore', ['maxlength' => 60]); ?>
   <?php $text('units_per_case', 'Pezzi per cartone', ['type' => 'number', 'min' => 1, 'max' => 10000]); ?>
   <?php $text('min_order', 'Ordine minimo', ['maxlength' => 60, 'placeholder' => 'es. 2 cartoni']); ?>
   <?php $select('stock_mode', 'Disponibilità nello shop', ['lots' => 'Dalla giacenza dei lotti (consigliato per alimentari)', 'free' => 'Sempre disponibile (su ordinazione)']); ?>
   </div>
   <div class="cat-checks">
   <?php $check('price_confirmed', 'Prezzo confermato', 'Senza conferma il prodotto è visibile solo su staging.'); ?>
   <?php $check('sold_single', 'Vendibile come prodotto singolo', 'Se togli la spunta, entra nel pacco solo dentro una ricetta.'); ?>
   </div>
  </fieldset>

  <fieldset><legend>8. Foto</legend>
   <?php $imgs = $prod['images'] ?? []; if ($imgs): ?><ul class="cat-photos"><?php foreach ($imgs as $i => $f): ?>
    <li><?= $img($f, catalogName($prod)) ?><label class="cat-check"><input type="radio" name="photo_main" value="<?= $h($f) ?>"<?= $i === 0 ? ' checked' : '' ?>> <span>Principale</span></label><label class="cat-check"><input type="checkbox" name="photo_remove[]" value="<?= $h($f) ?>"> <span>Rimuovi</span></label></li>
   <?php endforeach; ?></ul><?php endif; ?>
   <label class="cat-field cat-wide"><span>Aggiungi una foto (JPG, PNG o WebP, massimo <?= $h(ini_get('upload_max_filesize') ?: '6M') ?>; fino a <?= CATALOG_MAX_IMAGES ?> foto)</span><input type="file" name="photo" accept="image/jpeg,image/png,image/webp"<?= $bad('photo') ?>></label>
   <p class="cat-help">Usa foto autorizzate dal produttore. Le foto vengono ridimensionate e ripulite dai dati di scatto.</p>
  </fieldset>

  <fieldset><legend>9. Note interne</legend><?php $area('notes', 'Note (non pubblicate)', ['maxlength' => 2000, 'rows' => 3]); ?></fieldset>
  <div class="cat-actions"><button name="action" value="catalog_product_save">Salva prodotto</button> <a href="?section=products">Annulla</a></div>
 </form>
</section>
<?php endif; ?>

<?php elseif ($tab === 'products'):
 $f = $d['filter'];
 $rows = array_filter($d['products'], fn($p) => ($f['cat'] === '' || $p['category_id'] === $f['cat']) && ($f['status'] === '' || $p['status'] === $f['status'])
  && ($f['q'] === '' || stripos($p['id'].' '.catalogName($p).' '.$p['producer'].' '.($p['ean'] ?? ''), $f['q']) !== false));
?>
<section class="panel cat-ai">
 <h2>Censisci con l'assistente AI</h2>
 <?php $errorBox('catalog_ai_lookup'); ?>
 <?php if (!$d['ai_ready']): ?>
  <p class="cat-help">L'assistente non è ancora attivo su questo server: manca la chiave API di Claude. Si attiva con il workflow GitHub "cPanel - chiave AI".</p>
 <?php else: $in = ($form['form'] ?? '') === 'catalog_ai_lookup' ? $form['input'] : []; ?>
  <p class="cat-help">Scrivi il codice a barre, il nome o una descrizione. Claude cerca il prodotto (sito del produttore, Open Food Facts, rivenditori), compila una <strong>bozza</strong> della scheda e la traduce in inglese, polacco, spagnolo e francese. Prima di salvare controlla tutto sull'etichetta reale e misura e pesa la confezione: l'AI può sbagliare.</p>
  <form method="post" class="cat-form cat-ai-form" data-ai="Ricerca in corso… può servire fino a un minuto"><?= $csrf ?>
   <div class="cat-grid">
    <?php $text('ai_query', 'Codice a barre, nome o descrizione', ['required' => true, 'maxlength' => 200, 'placeholder' => "es. 8001234567897 · 'Nduja di Spilinga 200 g Salumificio …", 'wide' => true]); ?>
    <?php $text('ai_extra', 'Indicazioni in più (facoltativo)', ['maxlength' => 500, 'placeholder' => 'es. versione in latta, produttore di Tropea', 'wide' => true]); ?>
   </div>
   <div class="cat-actions cat-actions-inline"><button name="action" value="catalog_ai_lookup">Cerca e compila con l'AI</button><span class="cat-help" data-ai-status hidden>Claude sta cercando il prodotto e traducendo i testi…</span></div>
  </form>
 <?php endif; ?>
</section>

<section class="panel">
 <div class="cat-toolbar">
  <a class="staff-link" href="?section=products&amp;new=1">+ Nuovo prodotto</a>
  <form method="get" class="cat-filter"><input type="hidden" name="section" value="products">
   <label><span>Cerca</span><input type="search" name="q" value="<?= $h($f['q']) ?>" placeholder="nome, codice, produttore, EAN"></label>
   <label><span>Categoria</span><select name="cat"><option value="">Tutte</option><?php foreach ($d['categories'] as $c): ?><option value="<?= $h($c['id']) ?>"<?= $f['cat'] === $c['id'] ? ' selected' : '' ?>><?= $h($c['names']['it'] ?? $c['id']) ?></option><?php endforeach; ?></select></label>
   <label><span>Stato</span><select name="status"><option value="">Tutti</option><?php foreach ($statusLabel as $k => $v): ?><option value="<?= $h($k) ?>"<?= $f['status'] === $k ? ' selected' : '' ?>><?= $h($v) ?></option><?php endforeach; ?></select></label>
   <button>Filtra</button>
  </form>
 </div>
 <?php if (!$d['products']): ?>
  <p>Nessun prodotto in anagrafica. Finché non pubblichi, lo shop mostra i prodotti di prova del repository.</p>
 <?php elseif (!$rows): ?><p>Nessun prodotto con questi filtri.</p>
 <?php else: ?>
 <div class="table-wrap"><table class="cat-table">
  <thead><tr><th>Foto</th><th>Prodotto</th><th>Categoria</th><th>Stato</th><th>Prezzo</th><th>Misure · peso</th><th>Giacenza</th><th>Completezza</th></tr></thead>
  <tbody><?php foreach ($rows as $p): $c = catalogCompleteness($p); ?>
   <tr>
    <td><?= $p['images'] ? $img($p['images'][0]) : '<span class="cat-nophoto" aria-label="Nessuna foto">—</span>' ?></td>
    <td><a href="?section=products&amp;edit=<?= $h(rawurlencode($p['id'])) ?>"><strong><?= $h(catalogName($p)) ?></strong></a><br><small><?= $h($p['id']) ?><?= $p['producer'] !== '' ? ' · '.$h($p['producer']) : '' ?><?= $p['kind'] === 'nonfood' ? ' · non alimentare' : '' ?></small></td>
    <td><?= $h($catName($p['category_id'])) ?></td>
    <td><?= $badge($p['status'] === 'active' ? 'ok' : ($p['status'] === 'draft' ? 'warn' : 'muted'), $statusLabel[$p['status']]) ?><?= $p['sold_single'] ? '' : '<br><small>solo in ricetta</small>' ?></td>
    <td><?= $p['price_cents'] !== null ? $h(catalogMoney($p['price_cents'])).' €' : '—' ?><?= $p['price_cents'] !== null && !$p['price_confirmed'] ? '<br>'.$badge('warn', 'da confermare') : '' ?></td>
    <td><?= $p['size_l'] && $p['size_w'] && $p['size_h'] ? $h($p['size_l'].'×'.$p['size_w'].'×'.$p['size_h']).' mm' : '—' ?><br><small><?= $p['gross_g'] ? $h($p['gross_g']).' g' : '' ?><?= $p['fragile'] ? ' · fragile' : '' ?><?= $p['heat_sensitive'] ? ' · teme il caldo' : '' ?></small></td>
    <td><?php if ($p['stock_mode'] === 'lots'): ?><a href="?section=stock&amp;product=<?= $h(rawurlencode($p['id'])) ?>"><?= (int)($d['stock'][$p['id']] ?? 0) ?> pz</a><?php else: ?><small>su ordinazione</small><?php endif; ?></td>
    <td><?= $c['blocking'] ? $badge('bad', count($c['blocking']).' obbligatori') : $badge('ok', 'ok') ?><?= $c['warnings'] ? ' '.$badge('warn', count($c['warnings']).' da completare') : '' ?></td>
   </tr>
  <?php endforeach; ?></tbody>
 </table></div>
 <?php endif; ?>
</section>

<?php elseif ($tab === 'recipes' && ($d['new'] || $d['edit'] !== null)):
 $isNew = $d['new'];
 $rec = $isNew ? null : ($d['recipes'][$d['edit']] ?? null);
 if (!$isNew && !$rec): ?><section class="panel"><p>Ricetta non trovata. <a href="?section=products&amp;tab=recipes">Torna all'elenco</a></p></section><?php else:
 $in = ($form['form'] ?? '') === 'catalog_recipe_save' ? $form['input'] : ($rec ? catalogRecipeToInput($rec) : ['status' => 'draft', 'serves' => '4', 'minutes' => '30']);
 $prodOptions = array_map(fn($p) => catalogName($p).' ('.$p['id'].')'.($p['status'] !== 'active' ? ' — '.$statusLabel[$p['status']] : ''), $d['products']);
 $lines = array_values(is_array($in['line'] ?? null) ? $in['line'] : []);
 $target = max(8, count($lines) + 3);
 while (count($lines) < $target) $lines[] = ['product' => '', 'qty' => '1'];
?>
<section class="panel cat-form-panel">
 <p><a href="?section=products&amp;tab=recipes">← Elenco ricette</a></p>
 <h2><?= $isNew ? 'Nuova ricetta INT\'UPAKK' : $h(catalogName($rec)).' <small>'.$h($rec['id']).' · distinta v'.(int)$rec['bom_version'].' · modificata il '.$h($rec['updated_at']).' UTC</small>' ?></h2>
 <?php $errorBox('catalog_recipe_save'); $errorBox('catalog_ai_translate'); ?>
 <?php if (!$isNew && $d['ai_ready']): ?>
  <form method="post" class="cat-inline cat-ai-tr" data-ai="Traduzione in corso…"><?= $csrf ?><input type="hidden" name="id" value="<?= $h($rec['id']) ?>"><input type="hidden" name="kind" value="recipe">
   <button name="action" value="catalog_ai_translate">Traduci con l'AI le lingue mancanti</button>
   <label class="cat-check"><input type="checkbox" name="overwrite" value="1"> <span>Rifai anche le traduzioni esistenti</span></label>
  </form>
 <?php endif; ?>
 <form method="post" class="cat-form"><?= $csrf ?><input type="hidden" name="mode" value="<?= $isNew ? 'new' : 'edit' ?>">
  <fieldset><legend>Ricetta</legend><div class="cat-grid">
   <?php $text('id', 'Codice ricetta', ['required' => true, 'maxlength' => 60, 'readonly' => !$isNew, 'pattern' => '[a-z0-9][a-z0-9-]{1,58}[a-z0-9]']); ?>
   <?php $select('status', 'Stato', $statusLabel, ['hint' => 'Attiva solo se tutti i prodotti nel pacco sono attivi.']); ?>
   <?php $text('serves', 'Persone', ['type' => 'number', 'min' => 1, 'max' => 20, 'required' => true]); ?>
   <?php $text('minutes', 'Tempo (minuti)', ['type' => 'number', 'min' => 1, 'max' => 600, 'required' => true]); ?>
   <?php $text('price', 'Prezzo della ricetta (€)', ['inputmode' => 'decimal', 'err' => 'price_cents']); ?>
   <?php $bundle = catalogSiteConfig()['bundle']; $text('page_ref', $bundle['label'], ['maxlength' => 80, 'pattern' => '[a-z0-9-]{2,80}', 'placeholder' => (string)($bundle['example'] ?? ''), 'hint' => isset($bundle['name']) ? 'Slug italiano della pagina: il box si chiama «'.$bundle['name'].'» e la pagina mostra «Compra il box».' : 'Slug italiano della pagina.']); ?>
   </div><div class="cat-checks"><?php $check('price_confirmed', 'Prezzo confermato'); ?></div>
  </fieldset>
  <fieldset><legend>Nel pacco (distinta)</legend>
   <p class="cat-help">Le stesse referenze di più ricette si sommano nel pacco del cliente. Se cambi la distinta, la versione sale: gli ordini già fatti conservano quella acquistata.</p>
   <table class="cat-bom"><thead><tr><th>Prodotto</th><th>Quantità</th></tr></thead><tbody>
   <?php foreach ($lines as $i => $l): ?><tr>
    <td><select name="line[<?= $i ?>][product]" aria-label="Prodotto riga <?= $i + 1 ?>"><option value="">—</option><?php foreach ($prodOptions as $pid => $lab): ?><option value="<?= $h($pid) ?>"<?= ($l['product'] ?? '') === $pid ? ' selected' : '' ?>><?= $h($lab) ?></option><?php endforeach; ?></select></td>
    <td><input type="number" name="line[<?= $i ?>][qty]" min="1" max="20" value="<?= $h($l['qty'] ?? '1') ?>" aria-label="Quantità riga <?= $i + 1 ?>"></td>
   </tr><?php endforeach; ?>
   </tbody></table>
  </fieldset>
  <fieldset><legend>Testi</legend>
   <?php foreach ($langs as $l => $lname): ?>
    <details class="cat-lang"<?= $l === 'it' ? ' open' : '' ?>><summary><?= $h($lname) ?><?= ($get("t.$l.name") ?? '') === '' ? ' — da compilare' : ' — '.$h($get("t.$l.name")) ?></summary><div class="cat-grid">
     <?php $text("t.$l.name", 'Nome', ['maxlength' => 120, 'required' => $l === 'it', 'err' => "t_{$l}_name"]); ?>
     <?php $area("t.$l.desc", 'Descrizione', ['maxlength' => 400, 'rows' => 2]); ?>
     <?php $area("t.$l.procure", 'Ingredienti da procurare (uno per riga)', ['maxlength' => 600, 'rows' => 3]); ?>
     <?php $area("t.$l.steps", 'Preparazione (va anche sulla packing list)', ['maxlength' => 3000, 'rows' => 5]); ?>
    </div></details>
   <?php endforeach; ?>
  </fieldset>
  <div class="cat-actions"><button name="action" value="catalog_recipe_save">Salva ricetta</button> <a href="?section=products&amp;tab=recipes">Annulla</a></div>
 </form>
</section>
<?php endif; ?>

<?php elseif ($tab === 'recipes'): ?>
<section class="panel">
 <div class="cat-toolbar"><a class="staff-link" href="?section=products&amp;tab=recipes&amp;new=1">+ Nuova ricetta</a></div>
 <?php if (!$d['recipes']): ?><p>Nessuna ricetta. Crea prima i prodotti, poi componi le ricette scegliendoli dall'anagrafica.</p><?php else: ?>
 <div class="table-wrap"><table class="cat-table"><thead><tr><th>Ricetta</th><th>Stato</th><th>Nel pacco</th><th>Prezzo</th><th>Prezzo dei singoli</th></tr></thead><tbody>
 <?php foreach ($d['recipes'] as $r): $sum = 0; foreach ($r['lines'] as $pid => $q) $sum += ($d['products'][$pid]['price_cents'] ?? 0) * $q; ?>
  <tr><td><a href="?section=products&amp;tab=recipes&amp;edit=<?= $h(rawurlencode($r['id'])) ?>"><strong><?= $h(catalogName($r)) ?></strong></a><br><small><?= $h($r['id']) ?> · <?= (int)$r['serves'] ?> persone · <?= (int)$r['minutes'] ?> min · distinta v<?= (int)$r['bom_version'] ?></small></td>
   <td><?= $badge($r['status'] === 'active' ? 'ok' : ($r['status'] === 'draft' ? 'warn' : 'muted'), $statusLabel[$r['status']]) ?></td>
   <td><ul class="cat-mini"><?php foreach ($r['lines'] as $pid => $q): ?><li><?= (int)$q ?>× <?= $h(isset($d['products'][$pid]) ? catalogName($d['products'][$pid]) : $pid) ?></li><?php endforeach; ?></ul></td>
   <td><?= $r['price_cents'] !== null ? $h(catalogMoney($r['price_cents'])).' €' : '—' ?><?= $r['price_cents'] !== null && !$r['price_confirmed'] ? '<br>'.$badge('warn', 'da confermare') : '' ?></td>
   <td><?= $h(catalogMoney($sum)) ?> €</td></tr>
 <?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>

<?php elseif ($tab === 'categories'): $in = ($form['form'] ?? '') === 'catalog_category_save' ? $form['input'] : []; ?>
<section class="panel">
 <?php $errorBox('catalog_category_save'); ?>
 <p class="cat-help">Le categorie diventano i filtri dello shop, nell'ordine indicato. Una categoria disattivata non si può assegnare ai nuovi prodotti ma resta su quelli esistenti.</p>
 <div class="table-wrap"><table class="cat-table"><thead><tr><th>Codice</th><th>Ordine</th><?php foreach ($langs as $l => $ln): ?><th><?= $h(strtoupper($l)) ?></th><?php endforeach; ?><th>Prodotti</th><th></th></tr></thead><tbody>
 <?php $counts = array_count_values(array_column($d['products'], 'category_id')); foreach ($d['categories'] as $c): $fid = 'cat-'.$c['id']; ?>
  <tr><td><strong><?= $h($c['id']) ?></strong><?= $c['active'] ? '' : '<br>'.$badge('muted', 'disattivata') ?></td>
   <td><input form="<?= $h($fid) ?>" type="number" name="sort" min="0" max="9999" value="<?= (int)$c['sort'] ?>" aria-label="Ordine <?= $h($c['id']) ?>"></td>
   <?php foreach ($langs as $l => $ln): ?><td><input form="<?= $h($fid) ?>" name="name[<?= $h($l) ?>]" maxlength="60" value="<?= $h($c['names'][$l] ?? '') ?>" aria-label="Nome <?= $h($ln) ?> di <?= $h($c['id']) ?>"<?= $l === 'it' ? ' required' : '' ?>></td><?php endforeach; ?>
   <td><?= (int)($counts[$c['id']] ?? 0) ?></td>
   <td><form id="<?= $h($fid) ?>" method="post"><?= $csrf ?><input type="hidden" name="id" value="<?= $h($c['id']) ?>"><label class="cat-check"><input type="checkbox" name="inactive" value="1"<?= $c['active'] ? '' : ' checked' ?>> <span>Disattiva</span></label><button name="action" value="catalog_category_save">Salva</button></form></td></tr>
 <?php endforeach; ?></tbody></table></div>
 <h3>Nuova categoria</h3>
 <form method="post" class="cat-form"><?= $csrf ?><div class="cat-grid">
  <?php $text('id', 'Codice', ['required' => true, 'maxlength' => 40, 'placeholder' => 'es. formaggi']); ?>
  <?php $text('sort', 'Ordine', ['type' => 'number', 'min' => 0, 'max' => 9999]); ?>
  <?php foreach ($langs as $l => $ln) $text("name.$l", 'Nome '.$ln, ['maxlength' => 60, 'required' => $l === 'it', 'err' => 'name']); ?>
 </div><div class="cat-actions"><button name="action" value="catalog_category_save">Crea categoria</button></div></form>
</section>

<?php else: /* publish */
 $active = array_filter($d['products'], fn($p) => $p['status'] === 'active');
 $activeRec = array_filter($d['recipes'], fn($r) => $r['status'] === 'active');
 $unconfirmed = array_filter($active, fn($p) => !$p['price_confirmed']);
 $pub = $d['published'];
?>
<section class="panel">
 <h2>Pubblicazione sullo shop</h2>
 <?php $errorBox('catalog_publish'); $errorBox('catalog_unpublish'); ?>
 <?php if ($pub): ?>
  <p role="status"><?= $badge('ok', 'Shop collegato all\'anagrafica') ?> versione <?= (int)$pub['version'] ?>, pubblicata il <?= $h($pub['published_at'] ?? '') ?> (UTC): <?= count($pub['products']) ?> prodotti, <?= count($pub['recipes']) ?> ricette.</p>
 <?php else: ?>
  <p role="status"><?= $badge('warn', 'Shop con prodotti di prova') ?> Lo shop mostra ancora i prodotti segnaposto del repository. Pubblica per sostituirli con l'anagrafica.</p>
 <?php endif; ?>
 <ul>
  <li><strong><?= count($active) ?></strong> prodotti attivi su <?= count($d['products']) ?><?= $unconfirmed ? ' — '.count($unconfirmed).' con prezzo da confermare (in produzione non si vendono)' : '' ?>.</li>
  <li><strong><?= count($activeRec) ?></strong> ricette attive su <?= count($d['recipes']) ?>.</li>
  <li>Va nello shop solo ciò che è <strong>Attivo</strong>. Costi, fornitori e note interne non vengono mai pubblicati.</li>
  <li>La disponibilità segue la giacenza dei lotti in tempo reale: non serve ripubblicare dopo un carico di merce.</li>
 </ul>
 <?php if ($d['can']['publish']): ?>
 <form method="post" class="cat-form"><?= $csrf ?>
  <label class="cat-check"><input type="checkbox" name="confirm" value="yes" required> <span>Ho controllato i prodotti attivi: pubblica sullo shop.</span></label>
  <div class="cat-actions"><button name="action" value="catalog_publish">Pubblica sullo shop</button></div>
 </form>
 <?php if ($pub): ?><details><summary>Ritira la pubblicazione</summary><form method="post" class="cat-form"><?= $csrf ?>
  <p>Lo shop torna ai prodotti di prova del repository. L'anagrafica non viene toccata.</p>
  <label class="cat-check"><input type="checkbox" name="confirm" value="yes" required> <span>Confermo il ritiro.</span></label>
  <button name="action" value="catalog_unpublish">Ritira pubblicazione</button></form></details><?php endif; ?>
 <?php else: ?><p>La pubblicazione spetta all'E-commerce Manager o all'Amministratore Operativo.</p><?php endif; ?>
 <?php if ($d['publish_log']): ?><h3>Ultime pubblicazioni</h3><ul class="cat-mini"><?php foreach ($d['publish_log'] as $l): ?><li><?= $h($l['at'] ?? '') ?> · v<?= (int)($l['version'] ?? 0) ?> · <?= (int)($l['products'] ?? 0) ?> prodotti, <?= (int)($l['recipes'] ?? 0) ?> ricette · <?= $h($l['by'] ?? '') ?></li><?php endforeach; ?></ul><?php endif; ?>
</section>
<?php endif; ?>

<?php else: /* stock */
 $lotProducts = array_filter($d['products'], fn($p) => $p['stock_mode'] === 'lots' && $p['status'] !== 'archived');
 $in = ($form['form'] ?? '') === 'catalog_lot_add' ? $form['input'] : ['product_id' => $d['product'] ?? '', 'received_at' => $d['today']];
?>
<section class="panel cat-head">
 <h2>Lotti e scadenze</h2>
 <p>Ogni consegna del fornitore è un lotto con la sua scadenza. All'impacchettamento si prende <strong>prima ciò che scade prima</strong>. Nello shop si vendono solo i pezzi di lotti validi che scadono tra più di <?= CATALOG_SELL_MARGIN_DAYS ?> giorni.</p>
</section>
<section class="panel">
 <h2>Carico merce</h2>
 <?php $errorBox('catalog_lot_add'); ?>
 <?php if (!$d['products']): ?><p>Prima inserisci i prodotti in <a href="?section=products">Anagrafica prodotti</a>.</p><?php else: ?>
 <form method="post" class="cat-form"><?= $csrf ?><div class="cat-grid">
  <?php $select('product_id', 'Prodotto', array_map(fn($p) => catalogName($p).' ('.$p['id'].')', array_filter($d['products'], fn($p) => $p['status'] !== 'archived')), ['required' => true, 'empty' => '— scegli —']); ?>
  <?php $text('lot_code', 'Lotto (come sulla confezione)', ['required' => true, 'maxlength' => 40]); ?>
  <?php $text('expiry', 'Scadenza / TMC', ['type' => 'date', 'hint' => 'Obbligatoria per gli alimentari.']); ?>
  <?php $text('received_at', 'Arrivato il', ['type' => 'date', 'max' => $d['today']]); ?>
  <?php $text('qty', 'Pezzi ricevuti', ['type' => 'number', 'min' => 1, 'max' => 100000, 'required' => true]); ?>
  <?php $text('supplier_doc', 'Documento di trasporto (DDT)', ['maxlength' => 60]); ?>
  <?php $text('cost', 'Costo unitario (€) — riservato', ['inputmode' => 'decimal']); ?>
  <?php $text('notes', 'Note', ['maxlength' => 255, 'wide' => true]); ?>
 </div><div class="cat-actions"><button name="action" value="catalog_lot_add">Carica lotto</button></div></form>
 <?php endif; ?>
</section>

<?php if ($d['product']): $p = $d['products'][$d['product']]; $lots = $d['lots_by'][$p['id']] ?? []; $fefo = array_column(catalogPickOrder($lots, $d['today']), 'id'); $upd = ($form['form'] ?? '') === 'catalog_lot_update'; ?>
<section class="panel">
 <p><a href="?section=stock">← Tutti i prodotti</a></p>
 <h2><?= $h(catalogName($p)) ?> <small><?= $h($p['id']) ?> · vendibili <?= (int)($d['stock'][$p['id']] ?? 0) ?> pz</small></h2>
 <?php $errorBox('catalog_lot_update'); ?>
 <?php if (!$lots): ?><p>Nessun lotto caricato.</p><?php else: ?>
 <div class="table-wrap"><table class="cat-table"><thead><tr><th>Prelievo per le spedizioni</th><th>Lotto</th><th>Scadenza</th><th>Arrivo</th><th>Ricevuti</th><th>Disponibili</th><th>Stato</th><th>Rettifica o blocco</th></tr></thead><tbody>
 <?php foreach ($lots as $l): $pos = array_search((int)$l['id'], array_map('intval', $fefo), true); ?>
  <tr<?= $pos === 0 ? ' class="cat-next"' : '' ?>><td><?= $pos === false ? ($l['status'] === 'ok' && (int)$l['qty_available'] > 0 ? $badge('warn', 'non spedibile') : '—') : ($pos === 0 ? $badge('ok', 'prendi questo') : (int)$pos + 1) ?></td>
   <td><strong><?= $h($l['lot_code']) ?></strong><?= $l['supplier_doc'] !== '' ? '<br><small>'.$h($l['supplier_doc']).'</small>' : '' ?></td>
   <td><?= $h($l['expiry'] ?? '—') ?> <?= $expiryBadge($l['expiry']) ?></td><td><?= $h($l['received_at']) ?></td>
   <td><?= (int)$l['qty_received'] ?></td><td><strong><?= (int)$l['qty_available'] ?></strong></td>
   <td><?= $badge(['ok' => 'ok', 'blocked' => 'warn', 'recalled' => 'bad'][$l['status']], ['ok' => 'Valido', 'blocked' => 'Bloccato', 'recalled' => 'Richiamato'][$l['status']]) ?></td>
   <td><form method="post" class="cat-inline"><?= $csrf ?><input type="hidden" name="lot_id" value="<?= (int)$l['id'] ?>"><input type="hidden" name="product_id" value="<?= $h($p['id']) ?>">
    <label><span>Pezzi</span><input type="number" name="qty" min="0" max="100000" value="<?= (int)$l['qty_available'] ?>"></label>
    <label><span>Stato</span><select name="status"><?php foreach (['ok' => 'Valido', 'blocked' => 'Bloccato', 'recalled' => 'Richiamato'] as $k => $v): ?><option value="<?= $k ?>"<?= $l['status'] === $k ? ' selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></label>
    <label><span>Motivo</span><input name="reason" maxlength="200" required placeholder="inventario, rottura, richiamo…"></label>
    <button name="action" value="catalog_lot_update">Registra</button></form></td></tr>
 <?php endforeach; ?></tbody></table></div><?php endif; ?>
 <?php if ($d['moves']): ?><details><summary>Registro movimenti (ultimi 100)</summary><div class="table-wrap"><table class="cat-table"><thead><tr><th>Data UTC</th><th>Lotto</th><th>Movimento</th><th>Pezzi</th><th>Motivo</th><th>Utente</th></tr></thead><tbody>
  <?php foreach ($d['moves'] as $m): ?><tr><td><?= $h($m['created_at']) ?></td><td><?= $h($m['lot_code']) ?></td><td><?= $h($m['kind']) ?></td><td><?= (int)$m['delta'] > 0 ? '+' : '' ?><?= (int)$m['delta'] ?></td><td><?= $h($m['reason']) ?></td><td><?= $h($m['created_by']) ?></td></tr><?php endforeach; ?>
 </tbody></table></div></details><?php endif; ?>
</section>
<?php endif; ?>

<section class="panel">
 <h2>Giacenze dei prodotti gestiti a lotti</h2>
 <?php if (!$lotProducts): ?><p>Nessun prodotto gestito a lotti.</p><?php else: ?>
 <div class="table-wrap"><table class="cat-table"><thead><tr><th>Prodotto</th><th>Vendibili</th><th>Lotti validi</th><th>Prossima scadenza</th><th>Avvisi</th></tr></thead><tbody>
 <?php foreach ($lotProducts as $p): $lots = $d['lots_by'][$p['id']] ?? []; $ok = catalogFefo($lots); $next = $ok[0]['expiry'] ?? null; $sell = (int)($d['stock'][$p['id']] ?? 0); ?>
  <tr><td><a href="?section=stock&amp;product=<?= $h(rawurlencode($p['id'])) ?>"><strong><?= $h(catalogName($p)) ?></strong></a><br><small><?= $h($p['id']) ?></small></td>
   <td><strong><?= $sell ?></strong> pz</td><td><?= count($ok) ?></td><td><?= $h($next ?? '—') ?> <?= $expiryBadge($next) ?></td>
   <td><?= $sell === 0 ? $badge('bad', 'esaurito nello shop') : '' ?><?= array_filter($lots, fn($l) => $l['status'] === 'recalled' && (int)$l['qty_available'] > 0) ? ' '.$badge('bad', 'lotto richiamato in magazzino') : '' ?></td></tr>
 <?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php endif; ?>
