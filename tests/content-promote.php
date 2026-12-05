<?php
declare(strict_types=1);
// Migrazione Staging → Live del Core via API firmata: due database separati (staging e produzione), cartelle private separate.
// Lo staging propone solo ciò che ha creato, modificato o eliminato e non ha ancora migrato; www riceve file e pacchetto,
// scrive solo le parti ricevute, non sovrascrive i contenuti modificati anche su www (salvo "sovrascrivi"); la ricevuta chiude
// il giro; la copia www → staging non sovrascrive il lavoro dello staging. Firma, anti-ripetizione, orologio, chiave sbagliata.
const TPS_CONTENT_TEST = true;
require __DIR__ . '/../backend/site-config.php';
require __DIR__ . '/../backend/content/content-core.php';
require __DIR__ . '/../backend/content/content-promote-api.php';
set_error_handler(static function (int $no, string $msg, string $file, int $line): never { throw new ErrorException($msg, 0, $no, $file, $line); });
function ok(bool $v, string $why): void { if (!$v) throw new RuntimeException('FAIL: ' . $why); }
function fails(callable $f, string $why, string $contains = ''): void {
    try { $f(); } catch (Throwable $e) { if ($contains === '' || str_contains($e->getMessage(), $contains)) return; throw new RuntimeException("FAIL: $why (motivo diverso: {$e->getMessage()})"); }
    throw new RuntimeException('FAIL (accettato): ' . $why);
}
$tmp = realpath(sys_get_temp_dir()) . '/tps-promo-' . bin2hex(random_bytes(4));
foreach (['private/staging', 'private/production', 'stage/media', 'www/media'] as $d) mkdir("$tmp/$d", 0700, true);
foreach (['staging', 'production'] as $e) { file_put_contents("$tmp/private/$e/app.key", base64_encode(random_bytes(32))); chmod("$tmp/private/$e/app.key", 0600); }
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
$P = new TpsPromotion($pProd, $prod, "$tmp/www/media", "$tmp/private/production", $clock);
$S = new TpsPromotion($pStage, $stage, "$tmp/stage/media", "$tmp/private/staging", $clock);
$post = fn(string $title) => ['title' => $title, 'description' => "Descrizione di $title per la prova.", 'published' => '2026-12-01', 'author' => 'Redazione', 'draft' => false];
$tr = fn(string $slug, string $title) => ['kind' => 'blog', 'lang' => 'en', 'source' => $slug, 'source_hash' => $stage->sourceHash('blog', $slug), 'title' => $title, 'description' => "English description of $title.", 'reviewed' => true];
$jpeg = function (int $w): string { $i = imagecreatetruecolor($w, 10); ob_start(); imagejpeg($i); return (string)ob_get_clean(); };
$J1 = $jpeg(20); $J2 = $jpeg(30);
try {
    // 0. chiave e collegamento: generata sullo staging, conservata cifrata, incollata su www
    $key = TpsPromoteLink::generate();
    ok(TpsPromoteLink::valid($key) && !TpsPromoteLink::valid('tpsk1_corta') && TpsPromoteLink::generate() !== $key, 'chiave casuale nel formato tpsk1_');
    TpsPromoteLink::save("$tmp/private/staging", ['url' => TpsPromoteLink::normalizeUrl('www.esempio.it/'), 'key' => $key, 'created_at' => '2026-12-04 09:00:00']);
    TpsPromoteLink::save("$tmp/private/production", ['key' => $key, 'created_at' => '2026-12-04 09:01:00']);
    ok(TpsPromoteLink::load("$tmp/private/staging")['url'] === 'https://www.esempio.it' && TpsPromoteLink::load("$tmp/private/production")['key'] === $key, 'collegamento salvato e riletto');
    ok(!str_contains((string)file_get_contents("$tmp/private/staging/content/promote-link.enc"), $key) && (fileperms("$tmp/private/staging/content/promote-link.enc") & 0777) === 0600, 'chiave cifrata, file privato');
    ok(TpsPromoteLink::normalizeUrl('https://Prod.Esempio.com/backend/') === 'https://prod.esempio.com', 'indirizzo di produzione: dominio qualsiasi');
    foreach (['http://www.esempio.it', 'https://utente@www.esempio.it', 'https://www.esempio.it/x', 'ftp://x.it', 'https://intranet'] as $bad) fails(fn() => TpsPromoteLink::normalizeUrl($bad), "indirizzo rifiutato: $bad", 'non valido');

    // trasporto delle prove: richiesta firmata, verificata da www come fa backend/promote-api.php
    $receiver = new TpsPromoteReceiver($P, $prod, "$tmp/www/media", "$tmp/private/production", null, 'Sito di prova');
    $nonces = "$tmp/private/production/content/promote-nonces";
    $sent = [];
    $transport = function (string $op, array $payload) use ($key, $receiver, $nonces, &$now, &$sent): array {
        $body = json_encode(['op' => $op] + $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $why = TpsPromoteLink::verify($key, array_change_key_case(TpsPromoteLink::headers($key, $body, $now)), $body, $nonces, $now);
        if ($why !== null) throw new RuntimeException("www: $why");
        $sent[] = $op;
        return $receiver->handle(json_decode($body, true));
    };
    $client = new TpsPromoteClient('https://www.esempio.it', $key, $transport);
    ok($client->call('ping')['site'] === 'Sito di prova', 'ping');

    // firma: chiave sbagliata, corpo cambiato, ripetizione, orologio
    $body = '{"op":"ping"}';
    $h = array_change_key_case(TpsPromoteLink::headers($key, $body, $now));
    ok(TpsPromoteLink::verify(TpsPromoteLink::generate(), $h, $body, $nonces, $now) !== null, 'chiave sbagliata rifiutata');
    ok(str_contains((string)TpsPromoteLink::verify($key, $h, '{"op":"apply"}', $nonces, $now), 'firma'), 'corpo cambiato rifiutato');
    ok(TpsPromoteLink::verify($key, $h, $body, $nonces, $now) === null && str_contains((string)TpsPromoteLink::verify($key, $h, $body, $nonces, $now), 'ripetizione'), 'stessa richiesta due volte: la seconda rifiutata');
    ok(str_contains((string)TpsPromoteLink::verify($key, array_change_key_case(TpsPromoteLink::headers($key, $body, $now - 400)), $body, $nonces, $now), 'orologio'), 'richiesta vecchia rifiutata');
    ok(str_contains((string)TpsPromoteLink::verify($key, ['x-tps-key' => TpsPromoteLink::fingerprint($key)], $body, $nonces, $now), 'non firmata'), 'senza firma');

    // 1. produzione con tre racconti; copia nello staging: niente da migrare
    foreach (['alfa' => 'Alfa', 'beta' => 'Beta', 'gamma' => 'Gamma'] as $slug => $t) $prod->save('blog', $slug, $post($t), "Testo di $t.", 'antonio');
    $r = $S->seed($prod->export());
    ok(!$r['errors'] && $r['created'] === 3 && $S->candidates() === [], 'copia da www: nessun contenuto da migrare');

    // 2. lavoro sullo staging: alfa modificato, traduzione EN di beta, pagina nuova con una foto caricata sullo staging
    $now += 3600;
    $stage->save('blog', 'alfa', $post('Alfa rivisto'), 'Testo nuovo di Alfa.', 'marco');
    $stage->saveTranslation('blog', 'beta', 'en', $tr('beta', 'Beta'), 'English text.', 'marco');
    mkdir("$tmp/stage/media/2026/12", 0755, true);
    file_put_contents("$tmp/stage/media/2026/12/pannelli.jpg", $J1);
    $stage->addMedia('pannelli', 'image', '/media/2026/12/pannelli.jpg', 'Pannelli sul tetto', '', '', 'marco');
    $stage->save('pages', 'impianti', ['title' => 'Impianti', 'description' => 'Pagina nuova creata sullo staging.', 'published' => '2026-12-04', 'draft' => false, 'photo' => 'pannelli'], 'Testo.', 'marco');
    $c = array_column($S->candidates(), null, 'key');
    ok(count($c) === 3 && isset($c['blog/alfa'], $c['blog/beta'], $c['pages/impianti']) && !isset($c['blog/gamma']), 'tre contenuti da migrare, gamma (solo copiato) no');
    ok(array_column($c['blog/beta']['parts'], 'lang') === ['en'] && $c['pages/impianti']['new'] && !$c['blog/alfa']['new'], 'parti: solo la traduzione di beta; impianti nuovo');
    fails(fn() => $S->package(['blog/gamma', '../x'], 'marco'), 'contenuto non modificato rifiutato', 'nessun contenuto');

    // 3. intanto su www qualcuno modifica alfa: conflitto
    $now += 600;
    $prod->save('blog', 'alfa', $post('Alfa da www'), 'Modificato in produzione.', 'antonio');
    $betaMain = $prod->get('blog', 'beta')['hash'];

    // 4. "Pubblica su www" di tutto: foto spedita, alfa NON sovrascritto (conflitto), il resto scritto subito
    $sent = [];
    $res = $client->push($S, array_column($S->candidates(), 'key'), 'marco');
    ok($sent === ['media_need', 'media_put', 'apply'], 'sequenza: file mancanti, file, pacchetto: ' . implode(',', $sent));
    ok(count($res['applied']) === 2 && $res['media'] === 1 && $res['github'] && $res['skipped'][0]['key'] === 'blog/alfa' && $res['skipped'][0]['state'] === 'conflict', 'due contenuti scritti, alfa in conflitto');
    ok($prod->get('blog', 'beta')['hash'] === $betaMain && $prod->translation('blog', 'beta', 'en')['body'] === 'English text.', 'beta: solo la traduzione, contenuto principale di www intatto');
    ok($prod->get('pages', 'impianti')['data']['photo'] === 'pannelli' && file_get_contents("$tmp/www/media/2026/12/pannelli.jpg") === $J1 && array_column($prod->listMedia(), 'id') === ['pannelli'], 'pagina nuova, file copiato e registrato');
    ok($prod->get('blog', 'alfa')['data']['title'] === 'Alfa da www' && $prod->get('blog', 'gamma')['revision'] === 1, 'alfa e gamma non toccati');
    ok($prod->get('pages', 'impianti')['updated_by'] === 'staging.marco', 'autore su www: staging.<utente>');
    ok(glob("$tmp/private/production/content/promote-incoming/*") === [], 'file in arrivo puliti');
    ok(TpsPromoteReceiver::readLog("$tmp/private/production")[0]['applied'] === 2, 'registro degli arrivi su www');
    ok(is_file("$tmp/private/production/content/publish-request.json"), 'pubblicazione richiesta su www');
    ok(array_column($S->candidates(), 'key') === ['blog/alfa'] && $S->lastPromotion()['count'] === 2, 'sullo staging resta solo alfa');

    // 5. "sovrascrivi": alfa scritto anche se modificato su www
    $res = $client->push($S, ['blog/alfa'], 'marco', true);
    ok($res['applied'] === ['blog/alfa'] && $prod->get('blog', 'alfa')['data']['title'] === 'Alfa rivisto' && $S->candidates() === [], 'sovrascrivi: alfa pubblicato, staging allineato');

    // 6. modificato di nuovo dopo la migrazione: si ripropone, non più "nuovo"; la foto c'è già: non si rispedisce
    $stage->save('pages', 'impianti', ['title' => 'Impianti fotovoltaici', 'description' => 'Pagina nuova creata sullo staging.', 'published' => '2026-12-04', 'draft' => false, 'photo' => 'pannelli'], 'Testo.', 'marco');
    $c = array_column($S->candidates(), null, 'key');
    ok(isset($c['pages/impianti']) && !$c['pages/impianti']['new'], 'ripropone, non più nuovo');
    $sent = [];
    $client->push($S, ['pages/impianti'], 'marco');
    ok($sent === ['media_need', 'apply'] && $prod->get('pages', 'impianti')['data']['title'] === 'Impianti fotovoltaici', 'foto già su www: solo il pacchetto');

    // 7. eliminazione sullo staging: si propone e su www sparisce
    $stage->delete('blog', 'gamma', 'marco');
    $c = array_column($S->candidates(), null, 'key');
    ok(isset($c['blog/gamma']) && $c['blog/gamma']['delete'], 'eliminazione proposta');
    // la copia www → staging non la ripesca
    $r = $S->seed($prod->export());
    ok(!$r['errors'] && $stage->get('blog', 'gamma') === null && in_array('blog/gamma', $r['kept'], true), 'copia da www: l\'eliminazione resta');
    $res = $client->push($S, ['blog/gamma'], 'marco');
    ok($res['applied'] === ['blog/gamma'] && $prod->get('blog', 'gamma') === null && $prod->removed()[0]['slug'] === 'gamma' && $S->candidates() === [], 'eliminato su www, staging allineato');

    // 7b. doppione eliminato sullo staging con la "pagina che resta": su www sparisce e il 301 arriva con lui
    $now += 60;
    $stage->save('blog', 'delta', $post('Delta doppione'), 'Testo.', 'marco');
    $client->push($S, ['blog/delta'], 'marco');
    ok($prod->get('blog', 'delta') !== null, 'doppione arrivato su www');
    $now += 60;
    $stage->delete('blog', 'delta', 'marco', 'alfa');
    $pkg = $S->package(['blog/delta'], 'marco');
    ok($pkg['items'][0]['delete'] && $pkg['items'][0]['redirect_to'] === 'alfa', 'la pagina che resta viaggia nel pacchetto');
    $res = $client->push($S, ['blog/delta'], 'marco');
    ok($res['applied'] === ['blog/delta'] && $prod->get('blog', 'delta') === null, 'doppione eliminato su www');
    ok(in_array(['type' => 'blog', 'lang' => '', 'from' => 'delta', 'to' => 'alfa'], $prod->redirects(), true), 'redirect 301 creato anche su www');

    // 8. file alterato in arrivo: rifiutato, nessun dato scritto
    $now += 60;
    file_put_contents("$tmp/stage/media/2026/12/altro.jpg", $J2);
    $stage->addMedia('altra-foto', 'image', '/media/2026/12/altro.jpg', 'Un\'altra foto', '', '', 'marco');
    $stage->save('blog', 'alfa', ['blocks' => [['type' => 'photo', 'photo' => 'altra-foto']]] + $post('Alfa con foto'), 'Testo.', 'marco');
    $sha = hash('sha256', $J2);
    fails(fn() => $client->call('media_put', ['sha256' => $sha, 'ext' => 'jpg', 'total' => strlen($J2), 'offset' => 5, 'data' => base64_encode('x')]), 'pezzo fuori sequenza', 'sequenza');
    fails(fn() => $client->call('media_put', ['sha256' => $sha, 'ext' => 'jpg', 'total' => 9, 'offset' => 0, 'data' => base64_encode('MANOMESSO')]), 'file alterato in arrivo', 'alterato');
    fails(fn() => $client->call('media_put', ['sha256' => $sha, 'ext' => 'php', 'total' => 9, 'offset' => 0, 'data' => base64_encode('MANOMESSO')]), 'estensione non ammessa', 'non valido');
    $bad = new TpsPromoteClient('https://www.esempio.it', $key, function (string $op, array $p) use ($transport) { if ($op === 'media_put') return ['ok' => true]; return $transport($op, $p); });
    fails(fn() => $bad->push($S, ['blog/alfa'], 'marco'), 'file mai arrivato', 'non ricevuto');
    ok($prod->get('blog', 'alfa')['data']['title'] === 'Alfa rivisto' && in_array('blog/alfa', array_column($S->candidates(), 'key'), true), 'nessun dato scritto, resta da migrare');
    $client->push($S, ['blog/alfa'], 'marco');
    ok($prod->get('blog', 'alfa')['data']['title'] === 'Alfa con foto' && is_file("$tmp/www/media/2026/12/altro.jpg"), 'al nuovo tentativo arriva tutto');

    echo "Migrazione Staging → Live via API: chiave, firma, proposte, file, conflitti, sovrascrivi, eliminazioni, ricevuta, copia www → staging — OK\n";
} finally { exec('rm -rf ' . escapeshellarg($tmp)); }
