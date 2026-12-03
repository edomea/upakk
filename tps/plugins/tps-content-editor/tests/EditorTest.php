<?php
declare(strict_types=1);
// Redazione nel pannello operativo (TPS Content Editor 1.0): ruoli, moduli generati dagli schemi, pagine multilingua,
// blocchi (testo, foto, galleria, YouTube, Vimeo, video), script, media caricati, richieste di pubblicazione, Runtime 1.1.
const TPS_CE_TEST = true;
require __DIR__ . '/../src/Schema.php';
require __DIR__ . '/../src/Store.php';
require __DIR__ . '/../src/Editor.php';
require __DIR__ . '/../../../../backend/plugin-runtime.php';
set_error_handler(static function (int $no, string $msg, string $file, int $line): never { throw new ErrorException($msg, 0, $no, $file, $line); });
function ok(bool $v, string $why): void { if (!$v) throw new RuntimeException('FAIL: ' . $why); }
function fails(callable $f, string $why, string $contains = ''): void {
    try { $f(); } catch (Throwable $e) { if ($contains === '' || str_contains($e->getMessage(), $contains)) return; throw new RuntimeException("FAIL: $why (motivo diverso: {$e->getMessage()})"); }
    throw new RuntimeException('FAIL (accettato): ' . $why);
}
$root = dirname(__DIR__, 4);
$schemas = $root . '/backend/content-schemas';
$cfg = json_decode((string)file_get_contents($schemas . '/types.json'), true);
$tmp = sys_get_temp_dir() . '/tps-ce-ed-' . bin2hex(random_bytes(4));
mkdir($tmp . '/site/media', 0755, true); mkdir($tmp . '/data', 0700, true);
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys = ON');
$table = static fn(string $n): string => 'twc_p_tps_content_editor_' . $n;
TpsCeStore::migrate1($pdo, $table); TpsCeStore::migrate2($pdo, $table);
$s = new TpsCeStore($pdo, $table, $schemas, $cfg['types']);
$s->setLanguages($cfg['languages']['source'], $cfg['languages']['targets']);
$s->setMediaRoot($tmp . '/site/media');
$ed = new TpsCeEditor($s, $cfg['types'], $cfg['labels'], $tmp . '/site/media', '/media', $tmp . '/data');
$perms = [
    'admin' => ['posts.manage', 'posts.publish', 'pages.manage', 'media.manage'],
    'resp' => ['posts.review', 'media.manage'],
    'editor' => ['posts.draft', 'media.upload'],
    'autore' => ['posts.own.draft'],
];
$user = static fn(string $name, string $role) => ['id' => 7, 'username' => $name, 'role' => $role, 'csrf' => 'x', 'can' => static fn(string $p): bool => in_array($p, $perms[$role], true)];
$admin = $user('antonio', 'admin'); $resp = $user('giulia', 'resp'); $editor = $user('marco', 'editor'); $autore = $user('lucia', 'autore'); $altro = $user('pino', 'autore');
try {
    ok($ed->sectionTypes('pages') === ['pages'] && !in_array('pages', $ed->sectionTypes('posts'), true), 'sezioni: Post e Pagine');

    // 1. pannello: elenco e modulo generato dallo schema
    $html = $ed->render('posts', ['type' => 'blog', 'new' => '1'], $admin);
    foreach (['name="f[title]"', 'name="f[description]"', 'type="date" name="f[published]"', 'data-ce-json="blocks"', 'data-ce-json="scripts"', 'name="slug"', 'value="published"'] as $w) ok(str_contains($html, $w), "modulo del racconto: $w");
    $html = $ed->render('posts', ['type' => 'blog', 'new' => '1'], $editor);
    ok(!str_contains($html, 'data-ce-json="scripts"') && !str_contains($html, 'value="published"'), 'Editor: niente script né pubblicazione');
    ok(str_contains($ed->render('posts', [], $admin), '+ Nuovo'), 'elenco dei post');

    // 2. Editor crea una bozza (anche se chiede di pubblicare), con blocchi
    $blocks = [['type' => 'text', 'md' => 'Un **testo** in più.'], ['type' => 'youtube', 'id' => 'dQw4w9WgXcQ', 'title' => 'Video di prova'], ['type' => 'vimeo', 'id' => '76979871', 'title' => 'Vimeo di prova']];
    $post = ['type' => 'blog', 'slug' => 'festa-del-paese', 'edit' => '', 'rev' => '0', 'status' => 'published', 'body' => "## Ciao\r\nTesto.",
        'f' => ['title' => 'La festa del paese', 'description' => 'Racconto della festa', 'published' => '2026-12-03', 'author' => 'Marco', 'blocks' => json_encode($blocks)]];
    $r = $ed->save($post, $editor);
    $c = $s->get('blog', 'festa-del-paese');
    ok($c['status'] === 'draft' && $c['data']['draft'] === true && $c['body'] === "## Ciao\nTesto." && count($c['data']['blocks']) === 3, 'bozza creata dall\'Editor: ' . json_encode($r));
    ok($c['created_by'] === 'marco' && $c['updated_by'] === 'marco', 'autore della revisione = utente');
    $req = $ed->publishRequest();
    ok($req && $req['live'] === false && $req['by'] === 'marco', 'richiesta di pubblicazione dell\'anteprima');

    // aprire e salvare senza cambiare nulla non crea revisioni
    $form = ['type' => 'blog', 'edit' => 'festa-del-paese', 'rev' => (string)$c['revision'], 'status' => 'draft', 'body' => $c['body'],
        'f' => ['title' => $c['data']['title'], 'description' => $c['data']['description'], 'published' => $c['data']['published'], 'author' => 'Marco', 'blocks' => json_encode($c['data']['blocks'])]];
    ok($ed->save($form, $editor)['notice'] === 'Nessuna modifica.', 'salvataggio senza modifiche');

    // 3. permessi
    fails(fn() => $ed->save(['rev' => '0'] + $form, $editor), 'revisione superata', 'ricarica');
    fails(fn() => $ed->save($form + [], $altro), 'Autore: contenuti di altri', 'permesso');
    $f2 = $form; $f2['f']['scripts'] = json_encode([['kind' => 'src', 'src' => 'https://example.com/w.js']]);
    $ed->save($f2, $editor);
    ok(!isset($s->get('blog', 'festa-del-paese')['data']['scripts']), 'Editor: gli script inviati sono ignorati');
    $f3 = $form; $f3['status'] = 'published';
    $ed->save($f3, $resp);
    ok($s->get('blog', 'festa-del-paese')['status'] === 'published', 'Responsabile editoriale pubblica');
    ok($ed->publishRequest()['live'] === true, 'richiesta di pubblicazione del sito');
    $c = $s->get('blog', 'festa-del-paese');
    fails(fn() => $ed->save(['rev' => (string)$c['revision']] + $form, $editor), 'Editor: non modifica un contenuto pubblicato', 'permesso');
    ok(str_contains($ed->render('posts', ['type' => 'blog', 'edit' => 'festa-del-paese'], $editor), 'Sola lettura'), 'Editor: pubblicato in sola lettura');
    $own = ['type' => 'blog', 'slug' => 'ricordi-di-lucia', 'edit' => '', 'rev' => '0', 'status' => 'draft', 'body' => 'Testo.', 'f' => ['title' => 'Ricordi', 'description' => 'Ricordi di Lucia', 'published' => '2026-12-03', 'author' => 'Lucia']];
    $ed->save($own, $autore);
    $c2 = $s->get('blog', 'ricordi-di-lucia');
    $own2 = ['edit' => 'ricordi-di-lucia', 'rev' => (string)$c2['revision'], 'body' => 'Testo nuovo.'] + $own;
    ok(str_starts_with($ed->save($own2, $autore)['notice'], 'Salvato'), 'Autore modifica la propria bozza');
    fails(fn() => $ed->save(['rev' => (string)$s->get('blog', 'ricordi-di-lucia')['revision']] + $own2, $altro), 'Autore: bozza di un altro', 'permesso');
    fails(fn() => $ed->save(['type' => 'pages', 'slug' => 'chi-siamo', 'edit' => '', 'rev' => '0', 'f' => ['title' => 'x', 'description' => 'y', 'published' => '2026-12-03']], $resp), 'pagine solo con pages.manage', 'permesso');

    // 4. contenuti non validi
    $bad = $own; $bad['slug'] = 'html-nel-blocco'; $bad['f']['blocks'] = json_encode([['type' => 'text', 'md' => 'ciao <b>x</b>']]);
    fails(fn() => $ed->save($bad, $admin), 'HTML nel blocco di testo', 'HTML');
    $bad['f']['blocks'] = json_encode([['type' => 'youtube', 'id' => 'troppo-corto', 'title' => 'x']]);
    fails(fn() => $ed->save($bad, $admin), 'codice YouTube non valido', 'blocks');
    $bad['f']['blocks'] = '[{';
    fails(fn() => $ed->save($bad, $admin), 'JSON non valido', 'formato');
    $bad['f']['blocks'] = '[]'; $bad['f']['scripts'] = json_encode([['kind' => 'inline', 'code' => 'a</script><b>']]);
    fails(fn() => $ed->save($bad, $admin), 'script che chiude il tag', 'script');
    $bad['f']['scripts'] = json_encode([['kind' => 'src', 'src' => 'http://insicuro.example/x.js']]);
    fails(fn() => $ed->save($bad, $admin), 'script non https', 'scripts');

    // 5. pagina libera multilingua con foto caricata, galleria, video e script (amministratore)
    $png = $tmp . '/foto.png';
    $im = imagecreatetruecolor(3000, 2000); imagefilledrectangle($im, 0, 0, 2999, 1999, imagecolorallocate($im, 200, 40, 30)); imagepng($im, $png); imagedestroy($im);
    fails(fn() => $ed->storeFile($png, 'foto.png', filesize($png), ['id' => 'tramonto', 'alt' => ''], 'antonio'), 'foto senza testo alternativo', 'alternativo');
    $msg = $ed->storeFile($png, 'Tramonto Punta Alice.png', filesize($png), ['alt' => 'Tramonto sul mare a Punta Alice', 'author' => 'Antonio', 'license' => 'Tutti i diritti riservati'], 'antonio');
    ok(str_contains($msg, '"tramonto-punta-alice"') && str_contains($msg, '2400×1600'), 'foto caricata e ridotta a 2400 px: ' . $msg);
    $ed->storeFile($png, 'seconda.png', filesize($png), ['alt' => 'Seconda foto di prova'], 'antonio');
    fails(fn() => $ed->storeFile($png, 'seconda.png', filesize($png), ['alt' => 'Doppione'], 'antonio'), 'id già usato', 'già usato');
    file_put_contents($tmp . '/v.mp4', "\0\0\0\x18ftypmp42" . str_repeat("\0", 64));
    $vmsg = $ed->storeFile($tmp . '/v.mp4', 'clip.mp4', 88, ['alt' => ''], 'antonio');
    ok(str_contains($vmsg, '/media/') && str_contains($vmsg, '.mp4'), 'video caricato');
    file_put_contents($tmp . '/x.php', '<?php echo 1;');
    fails(fn() => $ed->storeFile($tmp . '/x.php', 'x.php', 14, ['alt' => 'x'], 'antonio'), 'file non ammesso', 'non ammesso');
    ok(is_file($tmp . '/site/media/.htaccess') && str_contains((string)file_get_contents($tmp . '/site/media/.htaccess'), 'RemoveHandler .php'), 'cartella media senza esecuzione di script');
    $media = $s->listMedia();
    $video = array_values(array_filter($media, fn($m) => $m['kind'] === 'video'))[0]['src'];
    ok(count($media) === 3 && $media[0]['bytes'] > 0, 'elenco dei media');
    $pageBlocks = [['type' => 'photo', 'photo' => 'tramonto-punta-alice', 'caption' => 'Punta Alice'], ['type' => 'gallery', 'photos' => ['tramonto-punta-alice', 'seconda']],
        ['type' => 'video', 'src' => $video, 'title' => 'Il nostro video'], ['type' => 'text', 'md' => 'Fine.']];
    $page = ['type' => 'pages', 'slug' => 'chi-siamo', 'edit' => '', 'rev' => '0', 'status' => 'published', 'body' => 'Siamo **uPakk**.',
        'f' => ['title' => 'Chi siamo', 'description' => 'Chi siamo e cosa facciamo', 'h1' => 'Chi siamo', 'published' => '2026-12-03', 'photo' => 'tramonto-punta-alice',
            'blocks' => json_encode($pageBlocks), 'scripts' => json_encode([['kind' => 'src', 'src' => 'https://example.com/widget.js', 'placement' => 'head', 'async' => true], ['kind' => 'inline', 'code' => 'console.log("ok")']])]];
    $ed->save($page, $admin);
    $p = $s->get('pages', 'chi-siamo');
    ok($p['status'] === 'published' && $p['data']['draft'] === false && count($p['data']['scripts']) === 2, 'pagina pubblicata con blocchi e script');
    fails(fn() => $ed->deleteMedia(['id' => 'tramonto-punta-alice'], $admin), 'file in uso non si elimina', 'usato');
    $ed->storeFile($png, 'da-buttare.png', filesize($png), ['alt' => 'Foto da eliminare'], 'antonio');
    ok($ed->deleteMedia(['id' => 'da-buttare'], $admin)['notice'] === 'File eliminato.' && count($s->listMedia()) === 3, 'file non usato eliminato');
    ok(str_contains($ed->render('media', [], $admin), 'tramonto-punta-alice'), 'pagina Media');

    // traduzione EN della pagina: campi tradotti (titolo, descrizione, h1, blocchi) e impronta dell'originale
    $html = $ed->render('pages', ['type' => 'pages', 'edit' => 'chi-siamo', 'lang' => 'en'], $admin);
    ok(str_contains($html, 'name="f[h1]"') && str_contains($html, 'data-ce-json="blocks"') && !str_contains($html, 'name="f[photo]"') && str_contains($html, 'Traduzione mancante'), 'modulo della traduzione');
    $trBlocks = $pageBlocks; $trBlocks[0]['caption'] = 'Punta Alice at sunset'; $trBlocks[3]['md'] = 'The end.';
    $ed->saveTranslation(['type' => 'pages', 'edit' => 'chi-siamo', 'lang' => 'en', 'reviewed' => '1', 'body' => 'We are **uPakk**.',
        'f' => ['title' => 'About us', 'description' => 'Who we are and what we do', 'h1' => 'About us', 'blocks' => json_encode($trBlocks)]], $admin);
    $st = array_values(array_filter($s->translationStatus('pages'), fn($x) => $x['lang'] === 'en'))[0]['state'];
    ok($st === 'aggiornata', 'traduzione EN aggiornata');
    $exp = $s->export();
    $tr = array_values(array_filter($exp['collections']['translations'], fn($t) => $t['id'] === 'pages/en/chi-siamo'))[0];
    ok($tr['data']['blocks'][0]['caption'] === 'Punta Alice at sunset' && $tr['data']['reviewed'] === true, 'traduzione nell\'export');
    ok(count($exp['media']) === 3 && $exp['media'][2]['id'] === 'tramonto-punta-alice' && $exp['media'][2]['width'] === 2400, 'media nell\'export');
    ok($exp['checksum'] === hash('sha256', TpsCeStore::canonical($exp['collections'])), 'checksum invariato nella forma');
    TpsCeStore::checkExport($exp);

    // rinomina e versioni
    $ed->rename(['type' => 'pages', 'edit' => 'chi-siamo', 'to' => 'chi-siamo-noi'], $admin);
    ok($s->get('pages', 'chi-siamo-noi') && $s->redirects()[0]['from'] === 'chi-siamo', 'cambio di indirizzo con redirect');
    fails(fn() => $ed->rename(['type' => 'pages', 'edit' => 'chi-siamo-noi', 'to' => 'altro'], $editor), 'Editor non rinomina');
    ok(str_contains($ed->render('pages', ['type' => 'pages', 'edit' => 'chi-siamo-noi'], $admin), 'Versioni'), 'storico delle versioni');

    // 6. Runtime 1.1: sezioni e azioni operative, file statici
    $api = new TwcPluginApi('tps-content-editor', ['capabilities' => ['panel.operational']], null, $tmp);
    $api->opSection('posts', 'Post', fn() => 'x');
    $api->opAction('p_ce_save', ['posts.manage'], fn() => []);
    fails(fn() => $api->opSection('users', 'Utenti', fn() => ''), 'sezione operativa non ammessa', 'non valida');
    fails(fn() => $api->opAction('ce_save', ['posts.manage'], fn() => []), 'azione senza prefisso p_', 'non valida');
    fails(fn() => (new TwcPluginApi('x', ['capabilities' => []], null, $tmp))->opSection('posts', 'Post', fn() => ''), 'capacità non dichiarata', 'capacità');
    mkdir($tmp . '/plugins/tps-content-editor/assets', 0755, true);
    file_put_contents($tmp . '/plugins/tps-content-editor/assets/editor.js', 'console.log(1)');
    file_put_contents($tmp . '/plugin-runtime.json', json_encode(['plugins' => ['tps-content-editor' => ['enabled' => true]]]));
    ob_start(); TwcRuntime::serveAsset($tmp, $tmp . '/plugins', 'tps-content-editor/editor.js'); $out = ob_get_clean();
    ok($out === 'console.log(1)', 'file statico del plugin acceso');
    foreach (['tps-content-editor/../x.js', 'tps-content-editor/editor.php', 'altro-plugin/editor.js'] as $bad) { ob_start(); TwcRuntime::serveAsset($tmp, $tmp . '/plugins', $bad); ok(ob_get_clean() === '', "file statico rifiutato: $bad"); }
    file_put_contents($tmp . '/plugins/tps-content-editor/.twc-files.json', json_encode(['files' => ['assets/editor.js' => str_repeat('0', 64)]]));
    ob_start(); TwcRuntime::serveAsset($tmp, $tmp . '/plugins', 'tps-content-editor/editor.js'); ok(ob_get_clean() === '', 'file statico alterato rifiutato');
    echo "TPS Content Editor 1.0: ruoli, moduli, pagine multilingua, blocchi foto/galleria/YouTube/Vimeo/video, script, media, traduzioni, versioni, richieste di pubblicazione, Runtime 1.1 — OK\n";
} finally {
    exec('rm -rf ' . escapeshellarg($tmp));
}
