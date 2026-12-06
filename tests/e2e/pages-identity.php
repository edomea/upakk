<?php
declare(strict_types=1);
// Prova "HTML identico" del generatore del Core (fase 2): ogni Pagina e Post generati dai modelli devono coincidere con le
// pagine costruite da Astro. Avviato da tests/e2e/pages-identity.mjs.
//   php pages-identity.php <cartella di lavoro> <dist di Astro> <export>
require dirname(__DIR__, 2) . '/backend/content/content-core.php';
require dirname(__DIR__, 2) . '/backend/content/content-media.php';
require dirname(__DIR__, 2) . '/backend/content/content-editor.php';
[, $work, $dist, $exportFile] = $argv;
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$store = contentStore($pdo, $work . '/schemas', $work . '/media');
$export = json_decode((string)file_get_contents($exportFile), true, 64, JSON_THROW_ON_ERROR);
$r = $store->import($export);
if ($r['errors']) { fwrite(STDERR, implode("\n", $r['errors']) . "\n"); exit(1); }
$media = [];
foreach ($export['media'] ?? [] as $m) $media[$m['id']] = ['kind' => $m['kind'], 'src' => $m['src'], 'alt' => $m['alt'], 'width' => (int)($m['width'] ?? 0), 'height' => (int)($m['height'] ?? 0)];
// Varianti responsive (contratto images.variants): file veri su disco e un plugin finto con la capacità, acceso.
// Il Core le riscopre dai file, come in produzione; l'export le porta già (srcset, avif) per la build di Astro.
$ivPriv = $work . '/iv-privato'; $ivPlugins = $work . '/iv-plugins/prova';
mkdir($ivPriv, 0700, true); mkdir($ivPlugins, 0700, true);
file_put_contents($ivPlugins . '/twc-plugin.json', json_encode(['id' => 'prova', 'capabilities' => ['images.variants']]));
file_put_contents($ivPriv . '/plugin-runtime.json', json_encode(['plugins' => ['prova' => ['enabled' => true]]])); chmod($ivPriv . '/plugin-runtime.json', 0600);
TpsImageVariants::configure($ivPriv, dirname($ivPlugins));
foreach ($export['media'] ?? [] as $m) {
    $orig = $work . $m['src'];
    @mkdir(dirname($orig), 0755, true);
    touch($orig, time() - 60);
    foreach (array_merge($m['srcset'] ?? [], $m['avif'] ?? []) as $v) file_put_contents($work . $v['src'], 'variante');
}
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

// ---------------------------------------------------------------- tappa 4: il Core scrive il sito
// Copia del sito di Astro senza le pagine dei contenuti (Pagine, Post, elenco del blog) e senza le loro righe nella sitemap:
// il Core le riscrive tutte e il sito deve tornare identico a quello di Astro.
$site = $work . '/sito';
$copy = function (string $from, string $to) use (&$copy) {
    @mkdir($to, 0755, true);
    foreach (scandir($from) as $f) {
        if ($f === '.' || $f === '..' || $f === '_tps') continue;
        is_dir("$from/$f") ? $copy("$from/$f", "$to/$f") : copy("$from/$f", "$to/$f");
    }
};
$copy($dist, $site);
file_put_contents($site . '/.htaccess', "# regole del sito\nRewriteEngine On\n");
$pub = new TpsPagePublisher($models, $gen, $store, $site, ['pages', 'blog']);
$owned = [];
foreach (['pages', 'blog'] as $type) foreach ($store->list($type) as $c) foreach ($models->index['langs'] as $lang) $owned[] = $pub->path($type, $c['slug'], $lang);
foreach ($models->index['langs'] as $lang) $owned[] = $models->index['routes']['blog'][$lang];
foreach ($owned as $p) @unlink($site . $p . 'index.html');
$sm = (string)file_get_contents($site . '/sitemap.xml');
$locs = array_map(fn($p) => rtrim($models->index['site'], '/') . $p, $owned);
$sm = implode("\n", array_filter(explode("\n", $sm), fn($l) => !(preg_match('~^<url><loc>([^<]+)</loc>~', $l, $u) && in_array($u[1], $locs, true))));
file_put_contents($site . '/sitemap.xml', $sm);
$pub->publishAll();

$files = function (string $dir) { $out = []; $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)); foreach ($it as $f) $out[] = substr((string)$f, strlen($dir)); sort($out); return $out; };
$fail = function (string $m) { fwrite(STDERR, "FAIL: $m\n"); exit(1); };
$want = array_values(array_filter($files($dist), fn($f) => !str_starts_with($f, '/_tps/')));
$got = array_values(array_filter($files($site), fn($f) => !in_array($f, ['/.htaccess'], true)));
if ($want !== $got) $fail('file diversi: ' . implode(', ', array_slice(array_merge(array_diff($want, $got), array_diff($got, $want)), 0, 6)));
$lines = fn(string $f) => (function ($x) { sort($x); return $x; })(explode("\n", trim((string)file_get_contents($f))));
foreach ($want as $f) {
    if ($f === '/sitemap.xml') { if ($lines($dist . $f) !== $lines($site . $f)) $fail('sitemap diversa'); continue; }
    if (file_get_contents($dist . $f) !== file_get_contents($site . $f)) $fail("$f diverso da Astro");
}
if (file_get_contents($site . '/.htaccess') !== "# regole del sito\nRewriteEngine On\n") $fail('.htaccess toccato senza redirect');
echo "Sito scritto dal Core identico ad Astro (pagine, elenco del blog, sitemap): " . count($want) . " file — OK\n";

// ---------------------------------------------------------------- modifiche: cambio di indirizzo, bozza, blog vuoto
$url = fn(string $p) => rtrim($models->index['site'], '/') . $p;
$inSitemap = fn(string $p) => str_contains((string)file_get_contents($site . '/sitemap.xml'), '<loc>' . $url($p) . '</loc>');
TpsContentStore::$renameTypes = ['pages', 'blog'];
$store->rename('blog', 'racconto-tradotto', 'racconto-nuovo', 'prova');
$pub->publish('blog', 'racconto-nuovo', ['racconto-tradotto']);
foreach ($models->index['langs'] as $lang) {
    $old = $pub->path('blog', 'racconto-tradotto', $lang); $new = $pub->path('blog', 'racconto-nuovo', $lang);
    if (is_file($site . $old . 'index.html') || is_dir($site . $old)) $fail("vecchio indirizzo ancora presente: $old");
    if (!is_file($site . $new . 'index.html')) $fail("nuovo indirizzo assente: $new");
    if ($inSitemap($old) || !$inSitemap($new)) $fail("sitemap non aggiornata per $new");
    if (!str_contains((string)file_get_contents($site . '/.htaccess'), 'RedirectMatch 301 ^' . preg_quote(rtrim($old, '/'), '~') . '/?$ ' . $new)) $fail("redirect mancante: $old");
    if (!str_contains((string)file_get_contents($site . $models->index['routes']['blog'][$lang] . 'index.html'), 'racconto-nuovo/')) $fail("elenco del blog non aggiornato [$lang]");
}
$ht = (string)file_get_contents($site . '/.htaccess');
if (!str_starts_with($ht, "# regole del sito\nRewriteEngine On\n\n# BEGIN TPS redirect") || !is_file($site . '/.htaccess.tps-bak')) $fail('.htaccess: regole del sito non conservate');
$pub->redirects();
if (file_get_contents($site . '/.htaccess') !== $ht) $fail('.htaccess: riscrittura non idempotente');

// pagina in bozza (produzione): pagine tolte, fuori dalla sitemap
$c = $store->get('pages', 'chi-siamo-prova');
$store->save('pages', 'chi-siamo-prova', ['draft' => true] + $c['data'], $c['body'], 'prova', 'draft');
$pub->publish('pages', 'chi-siamo-prova');
foreach ($models->index['langs'] as $lang) { $p = $pub->path('pages', 'chi-siamo-prova', $lang); if (is_file($site . $p . 'index.html') || $inSitemap($p)) $fail("bozza ancora online: $p"); }

// nessun racconto pubblicato: elenco vuoto, elenco del blog fuori dalla sitemap
foreach ($store->list('blog') as $c) if (empty($c['data']['draft'])) { $store->save('blog', $c['slug'], ['draft' => true] + $c['data'], $c['body'], 'prova', 'draft'); $pub->publish('blog', $c['slug']); }
foreach ($models->index['langs'] as $lang) {
    $p = $models->index['routes']['blog'][$lang];
    if ((string)file_get_contents($site . $p . 'index.html') !== $models->model('blog', $lang, 'vuoto-1')) $fail("elenco del blog vuoto diverso dal modello [$lang]");
    if ($inSitemap($p)) $fail("elenco del blog vuoto ancora nella sitemap [$lang]");
}
echo "Scrittura del Core: cambio di indirizzo con redirect 301, bozze tolte, blog vuoto — OK\n";

// ---------------------------------------------------------------- dall'editor: salva = pagina online subito
define('TPS_CONTENT_TEST', true);
$list = [];
foreach ($files($dist) as $f) if (str_ends_with($f, '/index.html') && !str_starts_with($f, '/_tps/')) $list[] = substr($f, 0, -10);
file_put_contents($dist . '/_tps/modelli/paths.txt', implode("\n", $list) . "\n"); // come il deploy
$models = new TpsPageModels($dist . '/_tps/modelli');
$pub = new TpsPagePublisher($models, new TpsPageGenerator($models, $store, $media), $store, $site, ['pages', 'blog']);
$cfg = contentConfig($work . '/schemas');
$editor = new TpsContentEditor($store, $cfg, new TpsContentMedia($store, $work . '/media'), ['id' => 1, 'username' => 'antonio', 'can' => fn() => true], $work . '/privato', [], null, $pub);
$page = fn(string $slug, string $title) => ['op' => 'save', 'path' => "pages/$slug.json", 'raw' => json_encode(['it' => ['title' => $title, 'description' => 'Nuova pagina dall\'editor.', 'published' => '2026-12-04', 'body' => 'Testo **nuovo**.', '_stato' => 'published']])];
$r = $editor->handle($page('fotovoltaico', 'Impianti fotovoltaici'));
if (!str_contains($r['notice'], 'già aggiornata sul sito') || !is_file($site . '/fotovoltaico/index.html') || !$inSitemap('/fotovoltaico/')) $fail('pagina nuova dall\'editor non scritta: ' . $r['notice']);
if (!str_contains((string)file_get_contents($site . '/fotovoltaico/index.html'), '<strong>nuovo</strong>')) $fail('pagina nuova senza testo');
if (is_file($work . '/privato/content/publish-request.json')) $fail('richiesta di pubblicazione via GitHub per un tipo del Core');
try { $editor->handle($page('newsletter', 'Rubo l\'indirizzo')); $fail('indirizzo della newsletter accettato'); } catch (TpsContentInvalid $e) { if (!str_contains($e->getMessage(), '/newsletter/')) $fail('conflitto non spiegato'); }
if ($store->get('pages', 'newsletter')) $fail('contenuto in conflitto salvato');
$e = $editor->handle(['op' => 'entry', 'path' => 'pages/fotovoltaico.json']);
$d = json_decode($e['raw'], true); $d['it']['_slug'] = 'impianti-fotovoltaici';
$r = $editor->handle(['op' => 'save', 'path' => 'pages/fotovoltaico.json', 'raw' => json_encode($d)]);
if (is_file($site . '/fotovoltaico/index.html') || !is_file($site . '/impianti-fotovoltaici/index.html') || !str_contains((string)file_get_contents($site . '/.htaccess'), 'RedirectMatch 301 ^/fotovoltaico/?$ /impianti-fotovoltaici/'))
    $fail('cambio di indirizzo dall\'editor non applicato');
echo "Dall'editor: pagina nuova online al salvataggio, indirizzo occupato rifiutato, cambio di indirizzo con redirect — OK\n";
