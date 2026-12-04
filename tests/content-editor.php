<?php
declare(strict_types=1);
// Editor dei contenuti del Core (Decap CMS, backend "tps"): ruoli, configurazione generata dagli schemi, bozze e
// pubblicazione, traduzioni (rivista/non automatica, lingua vuota = mancante), revisione obsoleta rifiutata, cambio di
// indirizzo con 301, programmazione in ora italiana, campi vuoti dell'interfaccia, foto caricate, richiesta di pubblicazione.
const TPS_CONTENT_TEST = true;
require __DIR__ . '/../backend/content/content-core.php';
require __DIR__ . '/../backend/content/content-media.php';
require __DIR__ . '/../backend/content/content-editor.php';
set_error_handler(static function (int $no, string $msg, string $file, int $line): never { throw new ErrorException($msg, 0, $no, $file, $line); });
function ok(bool $v, string $why): void { if (!$v) throw new RuntimeException('FAIL: ' . $why); }
function fails(callable $f, string $why, string $contains = ''): void {
    try { $f(); } catch (Throwable $e) { if ($contains === '' || str_contains($e->getMessage(), $contains)) return; throw new RuntimeException("FAIL: $why (motivo diverso: {$e->getMessage()})"); }
    throw new RuntimeException('FAIL (accettato): ' . $why);
}
$tmp = sys_get_temp_dir() . '/tps-ed-' . bin2hex(random_bytes(4));
mkdir($tmp . '/site/media', 0755, true); mkdir($tmp . '/private', 0700, true);
$now = strtotime('2026-12-04 09:00:00 UTC');
$clock = function () use (&$now) { return $now; };
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys = ON');
$cfg = contentConfig();
$s = contentStore($pdo, null, $tmp . '/site/media');
$media = new TpsContentMedia($s, $tmp . '/site/media');
$perms = [
    'admin' => ['posts.manage', 'posts.publish', 'pages.manage', 'media.manage'],
    'resp' => ['posts.review', 'media.manage'],
    'editor' => ['posts.draft', 'media.upload'],
    'autore' => ['posts.own.draft'],
    'nessuno' => [],
];
$photos = [['id' => 'tropea-spiaggia', 'alt' => 'Il mare di Tropea', 'src' => '/foto/tropea-spiaggia.jpg']];
$ed = static fn(string $name, string $role) => new TpsContentEditor($s, $cfg, $media, ['id' => 7, 'username' => $name, 'can' => static fn(string $p): bool => in_array($p, $perms[$role], true)], $tmp . '/private', $photos, $clock);
$admin = $ed('antonio', 'admin'); $resp = $ed('giulia', 'resp'); $editor = $ed('marco', 'editor'); $autore = $ed('lucia', 'autore'); $altro = $ed('pino', 'autore');
$raw = static fn(array $it, array $tr = []) => json_encode(['it' => $it] + $tr, JSON_UNESCAPED_UNICODE);
$doc = static fn(array $r) => json_decode($r['raw'], true);
$pubreq = static fn() => contentPublishRequest($tmp . '/private');
try {
    // 1. permessi e configurazione di Decap generata dagli schemi del progetto
    fails(fn() => $ed('x', 'nessuno')->handle(['op' => 'config']), 'senza permessi niente editor', 'permessi');
    $c = $admin->handle(['op' => 'config'])['config'];
    ok($c['backend']['name'] === 'tps' && $c['i18n']['structure'] === 'single_file' && $c['i18n']['locales'] === ['it', 'en', 'pl'] && $c['locale'] === 'it', 'backend tps, lingue it/en/pl');
    ok(array_column($c['collections'], 'name') === $cfg['types'], 'una collezione per tipo');
    $col = array_column($c['collections'], null, 'name');
    $f = array_column($col['ricette']['fields'], null, 'name');
    ok($f['tipo']['widget'] === 'select' && $f['persone']['widget'] === 'number' && $f['persone']['value_type'] === 'int' && $f['foto']['widget'] === 'tps-photo', 'widget dagli schemi (select, numero, foto)');
    ok($f['published']['widget'] === 'datetime' && $f['published']['format'] === 'YYYY-MM-DD', 'date di solo giorno');
    ok($f['ingredienti']['widget'] === 'list' && array_column($f['ingredienti']['fields'], 'name') === ['nome', 'qta', 'dispensa'] && $f['ingredienti']['i18n'] === true, 'ingredienti traducibili');
    ok($f['tipo']['i18n'] === false && $f['title']['i18n'] === true && $f['body']['i18n'] === true && !isset($f['draft']) && $f['_stato']['widget'] === 'select', 'campi traducibili e stato');
    $b = array_column($col['blog']['fields'], null, 'name');
    ok($b['blocks']['typeKey'] === 'type' && array_column($b['blocks']['types'], 'name') === ['text', 'photo', 'gallery', 'youtube', 'vimeo', 'video'] && isset($b['scripts']), 'blocchi a tipi e script per l\'amministratore');
    $gallery = array_column($b['blocks']['types'], null, 'name')['gallery'];
    ok(array_column($gallery['fields'], null, 'name')['photos']['field']['widget'] === 'tps-photo', 'galleria con il selettore delle foto');
    ok(array_column(array_column($b['blocks']['types'], null, 'name')['text']['fields'], null, 'name')['md']['widget'] === 'markdown', 'blocco di testo in Markdown');
    $ce = $editor->handle(['op' => 'config'])['config'];
    $ef = array_column(array_column($ce['collections'], null, 'name')['blog']['fields'], null, 'name');
    ok(!in_array('pages', array_column($ce['collections'], 'name'), true) && !isset($ef['scripts']) && array_column($ef['_stato']['options'], 'value') === ['draft'] && !isset($ef['_pubblica_il']), 'Editor: niente pagine, script né pubblicazione');
    ok(array_column($col['pages']['fields'], null, 'name')['h1']['i18n'] === true, 'pagine: H1 traducibile');
    foreach ($c['collections'] as $cc) ok($cc['delete'] === false && $cc['format'] === 'json' && $cc['folder'] === $cc['name'], 'nessuna eliminazione: ' . $cc['name']);

    // 2. l'Editor crea una bozza (anche se chiede di pubblicare): campi vuoti dell'interfaccia tolti, numeri convertiti
    $it = ['title' => 'La festa del paese', 'description' => 'Racconto della festa', 'published' => '2026-12-04', 'author' => 'Marco', 'social' => '', 'updated' => null,
        'blocks' => [['type' => 'text', 'md' => 'Un **testo**.'], ['type' => 'youtube', 'id' => 'dQw4w9WgXcQ', 'title' => 'Video di prova', 'caption' => '', 'start' => '']],
        'body' => "## Ciao\r\nTesto.", '_stato' => 'published', '_slug' => '', '_rev' => ''];
    $r = $editor->handle(['op' => 'save', 'path' => 'blog/festa-del-paese.json', 'raw' => $raw($it)]);
    $row = $s->get('blog', 'festa-del-paese');
    ok($r['result'] === 'created' && $row['status'] === 'draft' && $row['data']['draft'] === true && $row['body'] === "## Ciao\nTesto.", 'bozza dell\'Editor: ' . json_encode($r));
    ok(!array_key_exists('social', $row['data']) && !array_key_exists('updated', $row['data']) && !isset($row['data']['blocks'][1]['caption']) && !isset($row['data']['blocks'][1]['start']), 'campi vuoti non salvati');
    ok($row['created_by'] === 'marco' && $pubreq()['live'] === false && $pubreq()['by'] === 'marco', 'autore e richiesta di anteprima');
    ok(is_file($tmp . '/private/content/publish-request.json') && (fileperms($tmp . '/private/content') & 0777) === 0700, 'richiesta nella cartella privata del Core');

    // il contenuto torna a Decap con stato, indirizzo e revisione; risalvarlo uguale non crea revisioni
    $e = $editor->handle(['op' => 'entry', 'path' => 'blog/festa-del-paese.json']);
    $d = $doc($e);
    ok($d['it']['_stato'] === 'draft' && $d['it']['_slug'] === 'festa-del-paese' && $d['it']['_rev'] === 1 && !isset($d['it']['draft']) && $d['en'] === [] && $d['pl'] === [], 'formato per Decap (lingue mancanti vuote)');
    ok($editor->handle(['op' => 'save', 'path' => $e['path'], 'raw' => $e['raw']])['result'] === 'unchanged' && $s->get('blog', 'festa-del-paese')['revision'] === 1, 'nessuna modifica, nessuna revisione');
    ok($editor->handle(['op' => 'entry', 'path' => 'blog/non-esiste.json']) === ['path' => 'blog/non-esiste.json', 'missing' => true], 'indirizzo libero: missing');
    ok(in_array('blog/festa-del-paese.json', array_column($editor->handle(['op' => 'entries', 'type' => 'blog'])['entries'], 'path'), true), 'elenco della collezione');

    // 3. revisione vecchia rifiutata; l'Autore non tocca le bozze altrui; il Responsabile pubblica
    $d['it']['title'] = 'Festa del paese';
    $r = $resp->handle(['op' => 'save', 'path' => $e['path'], 'raw' => json_encode(['it' => array_merge($d['it'], ['_stato' => 'published'])])]);
    ok($r['result'] === 'updated' && $s->get('blog', 'festa-del-paese')['status'] === 'published' && $pubreq()['live'] === true, 'il Responsabile pubblica');
    fails(fn() => $resp->handle(['op' => 'save', 'path' => $e['path'], 'raw' => $e['raw']]), 'revisione vecchia', 'modificato da un altro salvataggio');
    $pub = $doc($resp->handle(['op' => 'entry', 'path' => $e['path']]));
    fails(fn() => $editor->handle(['op' => 'save', 'path' => $e['path'], 'raw' => json_encode($pub)]), 'l\'Editor non modifica un pubblicato', 'permesso');
    $own = ['title' => 'Bozza di Lucia', 'description' => 'Una bozza', 'published' => '2026-12-04', 'body' => 'Testo.', '_stato' => 'draft'];
    $autore->handle(['op' => 'save', 'path' => 'blog/bozza-lucia.json', 'raw' => $raw($own)]);
    fails(fn() => $altro->handle(['op' => 'save', 'path' => 'blog/bozza-lucia.json', 'raw' => $raw($own + ['_rev' => 1])]), 'bozza altrui', 'permesso');
    fails(fn() => $autore->handle(['op' => 'entries', 'type' => 'pages']), 'pagine solo a chi le gestisce', 'non autorizzato');

    // 4. traduzioni: salvata da una persona = rivista e non automatica; lingua vuota = resta mancante
    $pub['it']['_rev'] = $s->get('blog', 'festa-del-paese')['revision'];
    $pub['en'] = ['title' => 'The village feast', 'description' => 'A story', 'body' => 'Text.'];
    $pub['pl'] = ['title' => '', 'body' => ''];
    $r = $resp->handle(['op' => 'save', 'path' => $e['path'], 'raw' => json_encode($pub)]);
    $en = $s->translation('blog', 'festa-del-paese', 'en');
    ok($r['result'] === 'unchanged' && str_contains($r['notice'], 'EN') && $en && $en['data']['reviewed'] === true && $en['data']['machine'] === false && $en['data']['source_hash'] === $s->sourceHash('blog', 'festa-del-paese'), 'traduzione EN salvata e aggiornata');
    ok($s->translation('blog', 'festa-del-paese', 'pl') === null, 'PL vuota resta mancante');
    $state = array_column(array_filter($s->translationStatus('blog'), fn($x) => $x['slug'] === 'festa-del-paese'), 'state', 'lang');
    ok($state === ['en' => 'aggiornata', 'pl' => 'mancante'], 'copertura: ' . json_encode($state));
    // cambia l'originale, non l'inglese: la traduzione diventa "da aggiornare" e resta com'era
    $cur = $doc($resp->handle(['op' => 'entry', 'path' => $e['path']]));
    $cur['it']['body'] = 'Testo cambiato.';
    $resp->handle(['op' => 'save', 'path' => $e['path'], 'raw' => json_encode($cur)]);
    ok($s->translation('blog', 'festa-del-paese', 'en')['revision'] === 1 && array_column(array_filter($s->translationStatus('blog'), fn($x) => $x['slug'] === 'festa-del-paese'), 'state', 'lang')['en'] === 'da aggiornare', 'originale cambiato: EN da aggiornare');
    // ingredienti tradotti: solo nome e quantità
    $ric = $s->list('ricette');
    if ($ric) {
        $rp = 'ricette/' . $ric[0]['slug'] . '.json';
        $rd = $doc($admin->handle(['op' => 'entry', 'path' => $rp]));
        $rd['pl'] = ['title' => 'Przepis', 'ingredienti' => [['nome' => 'Fasola', 'qta' => '200 g', 'dispensa' => 'fagioli']], 'passi' => ['Krok 1', 'Krok 2'], 'body' => ''];
        $admin->handle(['op' => 'save', 'path' => $rp, 'raw' => json_encode($rd)]);
        ok($s->translation('ricette', $ric[0]['slug'], 'pl')['data']['ingredienti'] === [['nome' => 'Fasola', 'qta' => '200 g']], 'ingredienti PL senza il collegamento alla dispensa');
    }

    // 5. cambio di indirizzo (solo chi pubblica) con redirect 301
    $cur = $doc($resp->handle(['op' => 'entry', 'path' => $e['path']]));
    $cur['it']['_slug'] = 'festa-paese';
    fails(fn() => $resp->handle(['op' => 'save', 'path' => $e['path'], 'raw' => json_encode($cur)]), 'cambio di indirizzo sospeso fino alla fase 2', 'pubblicazione dal Core');
    TpsContentStore::$redirectsApplied = true;
    $r = $resp->handle(['op' => 'save', 'path' => $e['path'], 'raw' => json_encode($cur)]);
    ok($r['renamed'] === 'festa-paese' && $r['path'] === 'blog/festa-paese.json' && $s->get('blog', 'festa-paese') && $s->redirects()[0]['from'] === 'festa-del-paese', 'indirizzo cambiato con 301');
    $draft = $doc($autore->handle(['op' => 'entry', 'path' => 'blog/bozza-lucia.json']));
    $draft['it']['_slug'] = 'altro-indirizzo';
    fails(fn() => $autore->handle(['op' => 'save', 'path' => 'blog/bozza-lucia.json', 'raw' => json_encode($draft)]), 'l\'Autore non cambia indirizzo', 'indirizzo');

    // 6. programmazione in ora italiana (UTC nel database); data passata = pubblicato subito
    $p = ['title' => 'Chi siamo', 'description' => 'Chi siamo', 'published' => '2026-12-04', 'body' => 'Noi.', '_stato' => 'scheduled', '_pubblica_il' => '2026-12-06 10:30'];
    $admin->handle(['op' => 'save', 'path' => 'pages/chi-siamo.json', 'raw' => $raw($p)]);
    $pg = $s->get('pages', 'chi-siamo');
    ok($pg['status'] === 'scheduled' && $pg['publish_at'] === '2026-12-06 09:30:00' && $doc($admin->handle(['op' => 'entry', 'path' => 'pages/chi-siamo.json']))['it']['_pubblica_il'] === '2026-12-06 10:30', 'programmato alle 10:30 di Roma = 09:30 UTC');
    fails(fn() => $admin->handle(['op' => 'save', 'path' => 'pages/senza-data.json', 'raw' => $raw(['_pubblica_il' => ''] + $p)]), 'programmato senza data valida', 'programmazione');
    $admin->handle(['op' => 'save', 'path' => 'pages/subito.json', 'raw' => $raw(['_pubblica_il' => '2026-12-01 08:00'] + $p)]);
    ok($s->get('pages', 'subito')['status'] === 'published', 'data passata: pubblicato subito');
    fails(fn() => $editor->handle(['op' => 'save', 'path' => 'pages/x.json', 'raw' => $raw($p)]), 'l\'Editor non tocca le pagine', 'non autorizzato');
    fails(fn() => $admin->handle(['op' => 'save', 'path' => '../x.json', 'raw' => '{}']), 'percorso non valido', 'percorso');
    fails(fn() => $admin->handle(['op' => 'save', 'path' => 'blog/nuovo.json', 'raw' => $raw(['title' => 'X', 'body' => '<script>x</script>', '_stato' => 'draft'])]), 'HTML rifiutato', 'non validi');

    // 7. foto: caricamento con testo alternativo e diritti, elenco unito al manifesto, eliminazione solo se non usata
    $img = imagecreatetruecolor(40, 30); $png = $tmp . '/prova.png'; imagepng($img, $png); imagedestroy($img);
    fails(fn() => $editor->handle(['op' => 'upload', 'alt' => 'Una prova'], ['file' => ['tmp_name' => $png, 'name' => 'prova.png', 'size' => filesize($png), 'error' => 0]]), 'diritti da confermare', 'diritti');
    $m = $editor->handle(['op' => 'upload', 'alt' => 'Una foto di prova', 'rights' => '1'], ['file' => ['tmp_name' => $png, 'name' => 'Prova Foto.png', 'size' => filesize($png), 'error' => 0]])['media'];
    ok($m['id'] === 'prova-foto' && str_starts_with($m['url'], '/media/2026/') && is_file($tmp . '/site' . $m['url']) && is_file($tmp . '/site/media/.htaccess'), 'foto caricata in /media/: ' . json_encode($m));
    $ids = array_column($admin->handle(['op' => 'photos'])['photos'], 'id');
    ok(in_array('prova-foto', $ids, true) && in_array('tropea-spiaggia', $ids, true), 'foto del sito + foto caricate');
    $m2 = $editor->handle(['op' => 'upload', 'alt' => 'Seconda prova', 'rights' => '1'], ['file' => ['tmp_name' => $png, 'name' => 'prova-foto.png', 'size' => filesize($png), 'error' => 0]])['media'];
    ok($m2['id'] === 'prova-foto-2', 'id già usato: numerato');
    fails(fn() => $editor->handle(['op' => 'media_delete', 'id' => 'prova-foto-2']), 'l\'Editor non elimina file', 'media');
    $cur = $doc($resp->handle(['op' => 'entry', 'path' => 'blog/festa-paese.json']));
    $cur['it']['blocks'][] = ['type' => 'photo', 'photo' => 'prova-foto', 'caption' => 'Didascalia', 'wide' => false];
    $resp->handle(['op' => 'save', 'path' => 'blog/festa-paese.json', 'raw' => json_encode($cur)]);
    $last = end($s->get('blog', 'festa-paese')['data']['blocks']);
    ok($last === ['type' => 'photo', 'photo' => 'prova-foto', 'caption' => 'Didascalia', 'wide' => false], 'blocco foto salvato');
    fails(fn() => $admin->handle(['op' => 'media_delete', 'id' => 'prova-foto']), 'foto usata non eliminabile', 'usato');
    $admin->handle(['op' => 'media_delete', 'path' => ltrim($m2['url'], '/')]);
    ok(!is_file($tmp . '/site' . $m2['url']) && !in_array('prova-foto-2', array_column($admin->handle(['op' => 'media'])['media'], 'id'), true), 'foto non usata eliminata');

    ok(TpsContentEditor::videoIds([['type' => 'youtube', 'id' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=3'], ['type' => 'youtube', 'id' => 'https://youtu.be/dQw4w9WgXcQ'], ['type' => 'vimeo', 'id' => 'https://vimeo.com/76979871']])
        === [['type' => 'youtube', 'id' => 'dQw4w9WgXcQ'], ['type' => 'youtube', 'id' => 'dQw4w9WgXcQ'], ['type' => 'vimeo', 'id' => '76979871']], 'indirizzi YouTube e Vimeo → codice');

    // 8. storico e operazioni sconosciute
    ok(count($admin->handle(['op' => 'history', 'path' => 'blog/festa-paese.json'])['history']) >= 3, 'storico delle versioni');
    fails(fn() => $admin->handle(['op' => 'boh']), 'operazione sconosciuta', 'sconosciuta');

    echo "Editor del Core (Decap CMS): ruoli, configurazione dagli schemi, bozze e pubblicazione, traduzioni, revisione, indirizzo 301, programmazione, foto — OK\n";
} finally {
    exec('rm -rf ' . escapeshellarg($tmp));
}
