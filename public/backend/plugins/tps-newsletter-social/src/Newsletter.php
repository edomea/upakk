<?php
declare(strict_types=1);
/**
 * TPS Newsletter e Social — newsletter con doppio consenso (double opt-in), senza servizi esterni.
 * Logica comune a tutti i progetti TPS. La configurazione del progetto (mittente, testi, pagine, versione del consenso,
 * cartella dei dati) la passa l'adattatore del Template (per uPakk: public/api/newsletter.php).
 *
 * Dati: SQLite in una cartella privata fuori dal webroot (tabelle subscribers, attempts, sends). L'IP non si salva mai
 * in chiaro: solo un'impronta con sale locale, usata per il limite di tentativi e come prova del consenso.
 * Spostato da public/api/newsletter.php il 03/12/2026: stesso schema, stessi stati, stessi link.
 */

final class TpsNewsletter
{
    public const SCHEMA = [
        'CREATE TABLE IF NOT EXISTS subscribers (
    id INTEGER PRIMARY KEY, email TEXT UNIQUE NOT NULL, lang TEXT NOT NULL DEFAULT \'it\', status TEXT NOT NULL,
    token TEXT UNIQUE NOT NULL, source TEXT, consent_version TEXT, consent_at TEXT, consent_ip_hash TEXT,
    confirmed_at TEXT, unsubscribed_at TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)',
        'CREATE TABLE IF NOT EXISTS attempts (ip_hash TEXT NOT NULL, at INTEGER NOT NULL)',
        'CREATE TABLE IF NOT EXISTS sends (id INTEGER PRIMARY KEY, subject TEXT, recipients INTEGER, test INTEGER, at TEXT)',
    ];

    /** @var array<string,mixed> */ public readonly array $cfg;
    private ?PDO $pdo = null;
    /** @var callable */ private $mailer;
    /** @var callable */ private $clock;

    /**
     * @param array<string,mixed> $cfg dir, base, from, from_name, consent_version, langs, pages, texts[lang], batch?,
     *        endpoint?, max_attempts?, confirm_days?, brand?, accent?
     * @param callable|null $mailer fn(string $to, string $subject, string $html, string $text, ?string $unsubUrl): bool
     */
    public function __construct(array $cfg, ?callable $mailer = null, ?callable $clock = null)
    {
        foreach (['dir', 'base', 'from', 'consent_version', 'langs', 'pages', 'texts'] as $k) {
            if (empty($cfg[$k])) throw new InvalidArgumentException('newsletter: configurazione mancante ' . $k);
        }
        if (!str_starts_with((string)$cfg['base'], 'https://') && !str_starts_with((string)$cfg['base'], 'http://localhost')) throw new InvalidArgumentException('newsletter: base deve essere https');
        $this->cfg = $cfg + ['from_name' => 'Newsletter', 'batch' => 40, 'endpoint' => '/api/newsletter.php', 'max_attempts' => 5, 'confirm_days' => 7, 'brand' => (string)($cfg['from_name'] ?? 'Newsletter'), 'accent' => '#b3261e', 'env' => ''];
        $this->mailer = $mailer ?? [$this, 'phpMail'];
        $this->clock = $clock ?? 'time';
    }

    // ------------------------------------------------------------ infrastruttura

    public function db(): PDO
    {
        if ($this->pdo) return $this->pdo;
        if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) throw new RuntimeException('sqlite non disponibile');
        $dir = (string)$this->cfg['dir'];
        if (!is_dir($dir) && !@mkdir($dir, 0700, true)) throw new RuntimeException('cartella privata');
        $pdo = new PDO('sqlite:' . $dir . '/newsletter.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $pdo->exec('PRAGMA journal_mode=WAL');
        foreach (self::SCHEMA as $sql) $pdo->exec($sql);
        return $this->pdo = $pdo;
    }

    private function time(): int { return (int)($this->clock)(); }
    public function now(): string { return gmdate('Y-m-d\TH:i:s\Z', $this->time()); }

    public function ipHash(string $ip): string
    {
        $saltFile = $this->cfg['dir'] . '/newsletter.salt';
        if (!is_file($saltFile)) { @file_put_contents($saltFile, bin2hex(random_bytes(16))); @chmod($saltFile, 0600); }
        return hash('sha256', (string)@file_get_contents($saltFile) . '|' . $ip);
    }

    /** Chiave per invio e statistiche (file 0600 nella cartella privata, scritto dal workflow di pubblicazione). */
    public function authorized(mixed $given): bool
    {
        $f = $this->cfg['dir'] . '/newsletter.key';
        $key = is_file($f) ? trim((string)file_get_contents($f)) : '';
        return strlen($key) >= 32 && is_string($given) && hash_equals($key, $given);
    }

    public function lang(mixed $l): string
    {
        return is_string($l) && in_array($l, $this->cfg['langs'], true) ? $l : (string)$this->cfg['langs'][0];
    }

    /** @return array<string,string> */
    public function text(string $lang): array
    {
        return $this->cfg['texts'][$lang] ?? $this->cfg['texts'][$this->cfg['langs'][0]];
    }

    public function pageUrl(string $lang, string $state): string
    {
        $pages = $this->cfg['pages'];
        return $this->cfg['base'] . ($pages[$lang] ?? reset($pages)) . '?stato=' . rawurlencode($state);
    }

    public function endpointUrl(string $action, string $token): string
    {
        return $this->cfg['base'] . $this->cfg['endpoint'] . '?action=' . $action . '&t=' . $token;
    }

    // ------------------------------------------------------------ iscrizione e consenso

    /**
     * Iscrizione: salva "pending" e invia l'email di conferma. Stati: inviata, email, consenso, troppe, errore.
     * Il controllo antispam (Turnstile) lo fa il chiamante prima di questo metodo.
     * @return array{0:int,1:string} codice HTTP, stato
     */
    public function subscribe(array $post, string $ip): array
    {
        $pdo = $this->db();
        if (!empty($post['website'])) return [200, 'inviata']; // trappola: i robot ricevono la stessa risposta
        $email = strtolower(trim((string)($post['email'] ?? '')));
        $lang = $this->lang($post['lang'] ?? '');
        $source = substr((string)preg_replace('/[^a-z0-9:_-]/i', '', (string)($post['source'] ?? 'sito')), 0, 60);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) return [422, 'email'];
        if (($post['consent'] ?? '') !== '1') return [422, 'consenso'];
        $ipHash = $this->ipHash($ip);
        $pdo->prepare('DELETE FROM attempts WHERE at < ?')->execute([$this->time() - 3600]);
        $n = $pdo->prepare('SELECT COUNT(*) FROM attempts WHERE ip_hash = ?'); $n->execute([$ipHash]);
        if ((int)$n->fetchColumn() >= (int)$this->cfg['max_attempts']) return [429, 'troppe'];
        $pdo->prepare('INSERT INTO attempts (ip_hash, at) VALUES (?, ?)')->execute([$ipHash, $this->time()]);

        $row = $pdo->prepare('SELECT * FROM subscribers WHERE email = ?'); $row->execute([$email]); $s = $row->fetch();
        if ($s && $s['status'] === 'confirmed') return [200, 'inviata']; // nessuna rivelazione di chi è già iscritto
        $token = bin2hex(random_bytes(24));
        $now = $this->now();
        $cv = (string)$this->cfg['consent_version'];
        if ($s) {
            $pdo->prepare('UPDATE subscribers SET lang=?, status=\'pending\', token=?, source=?, consent_version=?, consent_at=?, consent_ip_hash=?, unsubscribed_at=NULL, updated_at=? WHERE id=?')
                ->execute([$lang, $token, $source, $cv, $now, $ipHash, $now, $s['id']]);
        } else {
            $pdo->prepare('INSERT INTO subscribers (email, lang, status, token, source, consent_version, consent_at, consent_ip_hash, created_at, updated_at) VALUES (?, ?, \'pending\', ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$email, $lang, $token, $source, $cv, $now, $ipHash, $now, $now]);
        }
        $t = $this->text($lang);
        $url = $this->endpointUrl('confirm', $token);
        $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $inner = '<p>' . $h($t['hello']) . '</p><p>' . $h($t['body']) . '</p>'
            . '<p style="margin:24px 0"><a href="' . $h($url) . '" style="background:' . $h((string)$this->cfg['accent']) . ';color:#fff;text-decoration:none;padding:12px 20px;border-radius:8px;font-weight:bold;display:inline-block">' . $h($t['button']) . '</a></p>'
            . '<p style="font-size:13px;color:#6b625a">' . $h($t['ignore']) . '</p>';
        $ok = ($this->mailer)($email, $t['subject'], $this->layout($lang, $inner, $h($t['footer'])), $t['hello'] . "\n\n" . $t['body'] . "\n\n" . $url . "\n\n" . $t['ignore'] . "\n\n" . $t['footer'], null);
        return $ok ? [200, 'inviata'] : [500, 'errore'];
    }

    /** @return array{0:string,1:string} lingua, stato (confermata|scaduto) */
    public function confirm(string $token): array
    {
        $pdo = $this->db();
        $q = $pdo->prepare('SELECT * FROM subscribers WHERE token = ?'); $q->execute([$token]); $s = $q->fetch();
        if (!$s || $token === '') return [(string)$this->cfg['langs'][0], 'scaduto'];
        if ($s['status'] === 'pending' && strtotime($s['updated_at']) < $this->time() - (int)$this->cfg['confirm_days'] * 86400) return [$s['lang'], 'scaduto'];
        if ($s['status'] !== 'confirmed') $pdo->prepare('UPDATE subscribers SET status=\'confirmed\', confirmed_at=?, updated_at=? WHERE id=?')->execute([$this->now(), $this->now(), $s['id']]);
        return [$s['lang'], 'confermata'];
    }

    /** Cancellazione con il token dei link (anche one-click RFC 8058). @return string lingua dell'iscritto */
    public function unsubscribe(string $token): string
    {
        $pdo = $this->db();
        $q = $pdo->prepare('SELECT * FROM subscribers WHERE token = ?'); $q->execute([$token]); $s = $q->fetch();
        if ($s && $token !== '' && $s['status'] !== 'unsubscribed') $pdo->prepare('UPDATE subscribers SET status=\'unsubscribed\', unsubscribed_at=?, updated_at=? WHERE id=?')->execute([$this->now(), $this->now(), $s['id']]);
        return $s['lang'] ?? (string)$this->cfg['langs'][0];
    }

    /** Cancellazione dal pannello su richiesta dell'interessato. @return bool true se l'indirizzo era presente */
    public function unsubscribeEmail(string $email): bool
    {
        $email = strtolower(trim($email));
        $q = $this->db()->prepare('UPDATE subscribers SET status=\'unsubscribed\', unsubscribed_at=?, updated_at=? WHERE email=? AND status<>\'unsubscribed\'');
        $q->execute([$this->now(), $this->now(), $email]);
        return $q->rowCount() === 1;
    }

    // ------------------------------------------------------------ statistiche e invio

    /** @return array<string,mixed> */
    public function stats(): array
    {
        $pdo = $this->db();
        return [
            'counts' => $pdo->query('SELECT status, COUNT(*) n FROM subscribers GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR),
            'confirmed_by_lang' => $pdo->query('SELECT lang, COUNT(*) n FROM subscribers WHERE status=\'confirmed\' GROUP BY lang')->fetchAll(PDO::FETCH_KEY_PAIR),
            'last_send' => $pdo->query('SELECT subject, recipients, at FROM sends WHERE test=0 ORDER BY id DESC LIMIT 1')->fetch() ?: null,
        ];
    }

    /** @return list<array<string,mixed>> */
    public function sends(int $limit = 20): array
    {
        return $this->db()->query('SELECT subject, recipients, test, at FROM sends ORDER BY id DESC LIMIT ' . max(1, min(200, $limit)))->fetchAll();
    }

    /**
     * Invio a blocchi agli iscritti confermati. $in: {subject:{lang}, html:{lang}, text?:{lang}, offset?, test?, test_to?, test_lang?}
     * @return array{code:int,body:array<string,mixed>}
     */
    public function send(array $in): array
    {
        $first = (string)$this->cfg['langs'][0];
        if (empty($in['subject'][$first]) || empty($in['html'][$first])) return ['code' => 422, 'body' => ['error' => "servono subject.$first e html.$first"]];
        $pdo = $this->db();
        $offset = max(0, (int)($in['offset'] ?? 0));
        $batch = (int)$this->cfg['batch'];
        $test = !empty($in['test']);
        $list = $test
            ? [['email' => (string)($in['test_to'] ?? $this->cfg['from']), 'lang' => (string)($in['test_lang'] ?? $first), 'token' => 'test']]
            : $pdo->query('SELECT email, lang, token FROM subscribers WHERE status=\'confirmed\' ORDER BY id LIMIT ' . $batch . ' OFFSET ' . $offset)->fetchAll();
        $sent = 0; $failed = 0;
        $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        // UTM automatici sui link al sito: ogni invio è una campagna riconoscibile in Analytics (TPS SEO Manager)
        $campaign = self::campaignSlug((string)($in['campaign'] ?? ''), (string)$in['subject'][$first], substr($this->now(), 0, 10));
        foreach ($list as $r) {
            $l = isset($in['subject'][$r['lang']], $in['html'][$r['lang']]) ? $r['lang'] : $first;
            $t = $this->text($l);
            $unsub = $this->endpointUrl('unsubscribe', $r['token']);
            $footer = $h($t['footer']) . '<br><a href="' . $h($unsub) . '" style="color:#6b625a">' . $h($t['unsub']) . '</a>';
            $text = ($in['text'][$l] ?? strip_tags((string)$in['html'][$l])) . "\n\n" . $t['footer'] . "\n" . $t['unsub'] . ': ' . $unsub;
            $body = self::withUtm((string)$in['html'][$l], (string)parse_url((string)$this->cfg['base'], PHP_URL_HOST), $campaign);
            ($this->mailer)($r['email'], (string)$in['subject'][$l], $this->layout($l, $body, $footer), $text, $unsub) ? $sent++ : $failed++;
        }
        $total = (int)$pdo->query('SELECT COUNT(*) FROM subscribers WHERE status=\'confirmed\'')->fetchColumn();
        $next = $test ? null : ($offset + count($list) < $total ? $offset + count($list) : null);
        if ($test || $next === null) $pdo->prepare('INSERT INTO sends (subject, recipients, test, at) VALUES (?, ?, ?, ?)')->execute([(string)$in['subject'][$first], $test ? $sent : $total, $test ? 1 : 0, $this->now()]);
        return ['code' => 200, 'body' => ['sent' => $sent, 'failed' => $failed, 'total' => $total, 'next_offset' => $next]];
    }

    // ------------------------------------------------------------ email

    /** Nome della campagna: quello dato, altrimenti data + oggetto (minuscolo, trattini). */
    public static function campaignSlug(string $given, string $subject, string $date): string
    {
        $base = $given !== '' ? $given : $date . '-' . $subject;
        $slug = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower((string)iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $base))), '-');
        return substr($slug !== '' ? $slug : 'newsletter', 0, 60);
    }

    /** Aggiunge utm_source=newsletter, utm_medium=email, utm_campaign ai link verso il sito (non tocca quelli che hanno già utm_). */
    public static function withUtm(string $html, string $host, string $campaign): string
    {
        $bare = preg_replace('/^www\./', '', strtolower($host));
        if ($bare === '') return $html;
        return (string)preg_replace_callback('/href="(https?:\/\/(?:www\.)?' . preg_quote($bare, '/') . '(?:[\/?#][^"]*)?)"/i', static function (array $m) use ($campaign): string {
            $url = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
            if (str_contains($url, 'utm_') || str_contains($url, '/backend') || str_contains($url, 'action=unsubscribe')) return $m[0];
            $frag = '';
            if (($p = strpos($url, '#')) !== false) { $frag = substr($url, $p); $url = substr($url, 0, $p); }
            $url .= (str_contains($url, '?') ? '&' : '?') . 'utm_source=newsletter&utm_medium=email&utm_campaign=' . rawurlencode($campaign);
            return 'href="' . htmlspecialchars($url . $frag, ENT_QUOTES, 'UTF-8') . '"';
        }, $html);
    }

    public function layout(string $lang, string $inner, string $footer): string
    {
        $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        return '<!doctype html><html lang="' . $h($lang) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
            . '<body style="margin:0;background:#f5efe4;font-family:Arial,Helvetica,sans-serif;color:#1d1a17">'
            . '<div style="max-width:600px;margin:0 auto;padding:24px">'
            . '<p style="font-size:22px;font-weight:bold;color:' . $h((string)$this->cfg['accent']) . ';margin:0 0 16px">' . $h((string)$this->cfg['brand']) . '</p>'
            . '<div style="background:#fff;border-radius:12px;padding:24px;line-height:1.55">' . $inner . '</div>'
            . '<p style="font-size:12px;color:#6b625a;margin-top:16px">' . $footer . '</p></div></body></html>';
    }

    private static function mime(string $s): string { return '=?UTF-8?B?' . base64_encode($s) . '?='; }

    /** Invio con mail() di PHP (nessun fornitore esterno). Intestazioni List-Unsubscribe per la cancellazione con un clic. */
    public function phpMail(string $to, string $subject, string $html, string $text, ?string $unsubUrl = null): bool
    {
        $from = (string)$this->cfg['from'];
        if (preg_match('/[\r\n]/', $to . $from . (string)$unsubUrl)) return false;
        $boundary = 'tps' . bin2hex(random_bytes(8));
        $headers = [
            'From: ' . self::mime((string)$this->cfg['from_name']) . ' <' . $from . '>',
            'Reply-To: ' . $from,
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];
        if ($unsubUrl) {
            $headers[] = 'List-Unsubscribe: <' . $unsubUrl . '>, <mailto:' . $from . '?subject=unsubscribe>';
            $headers[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
        }
        $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text))
            . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html))
            . "--$boundary--\r\n";
        return mail($to, self::mime($subject), $body, implode("\r\n", $headers), '-f' . $from);
    }
}
