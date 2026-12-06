<?php
declare(strict_types=1);
// TPS Image Optimizer su MySQL (CI: servizio mysql:8.4): migrazione ripetibile, indice delle foto (ON DUPLICATE KEY),
// totali con CASE/SUM, elenco delle più pesanti, pulizia dell'indice, registro corto dei lavori.
require dirname(__DIR__) . '/backend/image-variants.php';
$src = dirname(__DIR__) . '/tps/plugins/tps-image-optimizer/src';
foreach (['Db', 'Encoder', 'Optimizer', 'Audit'] as $f) require $src . '/' . $f . '.php';
set_error_handler(static function (int $no, string $msg, string $file, int $line): never { throw new ErrorException($msg, 0, $no, $file, $line); });
function ok(bool $v, string $why): void { if (!$v) throw new RuntimeException('FAIL: ' . $why); }

$pdo = new PDO('mysql:host=127.0.0.1;dbname=twc_ci;charset=utf8mb4', 'twc_ci', 'ci-only-password', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
$table = static fn(string $n): string => 'twc_p_tps_image_optimizer_' . $n;
foreach (['files', 'runs'] as $n) $pdo->exec('DROP TABLE IF EXISTS ' . $table($n));
TpsImgDb::migrate1($pdo, $table);
TpsImgDb::migrate1($pdo, $table); // ripetibile (indici già presenti)
$db = new TpsImgDb($pdo, $table);

// sito di prova con una foto dell'editor
$home = sys_get_temp_dir() . '/tps-img-my-' . bin2hex(random_bytes(4));
$plugin = "$home/site/backend/plugins/tps-image-optimizer";
mkdir($plugin, 0700, true); mkdir("$home/site/media/2026/12", 0755, true); mkdir("$home/private/plugin-data", 0700, true);
$im = imagecreatetruecolor(1300, 900);
for ($i = 0; $i < 200; $i++) imagefilledellipse($im, random_int(0, 1300), random_int(0, 900), 80, 80, imagecolorallocate($im, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
imagejpeg($im, "$home/site/media/2026/12/prova-a1b2c3.jpg", 90); imagedestroy($im);

$o = new TpsImgOptimizer($db, "$home/private/plugin-data/tps-image-optimizer", $plugin);
$msg = $o->job('optimize');
ok(str_starts_with($msg, '1 foto lavorate'), 'ottimizzazione: ' . $msg);
$o->job('optimize'); // seconda volta: nessun doppione nell'indice
ok((int)$db->one('SELECT COUNT(*) FROM ' . $table('files')) === 1, 'indice senza doppioni (ON DUPLICATE KEY)');
$t = $o->totals();
ok($t['media']['files'] === 1 && $t['media']['variants'] >= 3 && $t['media']['saved'] > 0 && $t['media']['pending'] === 0, 'totali: ' . json_encode($t));
$h = $o->heaviest(5);
ok($h[0]['path'] === '/media/2026/12/prova-a1b2c3.jpg' && $h[0]['status'] === 'ok', 'più pesanti');
$db->putFile('media', '/media/x.jpg', ['bytes' => 5, 'status' => 'error', 'message' => str_repeat('è', 300)], gmdate('Y-m-d H:i:s'));
ok($o->totals()['media']['errors'] === 1, 'errori contati');
ok($db->prune('media', [sha1('media:/media/2026/12/prova-a1b2c3.jpg') => true]) === 1, 'pulizia dell\'indice');
for ($i = 0; $i < 205; $i++) $db->logRun('optimize', true, "giro $i", gmdate('Y-m-d H:i:s'));
ok((int)$db->one('SELECT COUNT(*) FROM ' . $table('runs')) <= 200, 'registro corto');
ok($o->lastOk('optimize') !== null && count($o->runs(15)) === 15, 'registro dei lavori');

foreach (['files', 'runs'] as $n) $pdo->exec('DROP TABLE IF EXISTS ' . $table($n));
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($home, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($it as $f) $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname()); rmdir($home);
echo "image-optimizer MySQL OK\n";
