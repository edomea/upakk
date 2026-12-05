<?php
declare(strict_types=1);
// Prima installazione dal pannello dello staging: token di attivazione cifrato sullo staging (24 ore) e collegamento
// Staging → Live attivato da solo. La produzione accetta la chiave solo se la sua impronta è quella lasciata
// dall'installazione (file 0600, 7 giorni, una volta), con la richiesta firmata dalla stessa chiave.
require __DIR__ . '/../backend/site-config.php';
require __DIR__ . '/../backend/release/release-http.php';
set_error_handler(static function (int $no, string $msg, string $file, int $line): never { throw new ErrorException($msg, 0, $no, $file, $line); });
function ok(bool $v, string $why): void { if (!$v) throw new RuntimeException('FAIL: ' . $why); }
$tmp = realpath(sys_get_temp_dir()) . '/tps-pair-' . bin2hex(random_bytes(4));
foreach (['staging', 'production'] as $e) { mkdir("$tmp/$e", 0700, true); file_put_contents("$tmp/$e/app.key", base64_encode(random_bytes(32))); chmod("$tmp/$e/app.key", 0600); }
$S = "$tmp/staging"; $P = "$tmp/production"; $nonces = "$P/content/promote-nonces";
try {
    // token di attivazione: cifrato, 24 ore
    $now = time();
    releaseActivationSave($S, 'tok-' . str_repeat('a', 60), $now);
    ok(!str_contains((string)file_get_contents("$S/release/activation.enc"), 'aaaa') && (fileperms("$S/release/activation.enc") & 0777) === 0600, 'token cifrato, file privato');
    ok(releaseActivation($S, $now + 3600)['token'] === 'tok-' . str_repeat('a', 60), 'token leggibile entro 24 ore');
    ok(releaseActivation($S, $now + 86401) === null && !is_file("$S/release/activation.enc"), 'token scaduto: cancellato');

    // staging: chiave nuova "in attesa", al workflow solo l'impronta
    $key = TpsPromoteLink::generate();
    TpsPromoteLink::save($S, ['url' => 'https://www.esempio.it', 'key' => $key, 'created_at' => gmdate('Y-m-d H:i:s'), 'pairing' => 'pending']);
    $digest = TpsPromoteLink::pairingDigest($key);
    ok(preg_match('/^[a-f0-9]{64}$/D', $digest) === 1 && !str_contains($digest, substr($key, 6, 10)) && $digest !== hash('sha256', $key), 'impronta della chiave (non la chiave)');

    // produzione: file lasciato dall'installazione
    file_put_contents("$P/" . TpsPromoteLink::PAIRING_FILE, "sha256:$digest"); chmod("$P/" . TpsPromoteLink::PAIRING_FILE, 0600);
    ok(TpsPromoteLink::pairingPending($P) && !TpsPromoteLink::pairingPending($P, time() + 8 * 86400), 'abbinamento in attesa per 7 giorni');
    $receive = function (string $op, array $payload, string $signKey) use ($P, $nonces): array {
        $body = json_encode(['op' => $op] + $payload, JSON_UNESCAPED_SLASHES);
        $why = TpsPromoteLink::pair($P, json_decode($body, true), array_change_key_case(TpsPromoteLink::headers($signKey, $body)), $body, $nonces);
        if ($why !== null) throw new RuntimeException('www: ' . $why);
        return ['ok' => true, 'paired' => true];
    };
    // chiave estranea, firma di un'altra chiave, file con permessi sbagliati
    $other = TpsPromoteLink::generate();
    $err = static function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
    ok(str_contains($err(fn() => $receive('pair', ['key' => $other], $other)), 'diversa da quella dell\'installazione'), 'chiave estranea rifiutata');
    ok(str_contains($err(fn() => $receive('pair', ['key' => $key], $other)), 'chiave non riconosciuta'), 'firma di un\'altra chiave rifiutata');
    ok(TpsPromoteLink::load($P) === null && is_file("$P/" . TpsPromoteLink::PAIRING_FILE), 'dopo i rifiuti nessun collegamento, abbinamento ancora possibile');
    chmod("$P/" . TpsPromoteLink::PAIRING_FILE, 0644);
    ok(str_contains($err(fn() => $receive('pair', ['key' => $key], $key)), 'non valido'), 'file di abbinamento non privato: rifiutato');
    chmod("$P/" . TpsPromoteLink::PAIRING_FILE, 0600);

    // lo staging presenta la chiave (come dopo l'installazione riuscita)
    $msg = releasePair($S, fn(string $op, array $payload) => $receive($op, $payload, $key));
    ok(is_string($msg) && str_contains($msg, 'attivato da solo'), 'collegamento attivato dallo staging');
    $pl = TpsPromoteLink::load($P);
    ok($pl['key'] === $key && ($pl['paired'] ?? '') === 'install' && !is_file("$P/" . TpsPromoteLink::PAIRING_FILE), 'www ha la chiave cifrata, file di abbinamento consumato');
    ok(!str_contains((string)file_get_contents("$P/content/promote-link.enc"), substr($key, 6)), 'chiave cifrata su www');
    $sl = TpsPromoteLink::load($S);
    ok(!isset($sl['pairing']) && $sl['key'] === $key && $sl['url'] === 'https://www.esempio.it', 'staging: collegamento non più in attesa');
    ok(releasePair($S, fn() => throw new RuntimeException('non deve chiamare')) === null, 'già collegato: niente da fare');
    ok(str_contains($err(fn() => $receive('pair', ['key' => $key], $key)), 'collegamento non attivo'), 'abbinamento una volta sola');

    // abbinamento scaduto
    file_put_contents("$P/" . TpsPromoteLink::PAIRING_FILE, "sha256:$digest"); chmod("$P/" . TpsPromoteLink::PAIRING_FILE, 0600); touch("$P/" . TpsPromoteLink::PAIRING_FILE, time() - 8 * 86400);
    ok(str_contains((string)TpsPromoteLink::pair($P, ['key' => $key], [], '{}', $nonces), 'scaduto'), 'abbinamento scaduto rifiutato');
    echo "Prima installazione: token di attivazione cifrato 24 ore, collegamento Staging → Live attivato da solo con impronta, una volta, chiavi estranee rifiutate — OK\n";
} finally { exec('rm -rf ' . escapeshellarg($tmp)); }
