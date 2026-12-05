<?php
declare(strict_types=1);
/**
 * TPS Core — collegamento Staging → Live via API (decisione del titolare del 04/12/2026: niente pacchetti né conferme su www).
 *
 *   Staging (Amministratore Tecnico): indirizzo del sito di produzione (anche un dominio diverso) + "Genera chiave".
 *   Produzione (Amministratore Tecnico): incolla la chiave. Da quel momento lo staging pubblica su www con un clic.
 *
 * Chiave: "tpsk1_" + 43 caratteri (32 byte casuali, base64url). Conservata cifrata con la chiave d'istanza di ciascun
 * ambiente (<privato>/content/promote-link.enc); mai nel repository, mai mostrata una seconda volta.
 * Ogni richiesta (POST JSON a <produzione>/backend/promote-api.php) è firmata:
 *   X-TPS-Key: impronta della chiave (16 caratteri), X-TPS-Time: secondi UTC, X-TPS-Nonce: 32 esadecimali,
 *   X-TPS-Signature: HMAC-SHA256(chiave, "tps-promote-v1\n<time>\n<nonce>\n<sha256 del corpo>")
 * Rifiutate: firma errata, orologio fuori di 5 minuti, nonce già usato (anti-ripetizione), troppi errori dallo stesso indirizzo.
 * Operazioni: ping, media_need (quali file mancano su www), media_put (file a pezzi, verificati con SHA-256), apply.
 */
require_once __DIR__ . '/../backup/backup-core.php';

final class TpsPromoteLink
{
    public const PREFIX = 'tpsk1_';
    private const SKEW = 300;

    public static function generate(): string { return self::PREFIX . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='); }

    public static function valid(string $key): bool { return (bool)preg_match('/^tpsk1_[A-Za-z0-9_-]{43}$/D', $key); }

    public static function fingerprint(string $key): string { return substr(hash('sha256', 'tps-promote-id|' . $key), 0, 16); }

    public static function signature(string $key, int $time, string $nonce, string $body): string
    {
        return hash_hmac('sha256', "tps-promote-v1\n$time\n$nonce\n" . hash('sha256', $body), $key);
    }

    /** Intestazioni di una richiesta firmata. @return array<string,string> */
    public static function headers(string $key, string $body, ?int $time = null): array
    {
        $time ??= time();
        $nonce = bin2hex(random_bytes(16));
        return ['X-TPS-Key' => self::fingerprint($key), 'X-TPS-Time' => (string)$time, 'X-TPS-Nonce' => $nonce, 'X-TPS-Signature' => self::signature($key, $time, $nonce, $body)];
    }

    // ------------------------------------------------------------------ conservazione (cifrata con la chiave d'istanza)

    private static function file(string $privateDir): string { return contentDataDir($privateDir) . '/promote-link.enc'; }

    /** @return ?array{key:string,url?:string,created_at:string} */
    public static function load(string $privateDir): ?array
    {
        $f = self::file($privateDir);
        if (!is_file($f)) return null;
        $d = json_decode(bkpUnseal(bkpPrivate($f), bkpKey($privateDir)), true);
        return is_array($d) && self::valid((string)($d['key'] ?? '')) ? $d : null;
    }

    public static function save(string $privateDir, array $link): void
    {
        $f = self::file($privateDir);
        $tmp = $f . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $old = umask(0077);
        try {
            if (file_put_contents($tmp, bkpSeal(json_encode($link, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), bkpKey($privateDir))) === false) throw new RuntimeException('collegamento non salvato');
            chmod($tmp, 0600);
            if (!rename($tmp, $f)) throw new RuntimeException('collegamento non salvato');
        } finally { umask($old); if (is_file($tmp)) @unlink($tmp); }
    }

    public static function remove(string $privateDir): void { $f = self::file($privateDir); if (is_file($f)) unlink($f); }

    /** Indirizzo del sito di produzione: https (http solo per un indirizzo locale di prova), senza percorso. */
    public static function normalizeUrl(string $url): string
    {
        $url = trim($url);
        if (!preg_match('~^https?://~i', $url)) $url = 'https://' . $url;
        $p = parse_url($url);
        $host = strtolower((string)($p['host'] ?? ''));
        $local = in_array($host, ['127.0.0.1', 'localhost'], true);
        if (!$p || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $host) || (!$local && !str_contains($host, '.'))
            || (strtolower((string)$p['scheme']) !== 'https' && !$local) || isset($p['user']) || isset($p['query']) || isset($p['fragment']) || !in_array(rtrim((string)($p['path'] ?? ''), '/'), ['', '/backend'], true))
            throw new InvalidArgumentException('indirizzo del sito di produzione non valido: scrivi per esempio https://www.miosito.it');
        return strtolower((string)$p['scheme']) . '://' . $host . (isset($p['port']) ? ':' . (int)$p['port'] : '');
    }

    // ------------------------------------------------------------------ abbinamento dopo la prima installazione (produzione)

    /** File lasciato dalla prima installazione: "sha256:<impronta della chiave>", 0600, valido PAIRING_TTL secondi, usabile una volta. */
    public const PAIRING_FILE = 'promote-pairing.token';
    public const PAIRING_TTL = 7 * 86400;

    /** Impronta da passare al workflow di installazione (la chiave vera resta sullo staging). */
    public static function pairingDigest(string $key): string { return hash('sha256', 'tps-promote-pair|' . $key); }

    public static function pairingPending(string $privateDir, ?int $now = null): bool
    {
        $f = rtrim($privateDir, '/') . '/' . self::PAIRING_FILE;
        return is_file($f) && filemtime($f) >= ($now ?? time()) - self::PAIRING_TTL;
    }

    /**
     * Produzione senza collegamento: lo staging presenta la chiave (op "pair", richiesta firmata con la stessa chiave).
     * Accettata solo se la sua impronta è quella scritta dall'installazione; poi il file sparisce. Null = collegamento salvato.
     */
    public static function pair(string $privateDir, array $req, array $headers, string $body, string $nonceDir, ?int $now = null): ?string
    {
        $now ??= time();
        $f = rtrim($privateDir, '/') . '/' . self::PAIRING_FILE;
        if (!is_file($f)) return 'collegamento non attivo: incolla su www (pannello tecnico, Staging > Opzioni) la chiave generata sullo staging';
        if (filemtime($f) < $now - self::PAIRING_TTL) return 'abbinamento scaduto (7 giorni dall\'installazione): incolla la chiave a mano';
        try { $want = trim(bkpPrivate($f)); } catch (Throwable) { return 'file di abbinamento non valido'; }
        $key = (string)($req['key'] ?? '');
        if (!preg_match('/^sha256:([a-f0-9]{64})$/D', $want, $m) || !self::valid($key) || !hash_equals($m[1], self::pairingDigest($key))) return 'chiave diversa da quella dell\'installazione';
        $why = self::verify($key, $headers, $body, $nonceDir, $now);
        if ($why !== null) return $why;
        self::save($privateDir, ['key' => $key, 'created_at' => gmdate('Y-m-d H:i:s', $now), 'paired' => 'install']);
        @unlink($f);
        return null;
    }

    // ------------------------------------------------------------------ verifica (produzione)

    /**
     * Verifica una richiesta ricevuta. $headers con chiavi minuscole ("x-tps-time"…). Torna null se valida, altrimenti il motivo.
     */
    public static function verify(string $key, array $headers, string $body, string $nonceDir, ?int $now = null): ?string
    {
        $now ??= time();
        $id = (string)($headers['x-tps-key'] ?? ''); $t = (string)($headers['x-tps-time'] ?? ''); $nonce = (string)($headers['x-tps-nonce'] ?? ''); $sig = (string)($headers['x-tps-signature'] ?? '');
        if (!hash_equals(self::fingerprint($key), $id)) return 'chiave non riconosciuta: incolla su www la chiave generata sullo staging';
        if (!preg_match('/^\d{9,11}$/D', $t) || !preg_match('/^[a-f0-9]{32}$/D', $nonce) || !preg_match('/^[a-f0-9]{64}$/D', $sig)) return 'richiesta non firmata';
        if (abs($now - (int)$t) > self::SKEW) return 'orologio dello staging e di www troppo diversi (oltre 5 minuti)';
        if (!hash_equals(self::signature($key, (int)$t, $nonce, $body), $sig)) return 'firma non valida';
        if (!is_dir($nonceDir) && !@mkdir($nonceDir, 0700, true) && !is_dir($nonceDir)) return 'archivio anti-ripetizione non disponibile';
        if (random_int(1, 20) === 1) foreach (glob($nonceDir . '/*') ?: [] as $f) if (filemtime($f) < $now - 2 * self::SKEW) @unlink($f);
        if (file_exists($nonceDir . '/' . $nonce)) return 'richiesta già ricevuta (ripetizione)';
        $fp = @fopen($nonceDir . '/' . $nonce, 'x');
        if ($fp === false) return 'richiesta già ricevuta (ripetizione)';
        fclose($fp);
        return null;
    }
}

/** Produzione: riceve dallo staging. */
final class TpsPromoteReceiver
{
    private const CHUNK_MAX = 4 * 1024 * 1024;
    private const LOG_MAX = 30;

    public function __construct(private readonly TpsPromotion $promotion, private readonly TpsContentStore $store, private readonly string $mediaDir,
        private readonly string $privateDir, private readonly ?TpsPagePublisher $pages = null, private readonly string $site = '') {}

    private function incoming(): string
    {
        $d = contentDataDir($this->privateDir) . '/promote-incoming';
        if (!is_dir($d) && !@mkdir($d, 0700, true) && !is_dir($d)) throw new RuntimeException('cartella dei file in arrivo non disponibile');
        return $d;
    }

    private static function fileName(array $m): string
    {
        $sha = (string)($m['sha256'] ?? ''); $ext = strtolower((string)($m['ext'] ?? ''));
        if (!preg_match('/^[a-f0-9]{64}$/D', $sha) || !preg_match('/^(jpg|jpeg|png|webp|mp4|webm)$/D', $ext)) throw new InvalidArgumentException('file non valido');
        return "$sha.$ext";
    }

    /** @return array risposta JSON */
    public function handle(array $req): array
    {
        $op = (string)($req['op'] ?? '');
        return match ($op) {
            'ping' => ['ok' => true, 'site' => $this->site, 'environment' => defined('WEB_CORE_ENVIRONMENT') ? WEB_CORE_ENVIRONMENT : 'production'],
            'media_need' => $this->need((array)($req['media'] ?? [])),
            'media_put' => $this->put($req),
            'apply' => $this->apply($req),
            default => throw new InvalidArgumentException('operazione sconosciuta'),
        };
    }

    private function need(array $media): array
    {
        $have = array_column($this->store->listMedia(), 'src', 'id');
        $need = [];
        foreach ($media as $m) {
            if (!is_array($m)) continue;
            $name = self::fileName($m);
            if (isset($have[$m['id'] ?? '']) || is_file($this->incoming() . '/' . $name)) continue;
            $dest = $this->mediaDir . substr((string)($m['src'] ?? ''), strlen('/media'));
            if (str_starts_with((string)($m['src'] ?? ''), '/media/') && !str_contains((string)$m['src'], '..') && is_file($dest) && hash_file('sha256', $dest) === $m['sha256']) continue;
            $need[] = $m['sha256'];
        }
        return ['need' => array_values(array_unique($need))];
    }

    private function put(array $req): array
    {
        $name = self::fileName($req);
        $total = (int)($req['total'] ?? -1); $offset = (int)($req['offset'] ?? -1);
        $data = base64_decode((string)($req['data'] ?? ''), true);
        if ($data === false || strlen($data) > self::CHUNK_MAX || $total < 1 || $total > 200 * 1024 * 1024 || $offset < 0 || $offset + strlen($data) > $total) throw new InvalidArgumentException('pezzo di file non valido');
        $part = $this->incoming() . '/' . $name . '.part';
        if ($offset === 0 && is_file($part)) unlink($part);
        clearstatcache(true, $part);
        if ((is_file($part) ? filesize($part) : 0) !== $offset) throw new InvalidArgumentException('pezzo fuori sequenza: ripeti l\'invio');
        if (file_put_contents($part, $data, FILE_APPEND | LOCK_EX) === false) throw new RuntimeException('scrittura del file non riuscita');
        @chmod($part, 0600);
        clearstatcache(true, $part);
        if (filesize($part) < $total) return ['ok' => true, 'received' => filesize($part)];
        if (hash_file('sha256', $part) !== (string)$req['sha256']) { unlink($part); throw new RuntimeException('file arrivato alterato: ripeti l\'invio'); }
        rename($part, $this->incoming() . '/' . $name);
        return ['ok' => true, 'received' => $total, 'complete' => true];
    }

    private function apply(array $req): array
    {
        $pkg = (array)($req['package'] ?? []);
        $by = (string)($pkg['prepared_by'] ?? 'staging');
        $by = preg_match('/^[A-Za-z0-9_.@-]{2,72}$/D', $by) ? 'staging.' . $by : 'staging';
        $in = $this->incoming();
        $r = $this->promotion->apply($pkg, null, $by, $this->pages, fn(array $m): string => $in . '/' . self::fileName($m), !empty($req['force']));
        foreach ((array)($pkg['media'] ?? []) as $m) { try { $f = $in . '/' . self::fileName((array)$m); if (is_file($f)) @unlink($f); } catch (Throwable) {} }
        foreach (glob($in . '/*') ?: [] as $f) if (filemtime($f) < time() - 86400) @unlink($f);
        $this->log(['at' => gmdate('Y-m-d H:i:s'), 'by' => $by, 'applied' => count($r['applied']), 'skipped' => count($r['skipped']), 'titles' => array_slice($r['titles'], 0, 20)]);
        return $r;
    }

    private function log(array $entry): void
    {
        $f = contentDataDir($this->privateDir) . '/promote-log.json';
        $log = self::readLog($this->privateDir);
        array_unshift($log, $entry);
        TpsPagePublisher::atomic($f, json_encode(array_slice($log, 0, self::LOG_MAX), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        @chmod($f, 0600);
    }

    /** Ultime ricezioni dallo staging (per il pannello di www). @return list<array> */
    public static function readLog(string $privateDir): array
    {
        $f = rtrim($privateDir, '/') . '/content/promote-log.json';
        $l = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
        return is_array($l) ? array_values(array_filter($l, 'is_array')) : [];
    }
}

/** Staging: pubblica su www. */
final class TpsPromoteClient
{
    private const CHUNK = 2 * 1024 * 1024;

    /** @param ?Closure(string,array):array $transport chiamata a www (prove): di serie HTTPS firmato verso $url */
    public function __construct(private readonly string $url, private readonly string $key, private readonly ?Closure $transport = null) {}

    /** Indirizzo vero di www se quello salvato rimanda altrove (es. upakk.com → www.upakk.com): il pannello lo aggiorna. */
    public ?string $movedTo = null;

    public function call(string $op, array $payload = []): array
    {
        if ($this->transport) return ($this->transport)($op, $payload);
        $body = json_encode(['op' => $op] + $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $base = $this->movedTo ?? $this->url;
        for ($hop = 0; ; $hop++) {
            [$code, $res, $location] = $this->post($base, $body);
            // rimando (dominio senza www, http → https): si segue solo verso un altro sito https con lo stesso percorso dell'API
            if (in_array($code, [301, 302, 303, 307, 308], true) && $hop < 3) {
                $next = $location !== '' ? parse_url($location) : false;
                if (is_array($next) && strtolower((string)($next['scheme'] ?? '')) === 'https' && rtrim((string)($next['path'] ?? ''), '/') === '/backend/promote-api.php') {
                    $base = TpsPromoteLink::normalizeUrl('https://' . $next['host'] . (isset($next['port']) ? ':' . $next['port'] : ''));
                    $this->movedTo = $base;
                    continue;
                }
                throw new RuntimeException("www rimanda a un altro indirizzo (HTTP $code" . ($location !== '' ? ': ' . mb_substr($location, 0, 120) : '') . "): scrivi nel collegamento l'indirizzo esatto del sito di produzione");
            }
            break;
        }
        $j = json_decode((string)$res, true);
        if (!is_array($j)) throw new RuntimeException("risposta non valida da www (HTTP $code): l'indirizzo è giusto e il Core di www è aggiornato?");
        if ($code !== 200 || isset($j['error'])) throw new RuntimeException('www: ' . (string)($j['error'] ?? "errore HTTP $code"));
        return $j;
    }

    /** @return array{0:int,1:string,2:string} codice, corpo, intestazione Location */
    private function post(string $base, string $body): array
    {
        $h = [];
        foreach (TpsPromoteLink::headers($this->key, $body) as $k => $v) $h[] = "$k: $v";
        $location = '';
        $ch = curl_init($base . '/backend/promote-api.php');
        try {
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 120, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json', 'Accept: application/json', 'User-Agent: TPS-Core-Staging'], $h),
                CURLOPT_HEADERFUNCTION => function ($c, string $line) use (&$location) { if (stripos($line, 'Location:') === 0) $location = trim(substr($line, 9)); return strlen($line); }]);
            $res = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            if ($res === false) throw new RuntimeException('www non raggiungibile (' . curl_error($ch) . ')');
        } finally { curl_close($ch); }
        return [$code, (string)$res, $location];
    }

    /**
     * Pubblica su www i contenuti scelti: file mancanti a pezzi, poi il pacchetto. Segna come migrato ciò che www ha scritto.
     * @return array risultato di www (applied, skipped, media, github)
     */
    public function push(TpsPromotion $promotion, array $keys, string $by, bool $force = false): array
    {
        $pkg = $promotion->package($keys, $by);
        $wire = $pkg;
        $wire['media'] = array_map(fn($m) => array_diff_key($m, ['path' => 1]), $pkg['media']);
        if ($pkg['media']) {
            $need = array_flip((array)($this->call('media_need', ['media' => $wire['media']])['need'] ?? []));
            foreach ($pkg['media'] as $m) {
                if (!isset($need[$m['sha256']])) continue;
                $fh = fopen($m['path'], 'rb');
                if (!$fh) throw new RuntimeException("file non leggibile sullo staging: {$m['src']}");
                try {
                    $offset = 0;
                    do {
                        $chunk = (string)fread($fh, self::CHUNK);
                        $this->call('media_put', ['sha256' => $m['sha256'], 'ext' => $m['ext'], 'total' => $m['bytes'], 'offset' => $offset, 'data' => base64_encode($chunk)]);
                        $offset += strlen($chunk);
                    } while ($offset < $m['bytes'] && $chunk !== '');
                } finally { fclose($fh); }
            }
        }
        $r = $this->call('apply', ['package' => $wire, 'force' => $force]);
        if (is_array($r['receipt'] ?? null)) $promotion->markPromoted($r['receipt'], $by);
        return $r;
    }
}
