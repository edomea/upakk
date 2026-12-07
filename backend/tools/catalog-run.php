<?php
declare(strict_types=1);
// Anagrafica da GitHub (contratto prodotti TPS v1, docs/tps/PUBBLICAZIONI.md), da riga di comando.
//   php catalog-run.php check <cartella catalog>                         CI: valida tutti i file, nessun database
//   php catalog-run.php snapshot <cartella catalog> <uscita.json> [--env=staging]   CI: istantanea per la build del sito
//   php catalog-run.php import [--env=staging] [--force]                 server: porta backend/catalog-files/ nell'anagrafica e pubblica
// In produzione i prodotti e i box "demo" (dati di prova) vengono sempre esclusi.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$cmd = $argv[1] ?? '';
$env = in_array('--env=staging', $argv, true) ? 'staging' : 'production';
echo gmdate('c')." anagrafica $cmd ($env)\n";
require_once __DIR__.'/../catalog/catalog-files.php';
$report = function (CatalogFileError $e): void {
 foreach ($e->errors as $file => $list) foreach ($list as $m) echo "::error file=$file::$file — $m\n";
 echo 'ESITO: ERRORE '.array_sum(array_map('count', $e->errors)).' problemi in '.count($e->errors)." file (regole: docs/tps/PUBBLICAZIONI.md)\n";
};
try {
 if ($cmd === 'check' || $cmd === 'snapshot') {
  $dir = $argv[2] ?? '';
  if (!is_dir($dir)) { echo "ESITO: ERRORE cartella $dir mancante\n"; exit(1); }
  $set = catalogFilesLoad($dir, catalogDefaultCategories());
  if ($cmd === 'check') {
   $site = catalogSiteConfig();
   // Collegamenti con il sito: famiglia e pagina del box devono esistere fra i contenuti (Markdown del repository).
   $content = dirname(__DIR__, 2).'/src/content';
   $miss = [];
   foreach ($set['products'] as $id => $p) if ($p['family_ref'] !== '' && ($site['family']['type'] ?? '') !== '' && is_dir($content) && !is_file("$content/{$site['family']['type']}/{$p['family_ref']}.md"))
    $miss["catalog/products/$id.json"][] = "family: «{$p['family_ref']}» non esiste in src/content/{$site['family']['type']}/.";
   foreach ($set['boxes'] as $id => $r) if ($r['page_ref'] !== '' && ($site['bundle']['page_type'] ?? '') !== '' && is_dir($content) && !is_file("$content/{$site['bundle']['page_type']}/{$r['page_ref']}.md"))
    $miss["catalog/boxes/$id.json"][] = "page: «{$r['page_ref']}» non esiste in src/content/{$site['bundle']['page_type']}/.";
   if ($miss) throw new CatalogFileError($miss);
   echo 'ESITO: OK '.count($set['products']).' prodotti, '.count($set['boxes']).' box ('.count($set['demo'])." di prova)\n";
   exit(0);
  }
  $out = $argv[3] ?? '';
  if ($out === '' || str_starts_with($out, '--')) { echo "ESITO: ERRORE file di uscita mancante\n"; exit(1); }
  $snap = catalogFilesSnapshot($dir, shopCatalog(), $env);
  if (!is_dir(dirname($out))) mkdir(dirname($out), 0755, true);
  file_put_contents($out, json_encode($snap, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
  echo 'ESITO: OK istantanea con '.count($snap['products']).' prodotti e '.count($snap['recipes'])." box\n";
  exit(0);
 }
 if ($cmd === 'import') {
  require __DIR__.'/../site-config.php';
  $dir = webCorePrivateDir($env);
  if (!is_file($dir.'/config.php')) { echo "ESITO: NON CONFIGURATO configurazione privata mancante\n"; exit(3); }
  $files = dirname(__DIR__).'/catalog-files';
  if (!is_dir($files)) { echo "ESITO: OK nessun file dell'anagrafica nel pacchetto\n"; exit(0); }
  $pdo = webCorePdo(webCoreDatabaseConfig(require $dir.'/config.php', $env));
  catalogSchema($pdo);
  $r = catalogFilesImport($pdo, $files, $dir, $env, gmdate('Y-m-d'), in_array('--force', $argv, true));
  foreach (['created' => 'nuovi', 'updated' => 'aggiornati', 'archived' => 'archiviati', 'demo_lots' => 'lotti di prova'] as $k => $label) if ($r[$k]) echo "$label: ".implode(', ', $r[$k])."\n";
  foreach ($r['conflicts'] as $id) echo "::warning::conflitto: «{$id}» è stato modificato a mano nell'editor e non è stato sovrascritto. Riporta la modifica nel file del repository (docs/tps/PUBBLICAZIONI.md §4).\n";
  $pub = catalogPublish($pdo, $dir, shopCatalog(), CATALOG_FILE_USER);
  echo 'ESITO: OK '.count($r['created']).' nuovi, '.count($r['updated']).' aggiornati, '.$r['same'].' invariati, '.count($r['archived']).' archiviati, '.count($r['conflicts'])." conflitti; catalogo pubblicato v{$pub['version']} ({$pub['products']} prodotti, {$pub['recipes']} box)\n";
  exit(0);
 }
 echo "ESITO: ERRORE comando sconosciuto (check, snapshot, import)\n"; exit(1);
} catch (CatalogFileError $e) { $report($e); exit(1); }
catch (CatalogInvalid $e) { echo 'ESITO: ERRORE '.implode('; ', $e->errors)."\n"; exit(1); }
catch (Throwable $e) { echo 'ESITO: ERRORE '.get_class($e).': '.$e->getMessage()."\n"; exit(1); }
