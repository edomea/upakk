<?php
declare(strict_types=1);
// TPS Core — diagnosi SMTP da riga di comando (workflow "cPanel - diagnosi SMTP", scripts/cpanel-run-once.sh).
//   php smtp-check.php [--env=staging] [--send]   --send: invia anche un'email di prova all'amministratore tecnico (come il pannello)
// Legge la configurazione salvata dal pannello (smtp.enc, cifrata) e prova: DNS, connessione alle porte 465 e 587 (diretta e
// sul server locale), certificato TLS, accesso con le credenziali (AUTH + NOOP: nessuna email inviata).
// Non stampa mai password, nomi utente, indirizzi email né IP: il registro del workflow è pubblico.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../site-config.php';
require __DIR__ . '/../backup/backup-core.php';
require __DIR__ . '/../smtp-core.php';
$env = in_array('--env=staging', $argv, true) ? 'staging' : 'production';
echo gmdate('c') . " diagnosi SMTP ($env)\n";
try {
    $dir = webCorePrivateDir($env);
    if (!is_file($dir . '/smtp.enc')) { echo "Nessuna configurazione SMTP salvata in questo ambiente (il pannello salva solo dopo un invio di prova riuscito).\nESITO: NON CONFIGURATO\n"; exit(3); }
    $cfg = smtpValidate(json_decode(bkpUnseal(bkpPrivate($dir . '/smtp.enc'), bkpKey($dir)), true, 512, JSON_THROW_ON_ERROR));
    $mask = static fn(string $s): string => preg_replace(['/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', '/\b\d{1,3}(?:\.\d{1,3}){3}\b/'], ['<email>', 'IP'], $s) ?? '';
    echo "Server: {$cfg['host']} porta {$cfg['port']} (" . ($cfg['port'] === '465' ? 'SSL/TLS' : 'STARTTLS') . ")\n";
    echo 'Nome utente: ' . (filter_var($cfg['username'], FILTER_VALIDATE_EMAIL) ? 'indirizzo email completo' : 'NON è un indirizzo email (cPanel di solito vuole l\'indirizzo completo)') . "\n";
    echo 'Mittente uguale al nome utente: ' . (strcasecmp($cfg['username'], $cfg['from']) === 0 ? 'sì' : 'no (alcuni server rifiutano un mittente diverso dalla casella)') . "\n";
    $ips = gethostbynamel($cfg['host']) ?: [];
    $own = smtpOwnIps();
    echo 'DNS: ' . ($ips ? count($ips) . ' indirizzi IPv4' . (array_intersect($ips, $own) ? ', è QUESTO stesso server' : ', server esterno') : 'NON risolto') . "\n";
    $probe = static function (string $ip, string $port, bool $tls) use ($cfg): string {
        $ctx = stream_context_create(['ssl' => ['peer_name' => $cfg['host'], 'verify_peer' => true, 'verify_peer_name' => true, 'capture_peer_cert' => true, 'SNI_enabled' => true]]);
        $t = microtime(true);
        $s = @stream_socket_client(($tls ? 'ssl://' : 'tcp://') . $ip . ':' . $port, $no, $err, 6, STREAM_CLIENT_CONNECT, $ctx);
        $ms = (int)((microtime(true) - $t) * 1000);
        if (!$s) return "NO ($no " . trim(preg_replace('/\d+\.\d+\.\d+\.\d+/', 'IP', (string)$err) ?? '') . ", {$ms} ms)";
        $banner = trim((string)fgets($s, 512));
        $cert = '';
        if ($tls) { $p = stream_context_get_params($s)['options']['ssl']['peer_certificate'] ?? null; $x = $p ? openssl_x509_parse($p) : null; if ($x) $cert = ' · certificato valido per ' . mb_substr((string)($x['extensions']['subjectAltName'] ?? $x['subject']['CN'] ?? '?'), 0, 160) . ' fino al ' . gmdate('d/m/Y', (int)$x['validTo_time_t']); }
        fclose($s);
        return "sì ({$ms} ms) · " . mb_substr(preg_replace('/\d+\.\d+\.\d+\.\d+/', 'IP', $banner) ?? '', 0, 90) . $cert;
    };
    foreach (['465' => true, '587' => false] as $port => $tls) {
        if ($ips) echo "Connessione diretta $port: " . $probe($ips[0], (string)$port, $tls) . "\n";
        echo "Connessione al server locale $port: " . $probe('127.0.0.1', (string)$port, $tls) . "\n";
    }
    echo "Accesso con le credenziali salvate (nessuna email inviata):\n";
    try {
        smtpSendText($cfg, $cfg['from'], 'diagnosi', 'diagnosi', $log, true);
        echo $mask($log) . "\nAccesso riuscito.\n";
        if (in_array('--send', $argv, true)) {
            $pdo = webCorePdo(webCoreDatabaseConfig(require $dir . '/config.php', $env));
            $to = (string)$pdo->query('SELECT email FROM twc_admin WHERE id=1')->fetchColumn();
            echo "Invio di un'email di prova all'amministratore tecnico (come il pannello):\n";
            smtpSendText($cfg, $to, 'Prova SMTP del pannello (diagnosi)', "Email di prova inviata dalla diagnosi SMTP del TPS Core ($env).", $log);
            echo implode("\n", array_filter(explode("\n", $mask($log)), fn($l) => str_starts_with($l, '<') || str_starts_with($l, '>'))) . "\nEmail accettata dal server.\n";
        }
        echo "ESITO: OK\n";
        exit(0);
    } catch (Throwable $e) {
        echo $mask((string)($log ?? '')) . "\nNON riuscito: " . $mask(smtpSafeError($e)) . "\nESITO: ERRORE smtp\n";
        exit(1);
    }
} catch (Throwable $e) {
    echo 'ESITO: ERRORE ' . get_class($e) . ' ' . preg_replace('/[\/][^\s]+/', '<percorso>', $e->getMessage()) . "\n";
    exit(1);
}
