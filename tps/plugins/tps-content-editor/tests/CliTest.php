<?php
declare(strict_types=1);
// Comandi di pubblicazione (TpsCeCli) e ponte dai Markdown: plugin non pronto, primo allineamento, ripetizione,
// contenuto modificato nell'editor mai sovrascritto, nuovo articolo dai Markdown, export identico ai Markdown.
require __DIR__ . '/../src/Schema.php';
require __DIR__ . '/../src/Store.php';
require __DIR__ . '/../src/Cli.php';
set_error_handler(static function (int $no, string $msg, string $file, int $line): never { throw new ErrorException($msg, 0, $no, $file, $line); });
function ok(bool $v, string $why): void { if (!$v) throw new RuntimeException('FAIL: ' . $why); }
$root = dirname(__DIR__, 4);
$schemas = $root . '/backend/content-schemas';
$priv = sys_get_temp_dir() . '/tps-ce-cli-' . bin2hex(random_bytes(4)); mkdir($priv, 0700);
exec('cd ' . escapeshellarg($root) . ' && node scripts/content-export-md.mjs --out ' . escapeshellarg($priv . '/md.json') . ' 2>&1', $o, $rc);
ok($rc === 0, 'export dai Markdown: ' . implode(' ', $o));
$md = json_decode((string)file_get_contents($priv . '/md.json'), true);
$state = static function (array $st) use ($priv): void { file_put_contents($priv . '/plugin-runtime.json', json_encode(['plugins' => ['tps-content-editor' => $st]])); };
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$table = static fn(string $n): string => 'twc_p_tps_content_editor_' . $n;
try {
    ok(str_starts_with(TpsCeCli::run($pdo, $priv, $schemas, 'export')[0], 'ESITO: NON CONFIGURATO plugin non attivo'), 'plugin mai attivato');
    $state(['enabled' => true, 'migrated' => 1]);
    ok(str_contains(TpsCeCli::run($pdo, $priv, $schemas, 'export')[0], 'Aggiorna database'), 'migrazione 2 mancante');
    $state(['enabled' => true, 'migrated' => 2, 'quarantined' => true]);
    ok(str_contains(TpsCeCli::run($pdo, $priv, $schemas, 'export')[0], 'non attivo'), 'quarantena');
    $state(['enabled' => true, 'migrated' => 2]);
    TpsCeStore::migrate1($pdo, $table); TpsCeStore::migrate2($pdo, $table);
    ok(TpsCeCli::run($pdo, $priv, $schemas, 'boh') === ['ESITO: ERRORE comando sconosciuto'], 'comando sconosciuto');

    // Primo allineamento: database vuoto → tutto importato, export = Markdown
    copy($priv . '/md.json', $priv . '/content-sync.json');
    $out = TpsCeCli::run($pdo, $priv, $schemas, 'sync');
    ok(end($out) === 'ESITO: OK' && str_contains($out[0], '85 nuovi') && !is_file($priv . '/content-sync.json'), 'primo allineamento: ' . implode(' | ', $out));
    $exp = json_decode((string)file_get_contents($priv . '/content-export.json'), true);
    ok($exp['checksum'] === $md['checksum'] && (fileperms($priv . '/content-export.json') & 0777) === 0600, 'export = Markdown, file privato');
    copy($priv . '/md.json', $priv . '/content-sync.json');
    ok(str_contains(TpsCeCli::run($pdo, $priv, $schemas, 'sync')[0], '0 nuovi, 0 aggiornati, 85 invariati'), 'ripetizione senza modifiche');

    // Modifica nell'editor: il Markdown non la sovrascrive mai
    $s = new TpsCeStore($pdo, $table, $schemas, json_decode((string)file_get_contents($schemas . '/types.json'), true)['types']);
    $s->saveSeo('ricette', 'fileja-alla-nduja', ['description' => 'Descrizione scritta nell\'editor dalla redazione, più vicina a ciò che cercano i lettori.'], 'antonio');
    $m2 = $md;
    foreach ($m2['collections']['ricette'] as &$e) if ($e['id'] === 'fileja-alla-nduja') $e['data']['description'] = 'Descrizione cambiata nel Markdown, che non deve prevalere sull\'editor.';
    unset($e);
    // ...e un articolo nuovo arriva dai Markdown (attività programmata non ancora passata all'API)
    $m2['collections']['calabria'][] = ['id' => 'la-varia-di-palmi', 'data' => ['title' => 'La Varia di Palmi', 'description' => 'La festa della Varia di Palmi: storia e significato della macchina votiva portata a spalla.', 'sezione' => 'tradizioni', 'published' => '2026-12-09', 'correlate' => []], 'body' => 'Testo.', 'source_hash' => str_repeat('b', 64)];
    $m2['checksum'] = hash('sha256', TpsCeStore::canonical($m2['collections']));
    file_put_contents($priv . '/content-sync.json', json_encode($m2));
    $out = TpsCeCli::run($pdo, $priv, $schemas, 'sync');
    ok(end($out) === 'ESITO: OK' && str_contains($out[0], '1 nuovi, 0 aggiornati') && in_array("protetto (modificato nell'editor, Markdown ignorato): ricette/fileja-alla-nduja", $out, true), 'ponte: nuovo importato, modifica dell\'editor protetta: ' . implode(' | ', $out));
    ok(str_starts_with($s->get('ricette', 'fileja-alla-nduja')['data']['description'], 'Descrizione scritta nell\'editor'), 'testo dell\'editor conservato');
    ok($s->get('calabria', 'la-varia-di-palmi') !== null, 'articolo nuovo dai Markdown');

    // Un Markdown cambiato su un contenuto mai toccato nell'editor si aggiorna
    $m3 = $md;
    $m3['collections']['dispensa'][0]['data']['description'] .= ' Aggiornata.';
    $m3['checksum'] = hash('sha256', TpsCeStore::canonical($m3['collections']));
    file_put_contents($priv . '/content-sync.json', json_encode($m3));
    ok(str_contains(TpsCeCli::run($pdo, $priv, $schemas, 'sync')[0], '0 nuovi, 1 aggiornati'), 'Markdown aggiornato su contenuto mai modificato nell\'editor');

    // Markdown non valido: nessuna modifica
    $m4 = $md; $m4['collections']['ricette'][0]['data']['persone'] = 99; $m4['checksum'] = hash('sha256', TpsCeStore::canonical($m4['collections']));
    file_put_contents($priv . '/content-sync.json', json_encode($m4));
    $out = TpsCeCli::run($pdo, $priv, $schemas, 'sync');
    ok(str_starts_with(end($out), 'ESITO: ERRORE contenuti dei Markdown non validi'), 'Markdown non valido: errore');
    echo "TPS Content Editor, comandi di pubblicazione: OK\n";
} finally { foreach (glob($priv . '/{,.}*', GLOB_BRACE) as $f) if (is_file($f)) unlink($f); rmdir($priv); }
