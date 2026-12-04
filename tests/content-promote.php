<?php
declare(strict_types=1);
// Migrazione Staging → Live del Core: due database separati (staging e produzione), cartella privata condivisa.
// Lo staging propone solo ciò che ha creato o modificato e non ha ancora migrato; www confronta, segnala i conflitti,
// scrive solo le parti scelte (mai altri contenuti), copia i file; la ricevuta chiude il giro; la copia www → staging
// non sovrascrive il lavoro dello staging.
const TPS_CONTENT_TEST = true;
require __DIR__ . '/../backend/content/content-core.php';
set_error_handler(static function (int $no, string $msg, string $file, int $line): never { throw new ErrorException($msg, 0, $no, $file, $line); });
function ok(bool $v, string $why): void { if (!$v) throw new RuntimeException('FAIL: ' . $why); }
function fails(callable $f, string $why, string $contains = ''): void {
    try { $f(); } catch (Throwable $e) { if ($contains === '' || str_contains($e->getMessage(), $contains)) return; throw new RuntimeException("FAIL: $why (motivo diverso: {$e->getMessage()})"); }
    throw new RuntimeException('FAIL (accettato): ' . $why);
}
$tmp = sys_get_temp_dir() . '/tps-promo-' . bin2hex(random_bytes(4));
foreach (['private/staging', 'private/production', 'stage/media', 'www/media'] as $d) mkdir("$tmp/$d", 0700, true);
$now = strtotime('2026-12-04 09:00:00 UTC');
$clock = function () use (&$now) { return $now; };
$db = fn() => new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pProd = $db(); $pStage = $db();
$mk = function (PDO $pdo, string $media) use ($clock) {
    $cfg = contentConfig(); contentMigrate($pdo);
    $s = new TpsContentStore($pdo, 'contentTable', contentSchemaDir(), $cfg['types'], $clock);
    $s->setLanguages($cfg['languages']['source'], $cfg['languages']['targets']); $s->setMediaRoot($media);
    return $s;
};
$prod = $mk($pProd, "$tmp/www/media"); $stage = $mk($pStage, "$tmp/stage/media");
$P = new TpsPromotion($pProd, $prod, "$tmp/private/transfer", "$tmp/www/media", "$tmp/private/production", $clock);
$S = new TpsPromotion($pStage, $stage, "$tmp/private/transfer", "$tmp/stage/media", "$tmp/private/staging", $clock);
$post = fn(string $title, string $body = 'Testo.') => ['title' => $title, 'description' => "Descrizione di $title per la prova.", 'published' => '2026-12-01', 'author' => 'Redazione', 'draft' => false];
$tr = fn(string $slug, string $title) => ['kind' => 'blog', 'lang' => 'en', 'source' => $slug, 'source_hash' => $stage->sourceHash('blog', $slug), 'title' => $title, 'description' => "English description of $title.", 'reviewed' => true];
$jpeg = function (int $w): string { $i = imagecreatetruecolor($w, 10); ob_start(); imagejpeg($i); return (string)ob_get_clean(); };
$J1 = $jpeg(20); $J2 = $jpeg(30);
try {
    // 1. produzione con tre racconti; copia nello staging: niente da migrare
    foreach (['alfa' => 'Alfa', 'beta' => 'Beta', 'gamma' => 'Gamma'] as $slug => $t) $prod->save('blog', $slug, $post($t), "Testo di $t.", 'antonio');
    $r = $S->seed($prod->export());
    ok(!$r['errors'] && $r['created'] === 3 && $S->candidates() === [], 'copia da www: nessun contenuto da migrare');
    ok(is_file("$tmp/private/staging/content/seeded-at.json"), 'ora della copia registrata');

    // 2. lavoro sullo staging: alfa modificato, traduzione EN di beta, pagina nuova con una foto caricata sullo staging
    $now += 3600;
    $stage->save('blog', 'alfa', $post('Alfa rivisto'), 'Testo nuovo di Alfa.', 'marco');
    $stage->saveTranslation('blog', 'beta', 'en', $tr('beta', 'Beta'), 'English text.', 'marco');
    mkdir("$tmp/stage/media/2026/12", 0755, true);
    file_put_contents("$tmp/stage/media/2026/12/pannelli.jpg", $J1);
    $stage->addMedia('pannelli', 'image', '/media/2026/12/pannelli.jpg', 'Pannelli sul tetto', '', '', 'marco');
    $stage->save('pages', 'impianti', ['title' => 'Impianti', 'description' => 'Pagina nuova creata sullo staging.', 'published' => '2026-12-04', 'draft' => false, 'photo' => 'pannelli'], 'Testo.', 'marco');
    $c = array_column($S->candidates(), null, 'key');
    ok(array_keys($c) === array_keys(array_column(array_map(fn($k) => ['key' => $k], ['pages/impianti', 'blog/alfa', 'blog/beta']), null, 'key')) || count($c) === 3, 'tre contenuti da migrare: ' . implode(', ', array_keys($c)));
    ok(isset($c['blog/alfa'], $c['blog/beta'], $c['pages/impianti']) && !isset($c['blog/gamma']), 'gamma (solo copiato) non si propone');
    ok(array_column($c['blog/beta']['parts'], 'lang') === ['en'] && $c['pages/impianti']['new'] && !$c['blog/alfa']['new'], 'parti: solo la traduzione di beta; impianti nuovo');

    // 3. pacchetto: solo le parti da migrare, con la foto
    $pkg = $S->prepare(['blog/alfa', 'blog/beta', 'pages/impianti', 'blog/gamma', '../x'], 'marco');
    ok(count($pkg['items']) === 3 && $S->pending()['id'] === $pkg['id'], 'pacchetto con i tre contenuti (gamma e chiavi non valide ignorati)');
    $items = array_column($pkg['items'], null, 'slug');
    ok($items['beta']['main'] === null && count($items['beta']['translations']) === 1 && $items['impianti']['media'] === ['pannelli'] && count($pkg['media']) === 1, 'beta senza contenuto principale; foto nel pacchetto');
    fails(fn() => $S->prepare(['blog/gamma'], 'marco'), 'contenuto non modificato rifiutato', 'nessun contenuto');

    // 4. intanto su www qualcuno modifica alfa: conflitto
    $now += 600;
    $before = $prod->export()['checksum'];
    $prod->save('blog', 'alfa', $post('Alfa da www'), 'Modificato in produzione.', 'antonio');
    $betaMain = $prod->get('blog', 'beta')['hash'];
    $rev = array_column($P->review()['items'], null, 'key');
    ok($rev['blog/alfa']['state'] === 'conflict' && $rev['blog/beta']['state'] === 'update' && $rev['pages/impianti']['state'] === 'new', 'stati: conflitto, aggiorna, nuovo');
    ok($prod->get('pages', 'impianti') === null, 'il controllo non scrive nulla in produzione');

    // 5. conferma solo di beta e impianti
    $res = $P->apply(['blog/beta', 'pages/impianti'], 'antonio', null);
    ok($res['count'] === 2 && $res['media'] === 1 && $res['github'] && $res['skipped'] === 1, 'due contenuti messi in produzione, una foto, pubblicazione richiesta');
    ok($prod->get('blog', 'beta')['hash'] === $betaMain && $prod->translation('blog', 'beta', 'en')['body'] === 'English text.', 'beta: solo la traduzione, contenuto principale di www intatto');
    ok($prod->get('pages', 'impianti')['data']['photo'] === 'pannelli' && file_get_contents("$tmp/www/media/2026/12/pannelli.jpg") === $J1, 'pagina nuova e file copiato');
    ok(array_column($prod->listMedia(), 'id') === ['pannelli'], 'foto registrata su www');
    ok($prod->get('blog', 'alfa')['data']['title'] === 'Alfa da www' && $prod->get('blog', 'gamma')['revision'] === 1, 'alfa (non scelto) e gamma non toccati');
    ok($S->pending() === null && $P->review() === null, 'pacchetto chiuso');
    ok(is_file("$tmp/private/production/content/publish-request.json"), 'pubblicazione richiesta su www');

    // 6. lo staging legge la ricevuta: resta solo alfa
    ok(array_column($S->candidates(), 'key') === ['blog/alfa'] && $S->lastPromotion()['count'] === 2, 'dopo la ricevuta resta solo alfa');
    $stage->save('pages', 'impianti', ['title' => 'Impianti fotovoltaici', 'description' => 'Pagina nuova creata sullo staging.', 'published' => '2026-12-04', 'draft' => false, 'photo' => 'pannelli'], 'Testo.', 'marco');
    ok(in_array('pages/impianti', array_column($S->candidates(), 'key'), true), 'modificato di nuovo dopo la migrazione: si ripropone');
    $c = array_column($S->candidates(), null, 'key');
    ok(!$c['pages/impianti']['new'], 'già migrato una volta: non più "nuovo"');

    // 7. copia www → staging: il lavoro dello staging resta, il resto si aggiorna
    $prod->save('blog', 'gamma', $post('Gamma da www'), 'Aggiornato.', 'antonio');
    $r = $S->seed($prod->export());
    ok(!$r['errors'] && in_array('blog/alfa', $r['kept'], true) && in_array('pages/impianti', $r['kept'], true), 'alfa e impianti lasciati come sono');
    ok($stage->get('blog', 'alfa')['data']['title'] === 'Alfa rivisto' && $stage->get('blog', 'gamma')['data']['title'] === 'Gamma da www', 'staging: lavoro conservato, gamma aggiornato');
    ok($stage->translation('blog', 'beta', 'en')['body'] === 'English text.' && !in_array('blog/beta', array_column($S->candidates(), 'key'), true), 'beta migrato: resta allineato e non si ripropone');

    // 8. pacchetto alterato: file diverso rifiutato
    $pkg = $S->prepare(['pages/impianti'], 'marco');
    ok($P->review()['items'][0]['state'] === 'update', 'impianti: aggiornamento');
    $now += 60;
    $S->cancel();
    ok($P->review() === null, 'pacchetto annullato dallo staging');
    file_put_contents("$tmp/stage/media/2026/12/altro.jpg", $J2);
    $stage->addMedia('altra-foto', 'image', '/media/2026/12/altro.jpg', 'Un\'altra foto', '', '', 'marco');
    $stage->save('blog', 'alfa', ['blocks' => [['type' => 'photo', 'photo' => 'altra-foto']]] + $post('Alfa rivisto'), 'Testo nuovo di Alfa.', 'marco');
    $pkg = $S->prepare(['blog/alfa'], 'marco');
    file_put_contents("$tmp/private/transfer/staging-to-production/" . $pkg['media'][0]['file'], 'MANOMESSO');
    fails(fn() => $P->apply(['blog/alfa'], 'antonio', null), 'file alterato', 'alterato');
    ok($prod->get('blog', 'alfa')['data']['title'] === 'Alfa da www', 'file alterato: nessun dato scritto');
    echo "Migrazione Staging → Live: proposte, pacchetto, conflitti, conferma parziale, ricevuta, copia www → staging — OK\n";
} finally { exec('rm -rf ' . escapeshellarg($tmp)); }
