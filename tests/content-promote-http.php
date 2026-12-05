<?php
declare(strict_types=1);
// Pannello della migrazione Staging → Live: collegamento (solo Amministratore Tecnico: indirizzo di www e chiave sullo
// staging, chiave incollata su www), pubblicazione con un clic dallo staging, registro degli arrivi su www.
// Ogni ambiente gira in un processo a parte (costante WEB_CORE_ENVIRONMENT); www è chiamato in processo con la stessa firma.
//   php tests/content-promote-http.php            avvia le due prove
if (($argv[1] ?? '') === '') {
    $tmp = realpath(sys_get_temp_dir()) . '/tps-promo-http-' . bin2hex(random_bytes(4));
    foreach (['staging', 'production'] as $e) { mkdir("$tmp/$e", 0700, true); file_put_contents("$tmp/$e/app.key", base64_encode(random_bytes(32))); chmod("$tmp/$e/app.key", 0600); }
    try {
        foreach (['production', 'staging', 'production'] as $i => $env) {
            $out = [];
            exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . " $env " . escapeshellarg($tmp) . " $i 2>&1", $out, $rc);
            if ($rc !== 0) { fwrite(STDERR, implode("\n", $out) . "\n"); exit(1); }
            echo implode("\n", $out) . "\n";
        }
    } finally { exec('rm -rf ' . escapeshellarg($tmp)); }
    exit(0);
}
[, $env, $tmp, $round] = $argv;
define('WEB_CORE_ENVIRONMENT', $env);
const TPS_CONTENT_TEST = true;
require __DIR__ . '/../backend/site-config.php';
require __DIR__ . '/../backend/content/promote-http.php';
function auditEvent(PDO $pdo, string $e, string $o): void { $GLOBALS['audit'][] = "$e:$o"; }
function ok(bool $v, string $why): void { if (!$v) { fwrite(STDERR, "FAIL [$GLOBALS[env]]: $why\n"); exit(1); } }
$GLOBALS['env'] = $env;
session_id('t'); $_SESSION = ['csrf' => 'tok'];
$pdo = new PDO("sqlite:$tmp/$env.db", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$store = contentStore($pdo);
$dir = "$tmp/$env";
if ($env === 'production' && $round === '0') {
    $html = promoteSectionHtml($pdo, $dir, 'staging', true);
    ok(str_contains($html, 'Collegamento:</strong> non attivo') && str_contains($html, 'name="promote_key"') && !str_contains($html, 'name="otp"'), 'www: campo per la chiave, nessuna conferma con codice');
    ok(str_contains(promoteSectionHtml($pdo, $dir, 'staging', true, 'options'), 'name="promote_key"') && !str_contains($ops = promoteSectionHtml($pdo, $dir, 'staging', true, 'operations'), 'name="promote_key"') && str_contains($ops, 'Da staging'), 'www: chiave in Opzioni, arrivi in Operazioni');
    ok(!str_contains(promoteSectionHtml($pdo, $dir, 'promote', false), 'name="promote_key"'), 'l\'operativo non vede il campo della chiave');
    ok(str_contains(promoteAction($pdo, $dir, 'giulia', 'promote_link_save', false), 'Solo l\'Amministratore Tecnico'), 'l\'operativo non imposta il collegamento');
    $_POST = ['promote_key' => 'tpsk1_sbagliata'];
    ok(str_starts_with(promoteAction($pdo, $dir, 'antonio', 'promote_link_save', true), 'Chiave non valida') && TpsPromoteLink::load($dir) === null, 'chiave non valida rifiutata');
    echo "Pannello della migrazione, www: collegamento non attivo, chiave del tecnico — OK\n";
} elseif ($env === 'staging') {
    $html = promoteSectionHtml($pdo, $dir, 'staging', true);
    ok(str_contains($html, 'Collegamento con la produzione') && str_contains($html, 'Salva e genera la chiave') && str_contains($html, 'Nessun contenuto da pubblicare'), 'staging vuoto, collegamento da impostare');
    ok(!str_contains(promoteSectionHtml($pdo, $dir, 'promote', false), 'Collegamento con la produzione'), 'l\'operativo non vede il collegamento');
    $opt = promoteSectionHtml($pdo, $dir, 'staging', true, 'options'); $ops = promoteSectionHtml($pdo, $dir, 'staging', true, 'operations');
    ok(str_contains($opt, 'name="promote_url"') && !str_contains($opt, 'Pubblica su www') && str_contains($ops, 'Pubblica su www') && !str_contains($ops, 'name="promote_url"') && str_contains($ops, 'tab=opzioni'), 'Staging > Opzioni: solo il collegamento; Operazioni: solo la pubblicazione, con rimando alle opzioni');
    $_POST = ['promote_url' => 'https://www.esempio.it'];
    ok(str_contains(promoteAction($pdo, $dir, 'giulia', 'promote_link_save', false), 'Solo l\'Amministratore Tecnico'), 'l\'operativo non genera la chiave');
    $n = promoteAction($pdo, $dir, 'antonio', 'promote_link_save', true);
    $key = $_SESSION['promote_key_once'] ?? '';
    ok(str_contains($n, 'Nuova chiave generata') && TpsPromoteLink::valid($key), "chiave generata: $n");
    $html = promoteSectionHtml($pdo, $dir, 'staging', true);
    ok(str_contains($html, '<code>' . $key . '</code>') && !str_contains(promoteSectionHtml($pdo, $dir, 'staging', true), $key), 'chiave mostrata una sola volta');
    $n = promoteAction($pdo, $dir, 'antonio', 'promote_link_save', true);
    ok(str_contains($n, 'chiave invariata') && TpsPromoteLink::load($dir)['key'] === $key, 'indirizzo salvato di nuovo: stessa chiave');
    file_put_contents("$tmp/key.txt", $key);

    // www chiamato in processo: database e cartella di www, firma vera
    $wwwPdo = new PDO("sqlite:$tmp/production.db", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $wwwStore = contentStore($wwwPdo);
    mkdir("$tmp/www-media", 0755, true);
    $receiver = new TpsPromoteReceiver(new TpsPromotion($wwwPdo, $wwwStore, "$tmp/www-media", "$tmp/production"), $wwwStore, "$tmp/www-media", "$tmp/production", null, 'uPakk');
    $transport = function (string $op, array $payload) use ($receiver, $tmp): array {
        $link = TpsPromoteLink::load("$tmp/production");
        if (!$link) throw new RuntimeException('www: collegamento non attivo');
        $body = json_encode(['op' => $op] + $payload);
        $why = TpsPromoteLink::verify($link['key'], array_change_key_case(TpsPromoteLink::headers((string)file_get_contents("$tmp/key.txt"), $body)), $body, "$tmp/production/content/promote-nonces");
        if ($why !== null) throw new RuntimeException("www: $why");
        return $receiver->handle(json_decode($body, true));
    };
    ok(str_contains(promoteAction($pdo, $dir, 'antonio', 'promote_link_test', true, $transport), 'collegamento non attivo'), 'prova prima di incollare la chiave su www: errore chiaro');
    // la chiave viene incollata su www (processo di www, secondo giro), qui la si attiva direttamente per proseguire
    TpsPromoteLink::save("$tmp/production", ['key' => $key, 'created_at' => gmdate('Y-m-d H:i:s')]);
    $n = promoteAction($pdo, $dir, 'antonio', 'promote_link_test', true, $transport);
    ok(str_contains($n, 'Collegamento riuscito: www risponde (uPakk'), 'prova del collegamento');

    $store->save('blog', 'prova', ['title' => 'Prova <b>', 'description' => 'Descrizione della prova abbastanza lunga.', 'published' => '2026-12-04', 'author' => 'Redazione', 'draft' => false], 'Testo.', 'marco');
    $html = promoteSectionHtml($pdo, $dir, 'promote', false);
    ok(str_contains($html, 'name="keys[]" value="blog/prova"') && str_contains($html, 'Prova &lt;b&gt;') && str_contains($html, 'Pubblica tutti su www (1)') && str_contains($html, 'name="force"'), 'proposta con escape, sovrascrivi');
    $_POST = ['all' => '1'];
    $n = promoteAction($pdo, $dir, 'marco', 'promote_push', false, $transport);
    ok(str_starts_with($n, 'Su www: 1 contenuti') && $wwwStore->get('blog', 'prova')['updated_by'] === 'staging.marco', "pubblicato con un clic dall'operativo: $n");
    ok(str_contains(promoteSectionHtml($pdo, $dir, 'promote', false), 'Nessun contenuto da pubblicare'), 'staging allineato');
    $_POST = [];
    ok(str_contains(promoteAction($pdo, $dir, 'marco', 'promote_push', false, $transport), 'nessun contenuto scelto'), 'niente scelto: nessuna richiesta');
    ok(in_array('content_promote_push:success', $GLOBALS['audit'], true) && in_array('content_promote_push:failure', $GLOBALS['audit'], true), 'registro di sicurezza');
    TpsPromoteLink::remove($dir);
    ok(str_contains(promoteAction($pdo, $dir, 'marco', 'promote_push', false, $transport), 'collegamento con www non impostato'), 'senza collegamento: errore chiaro');
    echo "Pannello della migrazione, staging: chiave generata una volta, prova, pubblicazione con un clic — OK\n";
} else {
    $html = promoteSectionHtml($pdo, $dir, 'staging', true);
    ok(str_contains($html, 'Collegamento:</strong> attivo') && str_contains($html, 'Togli il collegamento') && str_contains($html, 'staging.marco · 1 contenuti') && str_contains($html, 'Prova &lt;b&gt;'), 'www: collegamento attivo, registro degli arrivi');
    $_POST = ['promote_key' => (string)file_get_contents("$tmp/key.txt")];
    ok(str_starts_with(promoteAction($pdo, $dir, 'antonio', 'promote_link_save', true), 'Collegamento attivo'), 'chiave incollata');
    ok(str_starts_with(promoteAction($pdo, $dir, 'antonio', 'promote_link_remove', true), 'Collegamento tolto') && TpsPromoteLink::load($dir) === null, 'collegamento tolto');
    echo "Pannello della migrazione, www: arrivi dallo staging, chiave incollata e tolta — OK\n";
}
