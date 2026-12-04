<?php
declare(strict_types=1);
// Prova "HTML identico" del generatore del Core (fase 2): ogni Pagina e Post generati dai modelli devono coincidere con le
// pagine costruite da Astro. Avviato da tests/e2e/pages-identity.mjs.
//   php pages-identity.php <cartella di lavoro> <dist di Astro> <export>
require dirname(__DIR__, 2) . '/backend/content/content-core.php';
require dirname(__DIR__, 2) . '/backend/content/content-pages.php';
[, $work, $dist, $exportFile] = $argv;
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$store = contentStore($pdo, $work . '/schemas', $work . '/media');
$export = json_decode((string)file_get_contents($exportFile), true, 64, JSON_THROW_ON_ERROR);
$r = $store->import($export);
if ($r['errors']) { fwrite(STDERR, implode("\n", $r['errors']) . "\n"); exit(1); }
$media = [];
foreach ($export['media'] ?? [] as $m) $media[$m['id']] = ['kind' => $m['kind'], 'src' => $m['src'], 'alt' => $m['alt'], 'width' => (int)($m['width'] ?? 0), 'height' => (int)($m['height'] ?? 0)];
$models = new TpsPageModels($dist . '/_tps/modelli');
$gen = new TpsPageGenerator($models, $store, $media);
$checked = 0; $absent = 0; $bad = [];
foreach (['pages' => 'page', 'blog' => 'post'] as $type => $route) {
    foreach ($store->list($type) as $c) {
        foreach ($models->index['langs'] as $lang) {
            $file = $dist . $models->index['routes'][$route][$lang] . 'index.html';
            $file = str_replace('__tps_slug__', $c['slug'], $file);
            $v = $type === 'pages' ? $gen->pageView($c['slug'], $lang) : $gen->postView($c['slug'], $lang);
            if ($v === null) { if (is_file($file)) $bad[] = "$type/{$c['slug']} [$lang]: il Core non la pubblica, Astro sì"; else $absent++; continue; }
            if (!is_file($file)) { $bad[] = "$type/{$c['slug']} [$lang]: Astro non la pubblica, il Core sì"; continue; }
            $want = (string)file_get_contents($file);
            $got = $gen->render($v, $lang);
            $checked++;
            if ($got !== $want) {
                $i = 0; $n = min(strlen($got), strlen($want)); while ($i < $n && $got[$i] === $want[$i]) $i++;
                $bad[] = "$type/{$c['slug']} [$lang] diverso al byte $i\n  Astro: " . substr($want, max(0, $i - 160), 360) . "\n  Core:  " . substr($got, max(0, $i - 160), 360);
            }
        }
    }
}
if ($bad) { fwrite(STDERR, implode("\n\n", array_slice($bad, 0, 4)) . "\n"); fwrite(STDERR, 'FAIL: ' . count($bad) . " pagine diverse su " . ($checked + $absent) . "\n"); exit(1); }
echo "Pagine generate dal Core identiche ad Astro: $checked pagine, $absent assenze corrette — OK\n";
