<?php
// Spedizioni InPost con il database: un pacco = una spedizione, nessun doppione, errore registrato e nuovo tentativo.
declare(strict_types=1);
require __DIR__.'/fixtures/inpost/start.php';
[$base, $dir, $stop] = inpostFakeStart();
require __DIR__.'/../backend/shipping/inpost-shipping.php';
$ok = fn(bool $c, string $m) => $c ?: throw new RuntimeException($m);
try {
 $pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=twc_ci;charset=utf8mb4', 'twc_ci', 'ci-only-password', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
 $pdo->exec('DROP TABLE IF EXISTS twc_shop_shipments');
 inpostShipSchema($pdo); inpostShipSchema($pdo);
 $cred = pudoGlobalCredentials('staging');
 $s = inpostShipSaveSettings('staging', ['sender_first_name' => 'Antonio', 'sender_last_name' => 'Aloisio', 'sender_email' => 'logistic@upakk.com', 'sender_phone' => '3331234567',
  'origin' => 'PUDO', 'destinations' => ['IT'], 'scopes' => INPOST_SCOPES_DEFAULT, 'require_totp' => '1', 'organization_id' => '6f1c2d3e-0000-4000-8000-000000000001'], 'ops');
 $order = ['id' => str_repeat('b', 32), 'status' => 'paid', 'country' => 'IT'];
 $in = ['first_name' => 'Rosa', 'last_name' => 'Bianchi', 'email' => 'rosa@example.test', 'phone' => '3331234567', 'point_id' => 'KR01P', 'size' => 'L', 'weight_kg' => '10'];

 // Primo tentativo fallito (errore InPost): riga "failed" con il messaggio
 $t = false; try { inpostShipOrderParcel($pdo, 'staging', $cred, $s, $order, 1, ['first_name' => 'Errore'] + $in, 'ops'); } catch (InpostError) { $t = true; }
 $r = inpostShipmentsByOrder($pdo, [$order['id']])[$order['id']][1];
 $ok($t && $r['status'] === 'failed' && str_contains((string)$r['error'], 'HTTP 400') && $r['tracking_number'] === null, 'errore registrato');

 // Nuovo tentativo: stesso ID anti-doppione, spedizione creata ed etichetta salvata
 $row = inpostShipOrderParcel($pdo, 'staging', $cred, $s, $order, 1, $in, 'ops');
 $ok($row['status'] === 'created' && $row['tracking_number'] !== null && $row['dedup_id'] === inpostDedupId($order['id'], 1) && (int)$row['weight_g'] === 10000, 'spedizione creata');
 $ok(is_file(inpostLabelFile('staging', $row['tracking_number'])), 'etichetta scaricata subito');
 $posts = array_values(array_filter(inpostFakeLog($dir), fn($x) => str_ends_with($x['p'], '/shipments')));
 $ok(count($posts) === 2 && $posts[0]['h']['x-deduplication-id'] === $posts[1]['h']['x-deduplication-id'], 'stesso ID anti-doppione nei due tentativi');

 // Seconda creazione sullo stesso pacco: rifiutata senza chiamare InPost
 $t = false; try { inpostShipOrderParcel($pdo, 'staging', $cred, $s, $order, 1, $in, 'ops'); } catch (InpostError $e) { $t = str_contains($e->getMessage(), 'già creata'); }
 $ok($t && count(array_filter(inpostFakeLog($dir), fn($x) => str_ends_with($x['p'], '/shipments'))) === 2, 'nessun doppione');

 // Secondo pacco dello stesso ordine: spedizione separata
 $row2 = inpostShipOrderParcel($pdo, 'staging', $cred, $s, $order, 2, ['size' => 'M', 'weight_kg' => '4'] + $in, 'ops');
 $ok($row2['tracking_number'] !== $row['tracking_number'] && count(inpostShipmentsByOrder($pdo, [$order['id']])[$order['id']]) === 2, 'due pacchi, due spedizioni');
 $t = false; try { inpostShipOrderParcel($pdo, 'staging', $cred, $s, $order, 3, $in, 'ops'); } catch (InpostError) { $t = true; }
 $ok($t, 'al massimo due pacchi');

 // Codice Authenticator: valido una sola volta (last_step), errato rifiutato. otpStep è quello vero del Core.
 preg_match('/^function otpStep\(.*$/m', (string)file_get_contents(__DIR__.'/../backend/index.php'), $m); eval($m[0]);
 function limitAttempt(string $d): void {} function keyRead(string $d): string { return 'k'; } function unseal(string $c, string $k): string { return base64_decode($c); }
 function roleAllows(string $r, string $p): bool { return $r === 'logistics_manager' && $p === 'logistics.manage'; }
 require __DIR__.'/../backend/shipping/shipping-actions.php';
 $pdo->exec('DROP TABLE IF EXISTS twc_operational_auth');
 $pdo->exec('CREATE TABLE twc_operational_auth (account_id BIGINT UNSIGNED PRIMARY KEY, totp_cipher TEXT NOT NULL, last_step BIGINT NOT NULL)');
 $secret = random_bytes(20);
 $pdo->prepare('INSERT INTO twc_operational_auth VALUES (7,?,0)')->execute([base64_encode($secret)]);
 $code = function (string $secret): string { $step = intdiv(time(), 30); $h = hash_hmac('sha1', pack('N2', 0, $step), $secret, true); $o = ord($h[19]) & 15; return str_pad((string)((unpack('N', substr($h, $o, 4))[1] & 0x7fffffff) % 1000000), 6, '0', STR_PAD_LEFT); };
 $acct = fn() => ['id' => 7, 'role_id' => 'logistics_manager', 'totp_cipher' => base64_encode($secret), 'last_step' => (int)$pdo->query('SELECT last_step FROM twc_operational_auth WHERE account_id=7')->fetchColumn()];
 $c = $code($secret);
 $ok(!shipTotpOk($pdo, $dir, $acct(), $c === '000000' ? '111111' : '000000'), 'codice errato rifiutato');
 $ok(!shipTotpOk($pdo, $dir, $acct(), null) && !shipTotpOk($pdo, $dir, $acct(), 'abc'), 'codice mancante rifiutato');
 $ok(shipTotpOk($pdo, $dir, $acct(), $c), 'codice giusto accettato');
 $ok(!shipTotpOk($pdo, $dir, $acct(), $c), 'stesso codice non riutilizzabile');
 $ok(shipAllowed(['role_id' => 'logistics_manager']) && !shipAllowed(['role_id' => 'editor']), 'solo logistica ed e-commerce');
 echo "Shipping MySQL checks passed\n";
} finally { $stop(); }
