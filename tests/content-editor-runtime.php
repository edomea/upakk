<?php
declare(strict_types=1);
// TPS Content Editor caricato dal TPS Plugin Runtime come nel sito: cartella backend/plugins/tps-content-editor con
// .twc-files.json (come il workflow di pubblicazione), schemi in backend/content-schemas. Attivazione, migrazione,
// servizio "content.store", sezione del pannello, cron dei programmati.
require __DIR__ . '/../backend/plugin-runtime.php';
require_once __DIR__ . '/../backend/rbac-core.php';
set_error_handler(static function (int $no, string $msg, string $file, int $line): never { throw new ErrorException($msg, 0, $no, $file, $line); });
function ok(bool $v, string $why): void { if (!$v) throw new RuntimeException('FAIL: ' . $why); }
function rmtree(string $d): void { if (!is_dir($d)) return; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname()); rmdir($d); }
function copytree(string $src, string $dst, array $skip = []): void { mkdir($dst, 0700, true); foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $f) { $rel = substr($f->getPathname(), strlen($src) + 1); if (in_array(explode('/', $rel)[0], $skip, true) || str_ends_with($rel, '.md')) continue; $t = $dst . '/' . $rel; $f->isDir() ? mkdir($t, 0700) : copy($f->getPathname(), $t); } }

$base = sys_get_temp_dir() . '/tps-ce-rt-' . bin2hex(random_bytes(4));
$priv = $base . '/private'; mkdir($priv, 0700, true);
$plugin = $base . '/backend/plugins/tps-content-editor';
copytree(__DIR__ . '/../tps/plugins/tps-content-editor', $plugin, ['tests']);
copytree(__DIR__ . '/../backend/content-schemas', $base . '/backend/content-schemas');
// Pacchetto dei contenuti del sito, come lo aggiunge il workflow di pubblicazione.
exec('cd ' . escapeshellarg(dirname(__DIR__)) . ' && node scripts/content-export-md.mjs --out ' . escapeshellarg($base . '/backend/content-schemas/content-export.json') . ' 2>&1', $o, $rc);
ok($rc === 0, 'pacchetto dei contenuti: ' . implode(' ', $o));
file_put_contents($plugin . '/.twc-files.json', json_encode(['files' => TwcRuntime::hashTree($plugin)]));
try {
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $rt = fn() => new TwcRuntime($priv, $base . '/backend/plugins', $pdo, '0.2.0', ['login', 'logout']);
    $r = $rt();
    $d = $r->discover()['tps-content-editor'] ?? null;
    ok($d && $d['status'] === 'disabled' && $r->compatibility($d['manifest']) === '', 'scoperto, compatibile, disattivo');
    ok($r->boot() === [] && $r->sections === [], 'nessun codice eseguito prima dell\'attivazione');
    $r->activate('tps-content-editor');
    ok($pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name LIKE 'twc_p_tps_content_editor_%'")->fetchColumn() == 6, 'migrazione: 6 tabelle col prefisso del plugin');
    $r = $rt(); ok($r->boot() === [], 'caricato senza problemi');
    ok(isset($r->sections['p-tps-content-editor-contenuti']) && $r->sections['p-tps-content-editor-contenuti']['permission'] === 'plugins.manage', 'sezione del pannello');
    $store = ($r->services['content.store'])();
    ok($store instanceof TpsCeStore, 'servizio content.store');
    ok($store->languages() === ['source' => 'it', 'targets' => ['en', 'pl']], 'lingue dal progetto');
    $html = (string)$r->run('tps-content-editor', $r->sections['p-tps-content-editor-contenuti']['render']);
    ok(str_contains($html, 'Da importare: <strong>85 nuovi</strong>') && str_contains($html, 'value="content_import"') && str_contains($html, 'name="otp"'), 'sezione: import proposto con password e codice');
    ok($r->actions['content_import']['reauth'] === true && $r->actions['content_import']['permission'] === 'plugins.manage', 'import protetto');
    $msg = (string)$r->run('tps-content-editor', $r->actions['content_import']['handler'], [], '');
    ok($msg === 'Import completato: 85 nuovi, 0 aggiornati, 0 invariati.', 'import dal pannello: ' . $msg);
    $msg = (string)$r->run('tps-content-editor', $r->actions['content_import']['handler'], [], '');
    ok(str_contains($msg, '0 nuovi, 0 aggiornati, 85 invariati'), 'import ripetuto: nessuna modifica');
    $html = (string)$r->run('tps-content-editor', $r->sections['p-tps-content-editor-contenuti']['render']);
    ok(str_contains($html, 'Database allineato') && str_contains($html, '<th>EN</th><th>PL</th>') && str_contains($html, '<td>dispensa</td><td>14</td><td>14 aggiornate</td>') && str_contains($html, '7 mancanti') && str_contains($html, 'ES, FR (lingue non attive)'), 'sezione: copertura delle lingue e traduzioni conservate');
    $exp = json_decode((string)file_get_contents($base . '/backend/content-schemas/content-export.json'), true);
    ok($store->export()['checksum'] === $exp['checksum'], 'database = contenuti del sito');
    // Runtime 1.1: redazione nel pannello operativo (Post, Pagine, Media) e azioni p_ce_*
    ok(isset($r->opSections['posts'], $r->opSections['pages'], $r->opSections['media']) && $r->opSections['posts']['plugin'] === 'tps-content-editor', 'sezioni operative registrate');
    foreach (['p_ce_save', 'p_ce_translation', 'p_ce_rename', 'p_ce_rollback', 'p_ce_media_upload', 'p_ce_media_delete'] as $a) ok(isset($r->opActions[$a]), "azione operativa $a");
    ok(in_array('posts.own.draft', $r->opActions['p_ce_save']['permissions'], true) && $r->opActions['p_ce_media_delete']['permissions'] === ['media.manage'], 'permessi delle azioni operative');
    $u = ['id' => 2, 'username' => 'redazione', 'role' => 'operational_admin', 'csrf' => 'x', 'can' => static fn(string $p): bool => roleAllows('operational_admin', $p)];
    $html = (string)$r->run('tps-content-editor', $r->opSections['posts']['render'], ['type' => 'calabria'], $u);
    ok(str_contains($html, 'Articoli Calabria') && str_contains($html, '+ Nuovo') && str_contains($html, 'plugin_asset=tps-content-editor/editor.js'), 'sezione Post del pannello operativo');
    ok(operationalSectionAllowed('editor', 'posts') && operationalSectionAllowed('author', 'posts') && operationalSectionAllowed('editor', 'media') && !operationalSectionAllowed('author', 'media') && !operationalSectionAllowed('editor', 'pages') && operationalSectionAllowed('operational_admin', 'pages'), 'sezioni operative per ruolo');
    $art = ['title' => 'Prova', 'description' => 'Articolo di prova del runtime.', 'sezione' => 'luoghi', 'published' => '2026-12-06', 'draft' => true, 'correlate' => []];
    $store->save('calabria', 'prova-runtime', $art, 'Testo.', 'claude', 'scheduled', '2000-01-01 00:00');
    $html = (string)$r->run('tps-content-editor', $r->sections['p-tps-content-editor-contenuti']['render']);
    ok(str_contains($html, 'TPS Content Editor') && str_contains($html, '<td>calabria</td><td>7</td>'), 'sezione: programmato non conteggiato nell\'export');
    $res = $r->runCron(time());
    ok($res['tps-content-editor:publish-due'] === 'ok' && $store->get('calabria', 'prova-runtime')['status'] === 'published', 'cron: programmato pubblicato');
    file_put_contents($plugin . '/src/plugin.php', "\n// alterato", FILE_APPEND);
    $r = $rt(); $r->boot();
    ok($r->plugins['tps-content-editor']['status'] === 'tampered' && !isset($r->services['content.store']), 'file alterato sul server: non caricato');
    echo "TPS Content Editor nel runtime: OK\n";
} finally { rmtree($base); }
