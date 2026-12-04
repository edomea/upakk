<?php
declare(strict_types=1);
// Archivio dei contenuti del Core su MySQL (CI: servizio mysql:8.4). Migrazione, import completo dei Markdown di oggi, export identico
// (checksum Node = PHP), unicità tipo/slug, testi con emoji e caratteri accentati, idempotenza.
require __DIR__ . '/../backend/content/content-schema.php';
require __DIR__ . '/../backend/content/content-store.php';
require_once __DIR__ . '/../backend/content/content-promote.php';
if (!function_exists('contentTable')) { function contentTable(string $n): string { return 'twc_p_tps_content_editor_' . $n; } }
set_error_handler(static function (int $no, string $msg, string $file, int $line): never { throw new ErrorException($msg, 0, $no, $file, $line); });
function ok(bool $v, string $why): void { if (!$v) throw new RuntimeException('FAIL: ' . $why); }
$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/tps-ce-my-' . bin2hex(random_bytes(4)) . '.json';
exec('cd ' . escapeshellarg($root) . ' && node scripts/content-export-md.mjs --out ' . escapeshellarg($tmp) . ' 2>&1', $out, $rc);
ok($rc === 0, 'export dai Markdown: ' . implode(' ', $out));
$md = json_decode((string)file_get_contents($tmp), true, 64, JSON_THROW_ON_ERROR); unlink($tmp);

$pdo = new PDO('mysql:host=127.0.0.1;dbname=twc_ci;charset=utf8mb4', 'twc_ci', 'ci-only-password', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
$table = static fn(string $n): string => 'twc_p_tps_content_editor_' . $n;
foreach (['removed', 'promoted', 'seo', 'redirects', 'media', 'revisions', 'i18n', 'content'] as $n) $pdo->exec('DROP TABLE IF EXISTS ' . $table($n));
TpsContentStore::migrate1($pdo, $table);
TpsContentStore::migrate1($pdo, $table);
TpsContentStore::migrate2($pdo, $table);
TpsContentStore::migrate2($pdo, $table);
TpsContentStore::migrate3($pdo, $table); TpsContentStore::migrate4($pdo, $table);
TpsContentStore::migrate3($pdo, $table); TpsContentStore::migrate4($pdo, $table);
$types = json_decode((string)file_get_contents($root . '/backend/content-schemas/types.json'), true)['types'];
$s = new TpsContentStore($pdo, $table, $root . '/backend/content-schemas', $types);
$r = $s->import($md);
ok($r['errors'] === [] && $r['created'] === array_sum(array_map('count', $md['collections'])), 'import completo su MySQL');
ok($s->import($md)['created'] + $s->import($md)['updated'] === 0, 'reimport idempotente');
ok($s->export()['checksum'] === $md['checksum'], 'export da MySQL identico ai Markdown');
$art = ['title' => 'Città, mare e ’nduja 🌶️', 'description' => 'Prova di caratteri: àèìòù, apostrofi tipografici e emoji.', 'sezione' => 'vivere', 'published' => '2026-12-03', 'correlate' => []];
$s->save('calabria', 'prova-caratteri', $art, "Testo con **grassetto** e 🌶️.", 'claude');
ok($s->get('calabria', 'prova-caratteri')['data']['title'] === $art['title'], 'utf8mb4 conservato');
try { $pdo->prepare('INSERT INTO ' . $table('content') . " (type,slug,status,data_json,body,hash,revision,created_at,updated_at,updated_by) VALUES ('calabria','prova-caratteri','draft','{}','','x',1,NOW(),NOW(),'x')")->execute(); ok(false, 'slug duplicato'); } catch (PDOException) {}
$s->recordSeo('calabria', 'prova-caratteri', 'it', 'ranking', 'openseo', '2026-12-03', ['query' => 'vivere in calabria', 'position' => 12.5], 'autopilot');
ok(count($s->seoReport('calabria')) === 1, 'archivio SEO su MySQL');
// migrazione Staging → Live: tabella delle parti migrate su MySQL (chiave su tipo, indirizzo, lingua)
TpsPromotion::migrate($pdo); TpsPromotion::migrate($pdo);
$pdo->prepare('INSERT INTO ' . $table('promoted') . ' (type,slug,lang,fingerprint,promoted_at,promoted_by) VALUES (?,?,?,?,NOW(),?)')->execute(['calabria', 'prova-caratteri', '', str_repeat('a', 64), 'antonio']);
ok((int)$pdo->query('SELECT COUNT(*) FROM ' . $table('promoted'))->fetchColumn() === 1, 'tabella delle migrazioni su MySQL');
foreach (['removed', 'promoted', 'seo', 'redirects', 'media', 'revisions', 'i18n', 'content'] as $n) $pdo->exec('DROP TABLE IF EXISTS ' . $table($n));
echo "Archivio dei contenuti del Core su MySQL: OK\n";
