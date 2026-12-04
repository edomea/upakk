<?php
declare(strict_types=1);
// Archivio dei contenuti del Core (era il TPS Content Editor) (eseguiti in CI da scripts/test-php.sh, database SQLite in memoria; MySQL in tests/content-editor-mysql.php).
// Usa gli schemi reali del progetto (backend/content-schemas) e l'export reale dei Markdown (scripts/content-export-md.mjs, Node).
require_once __DIR__ . '/../backend/content/content-schema.php';
require_once __DIR__ . '/../backend/content/content-store.php';
require __DIR__ . '/../backend/content/content-core.php';
set_error_handler(static function (int $no, string $msg, string $file, int $line): never { throw new ErrorException($msg, 0, $no, $file, $line); });
function ok(bool $v, string $why): void { if (!$v) throw new RuntimeException('FAIL: ' . $why); }
function invalid(callable $f, string $why, string $contains = ''): void {
    try { $f(); } catch (TpsContentInvalid $e) { if ($contains === '' || str_contains($e->getMessage(), $contains)) return; throw new RuntimeException("FAIL: $why (motivo diverso: {$e->getMessage()})"); }
    catch (InvalidArgumentException) { if ($contains === '') return; }
    throw new RuntimeException('FAIL (accettato): ' . $why);
}
$root = dirname(__DIR__);
$schemas = $root . '/backend/content-schemas';
$types = json_decode((string)file_get_contents($schemas . '/types.json'), true)['types'];

// Export dei Markdown di oggi, prodotto dallo script Node (lo stesso che userà il trasferimento).
$tmp = sys_get_temp_dir() . '/tps-ce-' . bin2hex(random_bytes(4)) . '.json';
exec('cd ' . escapeshellarg($root) . ' && node scripts/content-export-md.mjs --out ' . escapeshellarg($tmp) . ' 2>&1', $out, $rc);
ok($rc === 0 && is_file($tmp), 'export dai Markdown (serve Node e npm install): ' . implode(' ', $out));
$md = json_decode((string)file_get_contents($tmp), true, 64, JSON_THROW_ON_ERROR);
unlink($tmp);

$now = strtotime('2026-12-03 10:00:00 UTC');
$clock = function () use (&$now) { return $now; };
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('PRAGMA foreign_keys = ON');
$table = static fn(string $n): string => 'twc_p_tps_content_editor_' . $n;
TpsContentStore::migrate1($pdo, $table);
TpsContentStore::migrate1($pdo, $table); // idempotente
TpsContentStore::migrate2($pdo, $table);
TpsContentStore::migrate2($pdo, $table); // idempotente
TpsContentStore::migrate3($pdo, $table); TpsContentStore::migrate4($pdo, $table);
TpsContentStore::migrate3($pdo, $table); TpsContentStore::migrate4($pdo, $table);
$s = new TpsContentStore($pdo, $table, $schemas, $types, $clock);
$cfg = json_decode((string)file_get_contents($schemas . '/types.json'), true);
$s->setLanguages($cfg['languages']['source'], $cfg['languages']['targets']);
ok($s->languages() === ['source' => 'it', 'targets' => ['en', 'pl']], 'lingue del progetto: it → en, pl');

// 1. schemi: ricetta reale valida, errori riconosciuti
$fileja = null; foreach ($md['collections']['ricette'] as $e) if ($e['id'] === 'fileja-alla-nduja') $fileja = $e;
ok($fileja !== null && $s->schema('ricette')->validate($fileja['data']) === [], 'ricetta reale valida');
$bad = $fileja['data']; unset($bad['passi']); $bad['tipo'] = 'antipasto'; $bad['extra'] = 1; $bad['persone'] = 40; $bad['published'] = '2026-02-30';
$err = implode('|', $s->schema('ricette')->validate($bad));
foreach (['passi: obbligatorio', 'tipo: valore non tra', 'extra: campo non previsto', 'persone: massimo 12', 'published: valore non ammesso'] as $w) ok(str_contains($err, $w), "errore riconosciuto: $w ($err)");
$bad = $fileja['data']; $bad['title'] = str_repeat('a', 69) . '🙂'; // 71 unità UTF-16 (Zod) ma 70 caratteri
ok($s->schema('ricette')->validate($bad) !== [], 'lunghezza contata come Zod (UTF-16)');
$bad = $fileja['data']; $bad['ingredienti'] = [['nome' => 'Sale', 'qta' => '1']];
ok(str_contains(implode('|', $s->schema('ricette')->validate($bad)), 'almeno 2 elementi'), 'minItems');
$bad = $fileja['data']; $bad['ingredienti'][1] = ['nome' => 'Sale'];
ok(in_array('ingredienti[1].qta: obbligatorio', $s->schema('ricette')->validate($bad), true), 'percorso degli errori negli elenchi');
ok(TpsContentStore::bodyErrors("Testo **forte** e [link](https://upakk.com)") === [], 'Markdown ammesso');
foreach (['<script>x</script>', 'a <b>b</b>', '<!-- c -->', '[x](javascript:alert(1))', "a\x01b"] as $b) ok(TpsContentStore::bodyErrors($b) !== [], 'corpo rifiutato: ' . $b);
try { TpsContentSchema::fromArray('x', ['type' => 'object', 'properties' => ['a' => ['type' => 'string', 'oneOf' => []]]]); ok(false, 'parola chiave sconosciuta'); } catch (RuntimeException $e) { ok(str_contains($e->getMessage(), 'oneOf'), 'schema non supportato rifiutato'); }

// 2. import di tutti i contenuti di oggi (anteprima prima, nessuna scrittura)
$expected0 = array_sum(array_map('count', $md['collections']));
ok($s->importPreview($md) === ['nuovi' => $expected0, 'modificati' => 0, 'invariati' => 0], 'anteprima dell\'import su database vuoto');
ok((int)$pdo->query('SELECT COUNT(*) FROM ' . $table('content'))->fetchColumn() === 0, 'anteprima senza scritture');
$r = $s->import($md);
$expected = array_sum(array_map('count', $md['collections']));
ok($r['errors'] === [] && $r['created'] === $expected && $r['updated'] === 0, 'import completo: ' . json_encode($r));
ok($s->get('blog', 'come-arriva-il-pacco')['status'] === 'draft' && $s->get('ricette', 'fileja-alla-nduja')['status'] === 'published', 'stato dal campo draft');
ok($s->get('dispensa', 'nduja')['status'] === 'published', 'tipo senza draft: pubblicato');

ok($s->importPreview($md) === ['nuovi' => 0, 'modificati' => 0, 'invariati' => $expected0], 'anteprima dopo l\'import: tutto allineato');

// 2b. multilingua: le traduzioni di oggi restano tutte "aggiornate"; ogni lingua attiva è coperta o segnalata
$st = $s->translationStatus();
$by = []; foreach ($st as $x) $by[$x['state']] = ($by[$x['state']] ?? 0) + 1;
$enpl = count(array_filter($md['collections']['translations'], fn($t) => in_array($t['data']['lang'], ['en', 'pl'], true)));
ok(($by['aggiornata'] ?? 0) === $enpl && !isset($by['da aggiornare']), 'traduzioni EN/PL importate tutte aggiornate: ' . json_encode($by));
ok(count($st) === 2 * (count($md['collections']['ricette']) + count($md['collections']['dispensa']) + count($md['collections']['calabria']) + count($md['collections']['blog'])), 'copertura per contenuto e lingua attiva');
ok(count(array_filter($st, fn($x) => $x['type'] === 'calabria' && $x['state'] === 'mancante')) === 2 * count($md['collections']['calabria']), 'articoli Calabria: traduzioni mancanti segnalate');
ok(in_array('blog/es/come-arriva-il-pacco', array_column($s->export()['collections']['translations'], 'id'), true), 'traduzioni in lingue non attive (es, fr) conservate');
$tr = fn(string $slug, string $l) => array_values(array_filter($s->translationStatus('ricette'), fn($x) => $x['slug'] === $slug && $x['lang'] === $l))[0]['state'];
ok($tr('fileja-alla-nduja', 'en') === 'aggiornata', 'traduzione EN aggiornata');

// 3. idempotenza: reimport senza modifiche e senza revisioni nuove
$revs = (int)$pdo->query('SELECT COUNT(*) FROM ' . $table('revisions'))->fetchColumn();
$r = $s->import($md);
ok($r['unchanged'] === $expected && $r['created'] + $r['updated'] === 0, 'reimport idempotente');
ok((int)$pdo->query('SELECT COUNT(*) FROM ' . $table('revisions'))->fetchColumn() === $revs, 'nessuna revisione in più');

// 4. export dal database = export dai Markdown (stesso checksum calcolato in Node e in PHP: nessuna perdita)
$x = $s->export();
ok($x['checksum'] === $md['checksum'], 'checksum PHP = checksum Node');
ok(TpsContentStore::canonical($x['collections']) === TpsContentStore::canonical($md['collections']), 'contenuti identici dopo il passaggio nel database');
TpsContentStore::checkExport($x);
$t = $md; $t['collections']['ricette'][0]['data']['title'] .= '!';
try { TpsContentStore::checkExport($t); ok(false, 'checksum alterato'); } catch (InvalidArgumentException) {}
try { $s->import($t); ok(false, 'import con checksum alterato'); } catch (InvalidArgumentException) {}

// 5. import con un contenuto non valido: nessuna scrittura
$t = $md; $t['collections']['ricette'][0]['data']['persone'] = 99; $t['collections']['ricette'][1]['data']['title'] = 'Nuovo titolo';
$t['checksum'] = hash('sha256', TpsContentStore::canonical($t['collections']));
$r = $s->import($t);
ok(count($r['errors']) === 1 && str_contains($r['errors'][0], 'persone') && $r['updated'] === 0, 'import bloccato da un contenuto non valido');
ok($s->get('ricette', $t['collections']['ricette'][1]['id'])['data']['title'] !== 'Nuovo titolo', 'nessuna modifica parziale');
$t = $md; $t['collections']['translations'][] = ['id' => 'ricette/en/inesistente', 'data' => ['kind' => 'ricette', 'lang' => 'en', 'source' => 'inesistente', 'source_hash' => str_repeat('a', 64), 'title' => 'x'], 'body' => ''];
$t['checksum'] = hash('sha256', TpsContentStore::canonical($t['collections']));
ok(str_contains(implode('|', $s->import($t)['errors']), 'origine assente'), 'traduzione senza contenuto di origine rifiutata');

// 6. modifica, revisioni, SEO Autopilot, rollback
$orig = $s->get('ricette', 'fileja-alla-nduja');
$d = $orig['data']; $d['persone'] = 6;
ok($s->save('ricette', 'fileja-alla-nduja', $d, $orig['body'] . "\n\nUna variante.", 'antonio') === 'updated', 'modifica');
ok($s->save('ricette', 'fileja-alla-nduja', $d, $orig['body'] . "\n\nUna variante.", 'antonio') === 'unchanged', 'salvataggio identico ignorato');
ok($s->saveSeo('ricette', 'fileja-alla-nduja', ['description' => 'Fileja con \'nduja di Spilinga: ricetta vibonese con pasta secca e conserve, pronta in mezz\'ora.'], 'autopilot') === 'updated', 'SEO Autopilot');
invalid(fn() => $s->saveSeo('ricette', 'fileja-alla-nduja', ['persone' => 2], 'autopilot'), 'autopilot fuori dai campi SEO', 'non è un campo SEO');
invalid(fn() => $s->saveSeo('ricette', 'fileja-alla-nduja', ['title' => str_repeat('x', 71)], 'autopilot'), 'SEO validata dallo schema', 'al massimo 70');
$h = $s->history('ricette', 'fileja-alla-nduja');
ok(array_column($h, 'author') === ['autopilot', 'antonio', 'import'] && array_column($h, 'action') === ['seo', 'save', 'import'], 'storico firmato: ' . json_encode(array_column($h, 'author')));
$c = $s->get('ricette', 'fileja-alla-nduja');
ok($c['data']['persone'] === 6 && $c['revision'] === 3 && $c['updated_by'] === 'autopilot', 'stato corrente');
ok($tr('fileja-alla-nduja', 'en') === 'da aggiornare' && $tr('fileja-alla-nduja', 'pl') === 'da aggiornare', 'originale modificato: traduzioni da aggiornare');
ok($s->rollback('ricette', 'fileja-alla-nduja', 1, 'antonio') === 'updated' && $s->get('ricette', 'fileja-alla-nduja')['hash'] === $orig['hash'], 'rollback alla revisione 1');
ok($tr('fileja-alla-nduja', 'en') === 'aggiornata', 'dopo il rollback le traduzioni tornano aggiornate');

ok($s->saveSeo('ricette', 'fileja-alla-nduja', ['title' => 'Fileja with \'nduja from Monte Poro'], 'autopilot', 'en') === 'updated', 'SEO della traduzione');
ok($s->rollback('ricette', 'fileja-alla-nduja', 1, 'antonio', 'en') === 'updated', 'rollback della traduzione');
ok($s->export()['checksum'] === $md['checksum'], 'dopo i rollback l\'export torna identico');
// nuova traduzione (futura): si scrive con l'impronta corrente dell'originale ed è subito "aggiornata"
$cal = $s->get('calabria', 'emigrazione-calabrese');
ok($s->saveTranslation('calabria', 'emigrazione-calabrese', 'en', ['kind' => 'calabria', 'lang' => 'en', 'source' => 'emigrazione-calabrese', 'source_hash' => $s->sourceHash('calabria', 'emigrazione-calabrese'),
    'machine' => true, 'reviewed' => false, 'title' => 'Calabrian emigration', 'description' => 'Why so many Calabrians left, where they went and what ties them to home.'], 'Text.', 'claude') === 'created', 'traduzione nuova di un articolo Calabria');
ok(array_values(array_filter($s->translationStatus('calabria'), fn($x) => $x['slug'] === 'emigrazione-calabrese' && $x['lang'] === 'en'))[0]['state'] === 'aggiornata', 'traduzione nuova aggiornata');

// 7. articolo nuovo scritto da Claude, programmato: fuori dall'export finché non scade, poi pubblicato dal cron
$art = ['title' => 'La Varia di Palmi', 'description' => 'La festa della Varia di Palmi: storia, percorso e significato della macchina votiva portata a spalla.', 'sezione' => 'tradizioni',
    'published' => '2026-12-09', 'foto' => 'ciro-krimisa-punta-alice', 'draft' => true, 'correlate' => ['tradizioni-calabresi']];
invalid(fn() => $s->save('calabria', 'la-varia-di-palmi', $art, 'Testo', 'claude', 'scheduled', '2026-12-31'), 'data di programmazione senza ora');
$before = $s->export()['checksum'];
ok($s->save('calabria', 'la-varia-di-palmi', $art, "## Una festa a spalla\n\nTesto dell'articolo.", 'claude', 'scheduled', '2026-12-09 07:00') === 'created', 'articolo programmato da Claude');
ok($s->export()['checksum'] === $before, 'programmato non esportato');
ok($s->publishDue() === [], 'non ancora scaduto');
$now = strtotime('2026-12-09 07:05 UTC');
ok($s->publishDue() === ['calabria/la-varia-di-palmi'], 'pubblicato alla scadenza');
$c = $s->get('calabria', 'la-varia-di-palmi');
ok($c['status'] === 'published' && $c['data']['draft'] === false && $c['publish_at'] === null, 'pubblicato con draft=false');
ok($c['source_hash'] === TpsContentStore::sourceFingerprint($art, "## Una festa a spalla\n\nTesto dell'articolo."), 'la pubblicazione non cambia l\'impronta per le traduzioni');
ok(in_array('la-varia-di-palmi', array_column($s->export()['collections']['calabria'], 'id'), true), 'ora nell\'export');
invalid(fn() => $s->save('calabria', 'Varia Palmi', $art, '', 'claude'), 'slug non valido', 'slug');
invalid(fn() => $s->save('campagne', 'x', [], '', 'claude'), 'tipo non gestito (campagne restano Markdown)');

// 8. cambio di slug di un contenuto pubblicato: redirect 301, traduzioni collegate, catene risolte
try { $s->rename('ricette', 'pasta-e-fagioli', 'pasta-e-fasoli', 'antonio'); ok(false, 'cambio di indirizzo sospeso finché il sito non applica i redirect'); } catch (TpsContentInvalid $e) { ok(str_contains($e->getMessage(), 'pubblicazione dal Core'), 'cambio di indirizzo sospeso'); }
TpsContentStore::$redirectsApplied = true; // logica del redirect, pronta per la fase 2
$s->rename('ricette', 'pasta-e-fagioli', 'pasta-e-fasoli', 'antonio');
$s->rename('ricette', 'pasta-e-fasoli', 'pasta-e-fagioli-calabrese', 'antonio');
ok($s->redirects() === [['type' => 'ricette', 'lang' => '', 'from' => 'pasta-e-fagioli', 'to' => 'pasta-e-fagioli-calabrese'], ['type' => 'ricette', 'lang' => '', 'from' => 'pasta-e-fasoli', 'to' => 'pasta-e-fagioli-calabrese']], 'redirect a catena risolti');
$ids = array_column($s->export()['collections']['translations'], 'id');
ok(in_array('ricette/en/pasta-e-fagioli-calabrese', $ids, true) && !in_array('ricette/en/pasta-e-fagioli', $ids, true), 'traduzioni seguono lo slug');
TpsContentStore::checkExport($s->export());
$s->rename('ricette', 'pasta-e-fagioli-calabrese', 'pasta-e-fagioli', 'antonio');
ok($s->redirects() === [['type' => 'ricette', 'lang' => '', 'from' => 'pasta-e-fagioli-calabrese', 'to' => 'pasta-e-fagioli'], ['type' => 'ricette', 'lang' => '', 'from' => 'pasta-e-fasoli', 'to' => 'pasta-e-fagioli']], 'ritorno allo slug originale: nessun redirect su se stesso');

// 9. archivio SEO per la dashboard: osservazioni di SEO Autopilot per pagina
$s->recordSeo('ricette', 'fileja-alla-nduja', 'it', 'ranking', 'openseo', '2026-12-08', ['query' => 'fileja alla nduja', 'position' => 7.4, 'engine' => 'google', 'country' => 'it'], 'autopilot');
$s->recordSeo('ricette', 'fileja-alla-nduja', 'it', 'change', 'autopilot', '2026-12-08', ['field' => 'description', 'before' => 'a', 'after' => 'b', 'revision' => 3], 'autopilot', 'descrizione più vicina alla query');
$s->recordSeo('calabria', 'la-varia-di-palmi', 'en', 'traffic', 'search-console', '2026-12-09', ['clicks' => 4, 'impressions' => 120, 'ctr' => 0.033], 'autopilot');
invalid(fn() => $s->recordSeo('ricette', 'fileja-alla-nduja', 'it', 'ranking', 'openseo', '2026-12-08', ['password' => 'x'], 'autopilot'), 'metrica non ammessa', 'metrica');
invalid(fn() => $s->recordSeo('ricette', 'fileja-alla-nduja', 'it', 'ranking', 'openseo', '2026-13-01', [], 'autopilot'), 'data non valida');
$rep = $s->seoReport('ricette', 'fileja-alla-nduja');
ok(count($rep) === 2 && $rep[0]['metrics']['position'] === 7.4 && $rep[1]['kind'] === 'change' && $rep[1]['by'] === 'autopilot', 'archivio SEO per pagina');
ok(count($s->seoReport()) === 3 && count($s->seoReport(since: '2026-12-09')) === 1, 'archivio SEO completo e per periodo');

// 10. forma canonica: stessa di JavaScript per numeri, unicode, ordine delle chiavi
ok(TpsContentStore::canonical(['b' => 1.0, 'a' => [0.5, 'è/😀', true, null], 'B' => "a\u{2028}"]) === '{"B":"a' . "\u{2028}" . '","a":[0.5,"è/😀",true,null],"b":1}', 'canonica come JSON.stringify');

// 11. pagine scritte dal Core (fase 2): interruttore per tipo e ambiente, cambio di indirizzo solo dove il redirect è applicato
ok(TpsPagePublisher::enabledTypes(['staging' => ['pages', 'blog', 'ricette'], 'production' => []], 'staging') === ['pages', 'blog'], 'staging: solo i tipi che il Core sa disegnare');
ok(TpsPagePublisher::enabledTypes(['staging' => ['pages']], 'production') === [] && TpsPagePublisher::enabledTypes([], 'staging') === [], 'produzione spenta se non indicata');
ok(contentConfig()['core_pages'] === [] || is_array(contentConfig()['core_pages']), 'configurazione core_pages letta');
TpsContentStore::$redirectsApplied = false; TpsContentStore::$renameTypes = ['blog'];
ok(TpsContentStore::renameAvailable('blog') && !TpsContentStore::renameAvailable('ricette') && !TpsContentStore::renameAvailable(), 'cambio di indirizzo solo per i tipi del Core');
TpsContentStore::$renameTypes = [];

echo "Contenuti del Core, archivio: OK\n";
