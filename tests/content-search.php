<?php
declare(strict_types=1);
// Ricerca nel sito del Core: estrazione del testo dalle pagine, più parole (tutte), inizio di parola e plurali, accenti e
// maiuscole, lingua, ordine (titolo prima), estratto con escape ed evidenziazione, noindex in produzione, indice dal sito.
const TPS_CONTENT_TEST = true;
require __DIR__ . '/../backend/content/content-core.php';
set_error_handler(static function (int $no, string $msg, string $file, int $line): never { throw new ErrorException($msg, 0, $no, $file, $line); });
function ok(bool $v, string $why): void { if (!$v) throw new RuntimeException('FAIL: ' . $why); }
$page = fn(string $lang, string $title, string $h1, string $body, string $desc = '', bool $noindex = false) => "<!doctype html><html lang=\"$lang\"><head><title>$title | Sito</title>"
    . ($desc !== '' ? "<meta name=\"description\" content=\"$desc\">" : '') . ($noindex ? '<meta name="robots" content="noindex,nofollow">' : '<meta name="robots" content="index,follow">')
    . "</head><body><header><nav><a href=\"/\">Menu pannelli</a></nav></header><main id=\"contenuto\"><h1>$h1</h1>$body<script>var pannelli=1</script><form><input value=\"pannelli\"></form></main><footer>Piè pannelli</footer></body></html>";
$tmp = sys_get_temp_dir() . '/tps-search-' . bin2hex(random_bytes(4));
$site = [
    '/' => $page('it', 'Home', 'Benvenuti', '<p>Energia per la casa.</p>'),
    '/impianti/' => $page('it', 'Impianti', 'Impianti fotovoltaici', '<h2>Pannelli solari da 400 W</h2><p>Installiamo pannelli &amp; inverter a Cirò Marina.</p>', 'Pannelli solari e accumulo'),
    '/batterie/' => $page('it', 'Batterie', 'Accumulo con batterie', '<p>Una batteria per il pannello solare: <b>più</b> autonomia.</p>'),
    '/citta/' => $page('it', 'Città', 'Città del sole', '<p>Perché la Calabria è soleggiata. &lt;script&gt;</p>'),
    '/en/panels/' => $page('en', 'Panels', 'Solar panels', '<p>Solar panels in Calabria.</p>'),
    '/bozza/' => $page('it', 'Bozza', 'Pannelli in prova', '<p>Pannelli solari bozza.</p>', '', true),
    '/cerca/' => '<html lang="it"><body><main><section data-tps-search><h1>Cerca pannelli</h1></section></main></body></html>',
];
try {
    foreach ($site as $path => $html) { @mkdir($tmp . $path, 0755, true); file_put_contents($tmp . $path . 'index.html', $html); }
    @mkdir("$tmp/backend/x", 0755, true); file_put_contents("$tmp/backend/x/index.html", $page('it', 'Segreto', 'Pannelli segreti', ''));
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $s = new TpsSearch($pdo);
    ok($s->reindex($tmp, true) === 5, 'indice: 5 pagine (esclusi noindex, pagina della ricerca, backend)');
    $e = TpsSearch::extract($site['/impianti/'], true);
    ok($e['title'] === 'Impianti fotovoltaici' && $e['lang'] === 'it' && str_contains($e['body'], 'pannelli & inverter') && !str_contains($e['body'], 'var pannelli') && !str_contains($e['body'], 'Menu'), 'testo di main senza script, moduli e menu');
    $urls = fn(string $q, string $l = 'it') => array_column($s->search($q, $l)['results'], 'url');
    ok($urls('pannelli solari') === ['/impianti/', '/batterie/'], 'più parole, plurale/singolare (pannello): ' . implode(',', $urls('pannelli solari')));
    ok($urls('PANNELL') === ['/impianti/', '/batterie/'] && $urls('fotovolt') === ['/impianti/'], 'inizio di parola e maiuscole');
    ok($urls('citta') === ['/citta/'] && $urls('cirò') === ['/impianti/'] && $urls('ciro marina') === ['/impianti/'], 'accenti indifferenti');
    ok($urls('pannelli bozza') === [] && $urls('segreti') === [], 'noindex e backend esclusi');
    ok($urls('solar panels', 'en') === ['/en/panels/'] && $urls('solar panels', 'it') === [], 'per lingua');
    ok($urls('ci') === [] && $urls('da 400') === ['/impianti/'], 'parole di due lettere solo intere: ' . implode(',', $urls('ci')));
    ok($urls('a') === [] && $urls('') === [] && $urls('inverter fantasma') === [], 'parole troppo corte o assenti');
    $r = $s->search('pannelli', 'it')['results'];
    ok($r[0]['url'] === '/impianti/', 'titolo prima');
    ok(str_contains($r[0]['snippet'], '<mark>Pannelli</mark>') || str_contains($r[0]['snippet'], '<mark>pannelli</mark>'), 'parola evidenziata: ' . $r[0]['snippet']);
    $c = $s->search('calabria', 'it')['results'][0]['snippet'];
    ok(str_contains($c, '<mark>Calabria</mark>') && str_contains($c, '&lt;script&gt;') && !str_contains($c, '<script'), 'estratto con escape: ' . $c);
    ok(str_contains($s->search('400', 'it')['results'][0]['snippet'] ?? '', '<mark>400</mark>'), 'numeri');
    // aggiornamento di una pagina e pagina tolta
    $s->index('/batterie/', $page('it', 'Batterie', 'Accumulo', '<p>Solo accumulo.</p>'), true);
    ok($urls('pannelli solari') === ['/impianti/'], 'pagina aggiornata');
    $s->remove('/impianti/');
    ok($urls('pannelli') === [], 'pagina tolta');
    unlink("$tmp/citta/index.html");
    ok($s->reindex($tmp, true) === 4 && $urls('citta') === [], 'reindex toglie le pagine sparite');
    ok($s->reindex($tmp, false) === 5 && $urls('bozza') === ['/bozza/'], 'staging: anche le pagine noindex');
    echo "Ricerca nel sito: più parole, plurali, accenti, lingua, ordine, estratto, indice — OK\n";
} finally { exec('rm -rf ' . escapeshellarg($tmp)); }
