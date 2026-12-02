<?php
declare(strict_types=1);
// TPS Plugin Runtime v1: scoperta, compatibilità, attivazione, capacità, integrità, quarantena (anche errore fatale),
// migrazioni, sezioni/azioni/servizi, cron, azioni riservate del Core, plugin installati dal pannello.
require __DIR__ . '/../backend/plugin-runtime.php';
function ok(bool $v, string $why): void { if (!$v) throw new RuntimeException('FAIL: ' . $why); }
function tmpdir(string $p): string { $d = sys_get_temp_dir() . '/' . $p . bin2hex(random_bytes(4)); mkdir($d, 0700, true); return realpath($d); }
function rmtree(string $d): void { if (!is_dir($d)) return; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname()); rmdir($d); }
function copytree(string $src, string $dst): void { mkdir($dst, 0700, true); foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $f) { $t = $dst . '/' . substr($f->getPathname(), strlen($src) + 1); $f->isDir() ? mkdir($t, 0700) : copy($f->getPathname(), $t); } }
function publish(string $dir): void { file_put_contents($dir . '/.twc-files.json', json_encode(['files' => TwcRuntime::hashTree($dir)])); } // come fa il workflow

$priv = tmpdir('tps-rt-priv-');
$core = tmpdir('tps-rt-core-');
foreach (['tps-hello', 'tps-crash', 'tps-greedy'] as $p) { copytree(__DIR__ . '/fixtures/plugins/' . $p, $core . '/' . $p); publish($core . '/' . $p); }
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$rt = fn(string $v = '0.1.0') => new TwcRuntime($priv, $core, $pdo, $v, ['login', 'logout', 'plugin_activate']);

// 1. scoperta: tutto disattivo, nulla eseguito
$r = $rt();
$d = $r->discover();
ok(array_keys($d) === ['tps-crash', 'tps-greedy', 'tps-hello'] && $d['tps-hello']['status'] === 'disabled' && $d['tps-hello']['source'] === 'core', 'scoperta');
ok($r->boot() === [] && $r->sections === [] && $r->actions === [], 'nessun plugin attivo, nessun codice eseguito');

// 2. attivazione con migrazioni; sezione, azione, servizio
$r->activate('tps-hello');
ok($pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE name='twc_p_tps_hello_greetings'")->fetchColumn() == 1, 'migrazione eseguita all\'attivazione');
ok($r->state('tps-hello')['migrated'] === 1 && $r->state('tps-hello')['enabled'] === true, 'stato salvato');
ok((fileperms($priv . '/plugin-runtime.json') & 0777) === 0600, 'stato 0600');
$r = $rt(); $r->boot();
ok(isset($r->sections['p-tps-hello-saluti']) && isset($r->actions['hello_save']) && $r->actions['hello_save']['reauth'] === false, 'sezione e azione registrate');
ok(($r->services['hello.greeter'])()('Antonio') === 'Ciao Antonio', 'servizio');
ok($r->run('tps-hello', $r->actions['hello_save']['handler'], ['msg' => 'buongiorno']) === 'Saluto salvato.', 'azione');
ok(str_contains($r->run('tps-hello', $r->sections['p-tps-hello-saluti']['render']), 'Saluti salvati: 1'), 'sezione');

// 3. cron: eseguito una volta per intervallo
$res = $r->runCron(1_000_000);
ok($res['tps-hello:conta'] === 'ok' && is_file($priv . '/plugin-data/tps-hello/cron.txt'), 'cron eseguito');
ok($r->runCron(1_000_100)['tps-hello:conta'] === 'non scaduto' && $r->runCron(1_004_000)['tps-hello:conta'] === 'ok', 'intervallo orario');

// 4. integrità: file modificato dopo la pubblicazione → non caricato
file_put_contents($core . '/tps-hello/src/plugin.php', "\n// alterato", FILE_APPEND);
$r = $rt(); $probs = $r->boot();
ok(isset($probs['tps-hello']) && $r->plugins['tps-hello']['status'] === 'tampered' && !isset($r->actions['hello_save']), 'file alterato bloccato');
publish($core . '/tps-hello'); // nuova pubblicazione legittima
$r = $rt(); $r->boot(); ok(isset($r->actions['hello_save']), 'ripubblicato: di nuovo caricato');

// 5. nuova versione con migrazione in più → "aggiornamento richiesto" finché non si aggiorna
$src = file_get_contents($core . '/tps-hello/src/plugin.php');
file_put_contents($core . '/tps-hello/src/plugin.php', str_replace('$tps->section(', '$tps->migrate(2, static fn(PDO $db) => $db->exec("ALTER TABLE $t ADD COLUMN lang TEXT"));' . "\n    \$tps->section(", $src));
publish($core . '/tps-hello');
$r = $rt(); $r->boot();
ok($r->plugins['tps-hello']['status'] === 'needs_update' && !isset($r->actions['hello_save']), 'migrazione in sospeso: non caricato');
$r->update('tps-hello');
$r = $rt(); $r->boot(); ok(isset($r->actions['hello_save']) && $r->state('tps-hello')['migrated'] === 2, 'aggiornato');

// 6. eccezione all'attivazione o al caricamento → quarantena, gli altri plugin funzionano
$threw = false; try { $r->activate('tps-crash'); } catch (LogicException) { $threw = true; }
ok($threw && empty($r->state('tps-crash')['enabled']), 'attivazione fallita non attiva');
$state = json_decode(file_get_contents($priv . '/plugin-runtime.json'), true); $state['plugins']['tps-crash'] = ['enabled' => true, 'migrated' => 0];
file_put_contents($priv . '/plugin-runtime.json', json_encode($state));
$r = $rt(); $r->boot();
ok($r->plugins['tps-crash']['status'] === 'quarantined' && isset($r->actions['hello_save']), 'quarantena isolata');
ok($rt()->discover()['tps-crash']['status'] === 'quarantined', 'quarantena persistente');
$r->release('tps-crash'); ok($rt()->discover()['tps-crash']['status'] === 'disabled', 'rilascio: torna disattivo');

// 7. errore fatale (non intercettabile) durante il caricamento → quarantena a fine richiesta
$state = json_decode(file_get_contents($priv . '/plugin-runtime.json'), true); $state['plugins']['tps-crash'] = ['enabled' => true, 'migrated' => 0];
file_put_contents($priv . '/plugin-runtime.json', json_encode($state));
$child = tempnam(sys_get_temp_dir(), 'rtc') . '.php';
file_put_contents($child, '<?php require ' . var_export(__DIR__ . '/../backend/plugin-runtime.php', true) . '; $r = new TwcRuntime(' . var_export($priv, true) . ',' . var_export($core, true) . ', null, "0.1.0"); $r->boot();');
exec('TPS_CRASH_FATAL=1 ' . escapeshellarg(PHP_BINARY) . ' -d memory_limit=24M ' . escapeshellarg($child) . ' 2>&1', $o, $code);
unlink($child);
ok($code !== 0 && $rt()->discover()['tps-crash']['status'] === 'quarantined' && str_contains($rt()->state('tps-crash')['reason'], 'fatale'), 'errore fatale → quarantena');
$r->release('tps-crash');

// 8. capacità non dichiarata → errore, il plugin non si attiva
$threw = false; try { $rt()->activate('tps-greedy'); } catch (TwcPluginCapabilityError) { $threw = true; }
ok($threw && empty($rt()->state('tps-greedy')['enabled']), 'capacità non dichiarata');

// 9. compatibilità
$m = json_decode(file_get_contents($core . '/tps-hello/twc-plugin.json'), true);
ok($rt('0.0.9')->compatibility($m) === 'richiede Core >=0.1.0' && $rt()->compatibility(['api' => 'altro']) === 'API non supportata', 'compatibilità');
ok(str_contains($rt()->compatibility(['api' => 'twc-plugin-api-1', 'capabilities' => ['root.shell']]), 'capacità non supportate'), 'capacità sconosciute');
ok($rt('0.0.9')->discover()['tps-hello']['status'] === 'incompatible', 'plugin attivo ma incompatibile non viene caricato');

// 10. azione riservata del Core → il plugin non può ridefinirla
mkdir($core . '/tps-thief/src', 0700, true);
file_put_contents($core . '/tps-thief/twc-plugin.json', json_encode(['id' => 'tps-thief', 'name' => 'Thief', 'version' => '1.0.0', 'api' => 'twc-plugin-api-1', 'entrypoint' => 'src/plugin.php', 'capabilities' => ['panel.action']]));
file_put_contents($core . '/tps-thief/src/plugin.php', '<?php return static function (TwcPluginApi $t): void { $t->action("login", "x", fn() => "rubato"); };');
publish($core . '/tps-thief');
$threw = false; try { $rt()->activate('tps-thief'); } catch (RuntimeException $e) { $threw = str_contains($e->getMessage(), 'riservata'); }
ok($threw && empty($rt()->state('tps-thief')['enabled']), 'azione del Core rifiutata all\'attivazione');
$state = json_decode(file_get_contents($priv . '/plugin-runtime.json'), true); $state['plugins']['tps-thief'] = ['enabled' => true, 'migrated' => 0];
file_put_contents($priv . '/plugin-runtime.json', json_encode($state));
$r = $rt(); $r->boot();
ok(!isset($r->actions['login']) && $r->plugins['tps-thief']['status'] === 'quarantined', 'e al caricamento non ridefinisce nulla');

// 11. pacchetto installato dal pannello: anche lui nella cartella del sito (con .twc-state.json del Plugin Manager)
copytree(__DIR__ . '/fixtures/plugins/tps-hello', $core . '/tps-hello2');
$mm = json_decode(file_get_contents($core . '/tps-hello2/twc-plugin.json'), true); $mm['id'] = 'tps-hello2';
file_put_contents($core . '/tps-hello2/twc-plugin.json', json_encode($mm));
file_put_contents($core . '/tps-hello2/.twc-state.json', json_encode(['manifest' => $mm, 'enabled' => false]));
file_put_contents($core . '/tps-hello2/src/plugin.php', str_replace(["'hello_save'", "'hello.greeter'"], ["'hello2_save'", "'hello2.greeter'"], file_get_contents($core . '/tps-hello2/src/plugin.php')));
$d = $rt()->discover(); ok($d['tps-hello2']['source'] === 'installed', 'pacchetto installato nella cartella del sito');
$rt()->activate('tps-hello2');
$r = $rt(); $r->boot(); ok(isset($r->actions['hello2_save']), 'pacchetto attivato');
file_put_contents($core . '/tps-hello2/src/extra.php', '<?php');
$r = $rt(); $r->boot(); ok($r->plugins['tps-hello2']['status'] === 'tampered', 'file aggiunto al pacchetto: bloccato');

// 11b. rimozione da FTP / cPanel: cartella cancellata → ignorato senza errori; cartella rinominata → non caricato
rmtree($core . '/tps-hello2');
$r = $rt(); ok($r->boot() === [] || !isset($r->boot()['tps-hello2']), 'boot senza errori');
ok(!isset($r->plugins['tps-hello2']) && !isset($r->actions['hello2_save']) && isset($r->actions['hello_save']), 'plugin cancellato: ignorato, gli altri funzionano');
rename($core . '/tps-hello', $core . '/tps-hello.off');
$r = $rt(); $r->boot();
ok(($r->plugins['tps-hello.off']['status'] ?? '') === 'invalid' && !isset($r->actions['hello_save']), 'plugin rinominato: non caricato');
rename($core . '/tps-hello.off', $core . '/tps-hello');
$r = $rt(); $r->boot(); ok(isset($r->actions['hello_save']), 'ripristinato rinominando di nuovo');

// 12. disattivazione
$rt()->deactivate('tps-hello');
$r = $rt(); $r->boot(); ok(!isset($r->actions['hello_save']) && $r->plugins['tps-hello']['status'] === 'disabled', 'disattivato');

// 13. interruttore: riaccensione senza nuova approvazione, ma con file ricontrollati
$rt()->reenable('tps-hello');
$r = $rt(); $r->boot(); ok(isset($r->actions['hello_save']), 'riacceso con un clic');
$rt()->deactivate('tps-hello');
file_put_contents($core . '/tps-hello/src/plugin.php', "\n// alterato", FILE_APPEND);
$threw = false; try { $rt()->reenable('tps-hello'); } catch (RuntimeException $e) { $threw = str_contains($e->getMessage(), 'file diversi'); }
ok($threw && empty($rt()->state('tps-hello')['enabled']), 'riaccensione rifiutata con file alterati');
$threw = false; try { $rt()->reenable('tps-greedy'); } catch (RuntimeException $e) { $threw = str_contains($e->getMessage(), 'prima attivazione'); }
ok($threw, 'mai attivato: serve la prima attivazione con approvazione');

// 14. plugin gestito dal Core (TPS Security): sospensione e ripresa
copytree(__DIR__ . '/../tps/plugins/tps-security', $core . '/tps-security'); publish($core . '/tps-security');
ok($rt()->discover()['tps-security']['status'] === 'core', 'gestito dal Core');
$rt()->setSuspended('tps-security', true);
ok($rt()->discover()['tps-security']['status'] === 'suspended' && TwcRuntime::isSuspended($priv, 'tps-security'), 'sospeso');
$rt()->setSuspended('tps-security', false);
ok($rt()->discover()['tps-security']['status'] === 'core' && !TwcRuntime::isSuspended($priv, 'tps-security'), 'ripreso');
$threw = false; try { $rt()->setSuspended('tps-hello', true); } catch (RuntimeException) { $threw = true; } ok($threw, 'sospensione solo per i plugin gestiti dal Core');

rmtree($priv); rmtree($core);
echo "TPS Plugin Runtime: scoperta, attivazione, migrazioni, sezioni/azioni/servizi, cron, integrità, quarantena (anche fatale), capacità, compatibilità, azioni riservate, pacchetti installati — OK\n";
