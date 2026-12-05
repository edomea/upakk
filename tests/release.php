<?php
declare(strict_types=1);
// Pubblicazione in produzione dal pannello (backend/release/): token cifrato, controllo preliminare (staging collaudato
// = ultimo commit del branch, produzione installata o no), avvio del workflow con commit e richiesta, una sola alla volta,
// stato dal workflow e dai job (anche dei workflow chiamati), storico, errori chiari. GitHub e produzione simulati.
require __DIR__ . '/../backend/site-config.php';
require __DIR__ . '/../backend/release/release-core.php';
set_error_handler(static function (int $no, string $msg, string $file, int $line): never { throw new ErrorException($msg, 0, $no, $file, $line); });
function ok(bool $v, string $why): void { if (!$v) throw new RuntimeException('FAIL: ' . $why); }
function fails(callable $f, string $why, string $contains): void {
    try { $f(); } catch (Throwable $e) { if (str_contains($e->getMessage(), $contains)) return; throw new RuntimeException("FAIL: $why (motivo diverso: {$e->getMessage()})"); }
    throw new RuntimeException('FAIL (accettato): ' . $why);
}
$tmp = realpath(sys_get_temp_dir()) . '/tps-release-' . bin2hex(random_bytes(4));
mkdir("$tmp/private", 0700, true); mkdir("$tmp/site", 0755, true);
file_put_contents("$tmp/private/app.key", base64_encode(random_bytes(32))); chmod("$tmp/private/app.key", 0600);
$A = str_repeat('a', 40); $B = str_repeat('b', 40); $C = str_repeat('c', 40);
$site = ['environments' => ['staging' => ['host' => 'staging.esempio.it'], 'production' => ['host' => 'www.esempio.it']], 'release' => ['repository' => 'esempio/sito', 'branch' => 'main', 'workflow' => 'tps-release.yml']];
$now = 1_800_000_000;
$prod = $A; $head = $B; $calls = []; $run = null; $jobs = [];
$http = function (string $m, string $path, ?array $body) use (&$calls, &$head, &$run, &$jobs): array {
    $calls[] = [$m, $path, $body];
    if ($path === '/repos/esempio/sito/commits/main') return [200, ['sha' => $head]];
    if (str_starts_with($path, '/repos/esempio/sito/compare/')) return [200, ['commits' => [['sha' => str_repeat('1', 40), 'commit' => ['message' => "Ricerca precisa\n\ncorpo"]], ['sha' => str_repeat('2', 40), 'commit' => ['message' => 'Merge pull request #1']]]]];
    if (str_ends_with($path, '/dispatches')) return [204, []];
    if (str_contains($path, '/runs?event=')) return [200, ['workflow_runs' => $run ? [$run] : []]];
    if (preg_match('~/actions/runs/\d+/jobs~', $path)) return [200, ['jobs' => $jobs]];
    if (preg_match('~/actions/runs/\d+$~', $path)) return [200, $run];
    return [404, ['message' => 'Not Found']];
};
$fetch = function (string $url) use (&$prod): string { return $prod ?? ''; };
$r = new TpsRelease($site, "$tmp/private", "$tmp/site", $http, $fetch, function () use (&$now) { return $now; });
try {
    // configurazione e token
    ok($r->config() === ['repository' => 'esempio/sito', 'branch' => 'main', 'workflow' => 'tps-release.yml'] && $r->productionUrl() === 'https://www.esempio.it', 'configurazione da site.php');
    fails(fn() => (new TpsRelease(['environments' => []], "$tmp/private", "$tmp/site"))->config(), 'senza configurazione', 'configurazione della pubblicazione mancante');
    ok($r->state()['status'] === 'configure' && in_array('token GitHub non impostato', $r->preflight()['problems'], true), 'senza token: da configurare');
    fails(fn() => $r->saveToken('ghp_corto'), 'token non valido', 'token GitHub non valido');
    $tok = 'github_pat_' . str_repeat('X', 70);
    $r->saveToken($tok);
    ok($r->hasToken() && !str_contains((string)file_get_contents("$tmp/private/release/github-token.enc"), 'XXXX') && (fileperms("$tmp/private/release/github-token.enc") & 0777) === 0600, 'token cifrato, file privato');

    // controllo preliminare
    ok(str_contains(implode(';', $r->preflight()['problems']), 'versione dello staging non leggibile'), 'staging senza version.txt');
    file_put_contents("$tmp/site/version.txt", $A . "\n");
    ok(str_contains(implode(';', $r->preflight()['problems']), 'non gira sull\'ultimo commit'), 'staging indietro rispetto al branch');
    file_put_contents("$tmp/site/version.txt", $B);
    $p = $r->preflight();
    ok($p['problems'] === [] && $p['mode'] === 'update' && $p['candidate'] === $B && $p['production'] === $A, 'aggiornamento possibile');
    ok($p['changes'] === [['sha' => '1111111', 'message' => 'Ricerca precisa']], 'elenco delle modifiche senza i merge');
    $prod = $B;
    ok(str_contains(implode(';', $r->preflight()['problems']), 'ha già questa versione'), 'produzione già aggiornata');
    $prod = null;
    ok($r->preflight()['mode'] === 'install' && $r->preflight()['problems'] === [], 'produzione assente: prima installazione');
    $prod = $A;

    // avvio
    fails(fn() => $r->start($C, 'antonio'), 'commit diverso da quello controllato', 'versione dello staging è cambiata');
    $calls = [];
    $s = $r->start($B, 'antonio');
    $d = array_values(array_filter($calls, fn($c) => str_ends_with($c[1], '/dispatches')))[0];
    ok($d[1] === '/repos/esempio/sito/actions/workflows/tps-release.yml/dispatches' && $d[2]['ref'] === 'main' && $d[2]['inputs']['mode'] === 'update' && $d[2]['inputs']['sha'] === $B
        && preg_match('/^\d{14}-[a-f0-9]{8}$/D', $d[2]['inputs']['request']) === 1, 'workflow avviato con commit e richiesta');
    ok($s['status'] === 'authorized' && $r->busy() && str_contains(implode(';', $r->preflight()['problems']), 'già in corso'), 'una pubblicazione alla volta');

    // stato dal workflow
    ok($r->refresh()['run_id'] === null, 'workflow non ancora visibile');
    $run = ['id' => 77, 'html_url' => 'https://github.com/esempio/sito/actions/runs/77', 'display_title' => "TPS release update $B [{$s['request']}]", 'status' => 'in_progress', 'conclusion' => null];
    $jobs = [['name' => 'Controllo', 'status' => 'completed', 'conclusion' => 'success'], ['name' => 'Pubblicazione / contenuti', 'status' => 'in_progress']];
    $x = $r->refresh();
    ok($x['run_id'] === 77 && $x['status'] === 'building' && $x['step'] === 'Pubblicazione / contenuti' && str_contains($x['run_url'], '/runs/77'), 'in compilazione (job del workflow chiamato)');
    $jobs[1] = ['name' => 'Pubblicazione / contenuti', 'status' => 'completed', 'conclusion' => 'success']; $jobs[] = ['name' => 'Pubblicazione / cpanel', 'status' => 'in_progress'];
    ok($r->refresh()['status'] === 'deploying', 'in pubblicazione');
    $jobs[] = ['name' => 'Verifica', 'status' => 'in_progress'];
    ok($r->refresh()['status'] === 'verifying', 'in verifica');
    $run['status'] = 'completed'; $run['conclusion'] = 'success';
    $x = $r->refresh();
    ok($x['status'] === 'done' && $x['error'] === null && !$r->busy() && $r->history()[0]['status'] === 'done' && $r->history()[0]['sha'] === $B, 'pubblicato, nello storico');

    // errore e ripristino
    $now += 60; $head = $C; file_put_contents("$tmp/site/version.txt", $C); $prod = $B;
    $s = $r->start($C, 'antonio');
    $run = ['id' => 78, 'html_url' => 'u', 'display_title' => "TPS release update $C [{$s['request']}]", 'status' => 'completed', 'conclusion' => 'failure'];
    $jobs = [['name' => 'Controllo', 'status' => 'completed', 'conclusion' => 'success'], ['name' => 'Pubblicazione / cpanel', 'status' => 'completed', 'conclusion' => 'failure']];
    $x = $r->refresh();
    ok($x['status'] === 'error' && $x['error'] === 'non riuscito: Pubblicazione / cpanel', 'errore con il job fallito');
    ok(TpsRelease::statusFrom(['status' => 'completed', 'conclusion' => 'failure'], [['name' => 'Ripristino', 'status' => 'completed', 'conclusion' => 'success']]) === 'restored', 'ripristinato');

    // workflow mai partito
    $now += 60; $head = str_repeat('d', 40); file_put_contents("$tmp/site/version.txt", $head); $run = null;
    $r->start($head, 'antonio');
    $now += 1000;
    ok($r->refresh()['status'] === 'error' && str_contains((string)$r->state()['error'], '15 minuti'), 'workflow mai partito: errore dopo 15 minuti');

    // GitHub rifiuta
    $now += 60; $head = str_repeat('e', 40); file_put_contents("$tmp/site/version.txt", $head);
    $r2 = new TpsRelease($site, "$tmp/private", "$tmp/site", function (string $m, string $p, ?array $b) use ($http) { return str_ends_with($p, '/dispatches') ? [422, ['message' => 'Workflow does not have workflow_dispatch trigger']] : $http($m, $p, $b); }, $fetch, function () use (&$now) { return $now; });
    fails(fn() => $r2->start($head, 'antonio'), 'avvio rifiutato da GitHub', 'errore 422');
    ok($r2->state()['status'] === 'error' && !$r2->busy(), 'avvio rifiutato: niente blocco');
    // prima installazione: solo impronte del token di attivazione e della chiave del collegamento
    $now += 4 * 3600; $head = str_repeat('f', 40); file_put_contents("$tmp/site/version.txt", $head); $prod = null; $run = null;
    fails(fn() => $r->start($head, 'antonio'), 'installazione senza impronte', 'impronta "attivazione" mancante');
    fails(fn() => $r->start($head, 'antonio', ['attivazione' => str_repeat('1', 64), 'collegamento' => 'segreto-in-chiaro']), 'chiave in chiaro rifiutata', 'impronta "collegamento" mancante');
    $calls = [];
    $s = $r->start($head, 'antonio', ['attivazione' => str_repeat('1', 64), 'collegamento' => str_repeat('2', 64), 'altro' => 'x']);
    $d = array_values(array_filter($calls, fn($c) => str_ends_with($c[1], '/dispatches')))[0];
    ok($s['mode'] === 'install' && $d[2]['inputs']['mode'] === 'install' && $d[2]['inputs']['attivazione'] === str_repeat('1', 64) && $d[2]['inputs']['collegamento'] === str_repeat('2', 64) && !isset($d[2]['inputs']['altro']), 'installazione avviata con le sole impronte');
    ok(TpsRelease::statusFrom(['status' => 'in_progress'], [['name' => 'Installazione / Compilazione', 'status' => 'in_progress']]) === 'building'
        && TpsRelease::statusFrom(['status' => 'in_progress'], [['name' => 'Installazione / Installazione', 'status' => 'in_progress']]) === 'deploying'
        && TpsRelease::statusFrom(['status' => 'in_progress'], [['name' => 'Installazione / Verifica', 'status' => 'in_progress']]) === 'verifying', 'fasi dell\'installazione dai job del workflow chiamato');
    $r->removeToken();
    ok(!$r->hasToken(), 'token tolto');
    echo "Pubblicazione in produzione dal pannello: token, controllo preliminare, avvio, una alla volta, stato dal workflow, storico, errori, prima installazione con impronte — OK\n";
} finally { exec('rm -rf ' . escapeshellarg($tmp)); }
