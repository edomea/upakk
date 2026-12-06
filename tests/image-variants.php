<?php
declare(strict_types=1);
// Contratto "images.variants" del Core (backend/image-variants.php): il Core usa le varianti responsive solo se un plugin con
// la capacità è acceso e solo quelle che esistono davvero. Export dei media dell'editor e foto del catalogo dello shop.
// Il plugin che le crea ha i suoi test (tps/plugins/tps-image-optimizer/tests).
require __DIR__ . '/../backend/content/content-core.php';
require __DIR__ . '/../backend/catalog/catalog-core.php';
set_error_handler(static function (int $no, string $msg, string $file, int $line): never { throw new ErrorException($msg, 0, $no, $file, $line); });
function vok(bool $v, string $why): void { if (!$v) throw new RuntimeException('FAIL: ' . $why); }

$tmp = sys_get_temp_dir() . '/tps-iv-' . bin2hex(random_bytes(4));
$priv = "$tmp/private"; $plugins = "$tmp/site/backend/plugins"; $media = "$tmp/site/media";
foreach ([$priv, "$plugins/prova-varianti", "$plugins/altro", "$media/2026/12", "$priv/catalog/media"] as $d) mkdir($d, 0700, true);
$jpg = function (string $f, int $w, int $h): void { $im = imagecreatetruecolor($w, $h); imagejpeg($im, $f, 80); imagedestroy($im); };
$jpg("$media/2026/12/foto-a1b2c3.jpg", 1600, 1000);
foreach ([480, 800, 1200] as $w) file_put_contents("$media/2026/12/foto-a1b2c3-$w.webp", "webp$w");
file_put_contents("$media/2026/12/foto-a1b2c3-800.avif", 'avif');
file_put_contents("$media/2026/12/foto-a1b2c3-480.avif", ''); // vuota: esclusa
file_put_contents("$media/2026/12/foto-a1b2c3-xx.webp", 'x'); // nome non valido
symlink("$media/2026/12/foto-a1b2c3-800.webp", "$media/2026/12/foto-a1b2c3-1000.webp"); // collegamento: escluso
touch("$media/2026/12/foto-a1b2c3.jpg", time() - 100);
$state = fn(array $p) => file_put_contents("$priv/plugin-runtime.json", json_encode(['plugins' => $p])) && chmod("$priv/plugin-runtime.json", 0600);
file_put_contents("$plugins/prova-varianti/twc-plugin.json", json_encode(['id' => 'prova-varianti', 'capabilities' => ['service', 'images.variants']]));
file_put_contents("$plugins/altro/twc-plugin.json", json_encode(['id' => 'altro', 'capabilities' => ['service']]));

// ---------------------------------------------------------------- nessun plugin acceso
$state(['altro' => ['enabled' => true]]);
TpsImageVariants::configure($priv, $plugins);
vok(!TpsImageVariants::active(), 'solo plugin senza la capacità: nessuna variante');
$state(['prova-varianti' => ['enabled' => true, 'quarantined' => true]]);
TpsImageVariants::configure($priv, $plugins);
vok(!TpsImageVariants::active(), 'plugin in quarantena: nessuna variante');

// export: senza plugin identico a prima
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$store = contentStore($pdo, null, $media);
$store->addMedia('foto', 'image', '/media/2026/12/foto-a1b2c3.jpg', 'Una foto di prova', '', '', 'claude');
$exp = $store->mediaExport();
vok(array_keys($exp[0]) === ['id', 'kind', 'src', 'alt', 'width', 'height', 'author', 'license'], 'export senza plugin: campi di sempre ' . json_encode(array_keys($exp[0])));

// ---------------------------------------------------------------- plugin acceso
$state(['prova-varianti' => ['enabled' => true], 'altro' => ['enabled' => true]]);
TpsImageVariants::configure($priv, $plugins);
vok(TpsImageVariants::active() && TpsImageVariants::providers($priv, $plugins) === ['prova-varianti'], 'plugin con la capacità acceso');
$f = TpsImageVariants::files("$media/2026/12/foto-a1b2c3.jpg");
vok(array_column($f['webp'], 'w') === [480, 800, 1200] && array_column($f['avif'], 'w') === [800], 'solo varianti vere, non vuote, non collegamenti: ' . json_encode($f));
$exp = $store->mediaExport();
vok($exp[0]['srcset'] === [['w' => 480, 'src' => '/media/2026/12/foto-a1b2c3-480.webp'], ['w' => 800, 'src' => '/media/2026/12/foto-a1b2c3-800.webp'], ['w' => 1200, 'src' => '/media/2026/12/foto-a1b2c3-1200.webp']], 'export: srcset WebP');
vok($exp[0]['avif'] === [['w' => 800, 'src' => '/media/2026/12/foto-a1b2c3-800.avif']], 'export: AVIF');
$full = $store->export();
vok(isset($full['media'][0]['srcset']) && $full['checksum'] === hash('sha256', TpsContentStore::canonical($full['collections'])), 'export completo: varianti fuori dal checksum');

// variante più vecchia dell'originale: esclusa
touch("$media/2026/12/foto-a1b2c3-1200.webp", time() - 1000); clearstatcache();
vok(array_column($store->mediaVariants('/media/2026/12/foto-a1b2c3.jpg')['srcset'], 'w') === [480, 800], 'variante superata esclusa');
vok($store->mediaVariants('/media/../etc/passwd') === [] && $store->mediaVariants('/media/2026/12/manca.jpg') === [], 'indirizzi non validi o file assenti: nulla');

// isVariant / remove
vok(TpsImageVariants::isVariant("$media/2026/12/foto-a1b2c3-480.webp") && !TpsImageVariants::isVariant("$media/2026/12/foto-a1b2c3.jpg") && !TpsImageVariants::isVariant("$media/2026/12/altra-480.webp"), 'riconoscimento delle varianti');
$caught = false; try { TpsImageVariants::path("$media/x.jpg", 5, 'webp'); } catch (InvalidArgumentException) { $caught = true; }
vok($caught, 'larghezza non valida rifiutata');

// ---------------------------------------------------------------- catalogo dello shop
$jpg("$priv/catalog/media/nduja-0123456789ab.jpg", 1600, 1600);
file_put_contents("$priv/catalog/media/nduja-0123456789ab-480.webp", 'w');
file_put_contents("$priv/catalog/media/nduja-0123456789ab-800.webp", 'w');
vok(catalogImageVariantWidths($priv, ['nduja-0123456789ab.jpg', 'non-valido.jpg', '../x.jpg']) === ['nduja-0123456789ab.jpg' => [480, 800]], 'shop: larghezze delle varianti per foto');
catalogImageVariantsRemove("$priv/catalog/media/nduja-0123456789ab.jpg");
vok(!glob("$priv/catalog/media/nduja-0123456789ab-*"), 'shop: varianti cancellate con la foto');
$state([]);
vok(catalogImageVariantWidths($priv, ['nduja-0123456789ab.jpg']) === [], 'shop: plugin spento, nessuna variante');

// notify senza servizio o con servizio che fallisce: mai un errore
TpsImageVariants::notify(null, 'x');
TpsImageVariants::notify((object)['services' => ['images.optimize' => fn() => fn(string $f) => throw new RuntimeException('rotto')]], 'x');
$called = '';
TpsImageVariants::notify((object)['services' => ['images.optimize' => function () use (&$called) { return function (string $f) use (&$called) { $called = $f; return []; }; }]], '/tmp/y.jpg');
vok($called === '/tmp/y.jpg', 'notify chiama il servizio images.optimize');

$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($it as $x) ($x->isDir() && !$x->isLink()) ? rmdir($x->getPathname()) : unlink($x->getPathname()); rmdir($tmp);
echo "image-variants OK\n";
