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
    // Domini di mittente e amministratore: consegna locale su questo server o verso il loro server di posta (MX)?
    $local = is_readable('/etc/localdomains') ? array_map('trim', file('/etc/localdomains') ?: []) : null;
    $remote = is_readable('/etc/remotedomains') ? array_map('trim', file('/etc/remotedomains') ?: []) : null;
    $admin = '';
    try { $admin = (string)webCorePdo(webCoreDatabaseConfig(require $dir . '/config.php', $env))->query('SELECT email FROM twc_admin WHERE id=1')->fetchColumn(); } catch (Throwable) {}
    foreach (['mittente' => $cfg['from'], 'amministratore' => $admin] as $who => $addr) {
        $dom = strtolower(substr(strrchr($addr, '@') ?: '@?', 1));
        $mx = @dns_get_record($dom, DNS_MX) ?: [];
        usort($mx, fn($a, $b) => $a['pri'] <=> $b['pri']);
        $mxh = implode(', ', array_map(fn($r) => $r['target'], $mx));
        $mxIps = []; foreach ($mx as $r) foreach (gethostbynamel($r['target']) ?: [] as $ip) $mxIps[] = $ip;
        $here = (bool)array_intersect($mxIps, $own);
        echo "Dominio del $who: $dom · MX: " . ($mxh ?: 'nessuno') . ' (' . ($mxh ? ($here ? 'questo server' : 'server di posta ESTERNO') : '—') . ')'
            . ' · instradamento su questo server: ' . ($local === null ? 'non leggibile' : (in_array($dom, $local, true) ? 'LOCALE' : ($remote !== null && in_array($dom, $remote, true) ? 'remoto' : 'non gestito qui'))) . "\n";
        // caselle di posta dell'account cPanel: <home>/etc/<dominio>/passwd, una riga "nome:..." per casella
        $home = dirname(dirname($dir));
        $pw = "$home/etc/$dom/passwd";
        if (is_readable($pw)) {
            $users = array_map(fn($l) => strtolower(strtok($l, ':')), array_filter(file($pw) ?: [], 'trim'));
            $lp = strtolower(strtok($addr, '@'));
            echo "  casella del $who su questo account: " . (in_array($lp, $users, true) ? 'ESISTE' : 'NON ESISTE') . ' (' . count($users) . " caselle su $dom)\n";
        } elseif ($here) echo "  casella del $who: nessuna casella su $dom in questo account cPanel\n";
        if ($who === 'mittente') echo '  il nome utente SMTP è ' . (strcasecmp(strtok($cfg['username'], '@'), strtok($addr, '@')) === 0 ? 'la stessa casella' : 'un\'altra casella') . (strcasecmp((string)substr(strrchr($cfg['username'], '@') ?: '', 1), $dom) === 0 ? " dello stesso dominio\n" : " di un altro dominio\n");
        if ($local !== null && in_array($dom, $local, true) && $mxh && !$here) echo "  ⚠ la posta di $dom è su un server esterno ma questo server la consegna in locale: le email a $dom finiscono qui ('No Such User Here'). Va impostato \"Email Routing\" = Remoto (o Automatico) per $dom.\n";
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
