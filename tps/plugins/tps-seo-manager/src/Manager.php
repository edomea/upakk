<?php
declare(strict_types=1);
/**
 * TPS SEO Manager — impostazioni, segreti e lavori (log del server, Search Console, indicizzazione, salute del sito).
 * File nella cartella privata del plugin (fuori dal sito, 0600):
 *   settings.json  impostazioni non segrete
 *   gsc.key.enc    JSON dell'account di servizio Google, cifrato (chiave derivata da app.key del Core)
 *   log-state.json posizione di lettura del log
 *   health.json    ultimo controllo della salute del sito
 *   salts/         sali del giorno per i visitatori unici (cancellati dopo due giorni)
 */
final class TpsSeoManager
{
    /** Versione delle regole di conteggio del traffico: se cambia, i conteggi si ricalcolano dal log. */
    public const TRAFFIC_VERSION = 2;

    public const DEFAULTS = ['host' => '', 'log_path' => '', 'timezone' => 'Europe/Rome', 'docroot' => '', 'property' => '', 'langs' => 'it,en,pl', 'inspect_per_day' => 40];

    /** @var callable */ private $http;

    public function __construct(public readonly TpsSeoDb $db, public readonly string $dataDir, private readonly string $pluginDir, ?callable $http = null)
    {
        $this->http = $http ?? TpsSeoGsc::curl();
        if (!is_dir($dataDir) && !mkdir($dataDir, 0700, true) && !is_dir($dataDir)) throw new RuntimeException('cartella dati del plugin');
    }

    // ------------------------------------------------------------------ impostazioni

    public function settings(): array
    {
        $f = $this->dataDir . '/settings.json';
        $s = is_file($f) ? json_decode((string)file_get_contents($f), true) : [];
        $s = array_replace(self::DEFAULTS, is_array($s) ? $s : []);
        if ($s['host'] === '') $s['host'] = self::detectHost();
        if ($s['docroot'] === '') $s['docroot'] = dirname($this->pluginDir, 3); // backend/plugins/<id> → cartella del sito
        if ($s['property'] === '' && $s['host'] !== '') $s['property'] = 'sc-domain:' . preg_replace('/^www\./', '', $s['host']);
        return $s;
    }

    public function saveSettings(array $in): void
    {
        $cur = is_file($this->dataDir . '/settings.json') ? (array)json_decode((string)file_get_contents($this->dataDir . '/settings.json'), true) : [];
        $clean = [];
        if (isset($in['host'])) { $h = strtolower(trim((string)$in['host'])); if ($h !== '' && !preg_match('/^[a-z0-9.-]{3,190}$/D', $h)) throw new InvalidArgumentException('Host non valido.'); $clean['host'] = $h; }
        if (isset($in['log_path'])) { $p = trim((string)$in['log_path']); if ($p !== '' && (!str_starts_with($p, '/') || str_contains($p, '..'))) throw new InvalidArgumentException('Percorso del log non valido.'); $clean['log_path'] = $p; }
        if (isset($in['timezone'])) { $tz = trim((string)$in['timezone']); if (!in_array($tz, timezone_identifiers_list(), true)) throw new InvalidArgumentException('Fuso orario non valido.'); $clean['timezone'] = $tz; }
        if (isset($in['docroot'])) { $d = trim((string)$in['docroot']); if ($d !== '' && (!str_starts_with($d, '/') || str_contains($d, '..') || !is_dir($d))) throw new InvalidArgumentException('Cartella del sito non valida.'); $clean['docroot'] = $d; }
        if (isset($in['property'])) { $p = trim((string)$in['property']); if ($p !== '' && !preg_match('#^(sc-domain:[a-z0-9.-]+|https://[a-z0-9.-]+/)$#D', $p)) throw new InvalidArgumentException('Proprietà non valida: sc-domain:dominio oppure https://host/.'); $clean['property'] = $p; }
        if (isset($in['langs'])) { $l = strtolower(preg_replace('/\s+/', '', (string)$in['langs'])); if (!preg_match('/^[a-z]{2}(,[a-z]{2}){0,9}$/D', $l)) throw new InvalidArgumentException('Lingue non valide.'); $clean['langs'] = $l; }
        if (isset($in['inspect_per_day'])) $clean['inspect_per_day'] = max(0, min(500, (int)$in['inspect_per_day']));
        $this->writeJson('settings.json', array_replace($cur, $clean));
    }

    public static function detectHost(): string
    {
        if (defined('WEB_CORE_ENVIRONMENT') && function_exists('webCoreHost')) { try { return (string)webCoreHost(WEB_CORE_ENVIRONMENT); } catch (Throwable) {} }
        return (string)preg_replace('/:\d+$/', '', strtolower((string)($_SERVER['HTTP_HOST'] ?? '')));
    }

    public function ownHosts(): array
    {
        $h = $this->settings()['host'];
        $bare = preg_replace('/^www\./', '', $h);
        return array_values(array_unique(array_filter([$h, $bare, 'www.' . $bare])));
    }

    public function base(): string { return 'https://' . $this->settings()['host']; }

    /** Home dell'account (per ~/access-logs): la cartella privata è ~/<progetto>-private/<ambiente>. */
    public function home(): string
    {
        $h = getenv('HOME');
        if (is_string($h) && $h !== '' && is_dir($h . '/access-logs')) return $h;
        return dirname($this->dataDir, 4);
    }

    public function logPath(): ?string
    {
        $p = $this->settings()['log_path'];
        if ($p !== '') return $p;
        return TpsSeoAccessLog::candidates($this->home(), $this->settings()['host'])[0] ?? null;
    }

    // ------------------------------------------------------------------ chiave Google

    private function secretKey(): string
    {
        $app = dirname($this->dataDir, 2) . '/app.key';
        if (is_file($app) && is_readable($app)) return sodium_crypto_generichash('tps-seo-manager:gsc:' . file_get_contents($app), '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
        $f = $this->dataDir . '/local.key';
        if (!is_file($f)) { file_put_contents($f, random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES), LOCK_EX); @chmod($f, 0600); }
        return (string)file_get_contents($f);
    }

    public function saveGscKey(string $json): array
    {
        $k = TpsSeoGsc::parseKey($json);
        $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        file_put_contents($this->dataDir . '/gsc.key.enc', base64_encode($n . sodium_crypto_secretbox(json_encode($k), $n, $this->secretKey())), LOCK_EX);
        @chmod($this->dataDir . '/gsc.key.enc', 0600);
        return $k;
    }

    public function removeGscKey(): void { @unlink($this->dataDir . '/gsc.key.enc'); }

    public function gscKey(): ?array
    {
        $f = $this->dataDir . '/gsc.key.enc';
        if (!is_file($f)) return null;
        $raw = base64_decode((string)file_get_contents($f), true);
        if ($raw === false || strlen($raw) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) return null;
        $p = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $this->secretKey());
        $k = $p === false ? null : json_decode($p, true);
        return is_array($k) ? $k : null;
    }

    public function gscWith(array $key): TpsSeoGsc { return new TpsSeoGsc($key, $this->settings()['property'], $this->http); }

    public function gsc(): ?TpsSeoGsc
    {
        $k = $this->gscKey();
        return $k ? new TpsSeoGsc($k, $this->settings()['property'], $this->http) : null;
    }

    // ------------------------------------------------------------------ lavori

    public function now(): string { return gmdate('Y-m-d H:i:s'); }
    public function today(): string { return (new DateTimeImmutable('now', new DateTimeZone($this->settings()['timezone'])))->format('Y-m-d'); }

    /** Lavoro avviato dal pannello: al massimo 20 secondi, poi il resto lo fa il cron (il server web chiude le richieste lunghe). */
    public const MANUAL_SECONDS = 20;
    public const MANUAL_INSPECT = 8;

    /** Esegue un lavoro registrandone l'esito. $deadline (microtime) per i lavori avviati dal pannello. */
    public function job(string $name, ?float $deadline = null): string
    {
        try {
            $msg = match ($name) {
                'log' => $this->jobLog(),
                'gsc' => $this->jobGsc(),
                'inspect' => $this->jobInspect($deadline),
                'health' => $this->jobHealth(),
                default => throw new InvalidArgumentException('lavoro sconosciuto'),
            };
            $this->db->logRun($name, true, $msg, $this->now());
            return $msg;
        } catch (Throwable $e) {
            $msg = mb_substr($e->getMessage(), 0, 400);
            $this->db->logRun($name, false, $msg, $this->now());
            throw $e;
        }
    }

    private function jobLog(): string
    {
        $file = $this->logPath();
        if ($file === null) throw new RuntimeException('log del sito non trovato in ~/access-logs: impostare il percorso nel pannello tecnico');
        $state = $this->readJson('log-state.json');
        $rebuilt = false;
        if (($state['v'] ?? 1) < self::TRAFFIC_VERSION) {
            // regole di conteggio cambiate (0.4.0: visite della squadra escluse): si ricalcola tutto rileggendo il log da capo
            foreach (['daily', 'vis', 'pages', 'sources', 'dims', 'bots', 'botpages', 'notfound'] as $t) $this->db->exec('DELETE FROM ' . $this->db->t($t));
            $state = []; $rebuilt = true;
        }
        $s = $this->settings();
        $r = (new TpsSeoAccessLog($this->db, $this->ownHosts(), $s['timezone'], $this->dataDir . '/salts'))->ingest($file, $state);
        $this->writeJson('log-state.json', $r['state'] + ['read_at' => $this->now(), 'v' => self::TRAFFIC_VERSION]);
        return sprintf('%s: %d righe lette, %d visualizzazioni di pagine, %d richieste di bot, %d visite della squadra escluse%s', basename($file), $r['lines'], $r['views'], $r['bots'], $r['staff'],
            $rebuilt ? ' (conteggi ricalcolati da capo)' : ($r['rotated'] ? ' (file nuovo o ruotato: letto dall\'inizio)' : ''));
    }

    private function jobGsc(): string
    {
        $g = $this->gsc();
        if (!$g) return 'Search Console non collegato: nessun dato scaricato';
        $last = (string)($this->db->one('SELECT MAX(day) FROM ' . $this->db->t('gsc_days')) ?: '');
        $today = new DateTimeImmutable($this->today());
        // primo giro: 16 mesi (massimo di Google); poi gli ultimi 5 giorni, che Google ancora aggiorna
        $from = $last === '' ? $today->modify('-480 days') : min(new DateTimeImmutable($last), $today->modify('-1 day'))->modify('-4 days');
        $r = $g->sync($this->db, $from->format('Y-m-d'), $today->modify('-1 day')->format('Y-m-d'));
        // dati più vecchi di 16 mesi: fuori
        $old = $today->modify('-490 days')->format('Y-m-d');
        foreach (['gsc_days', 'gsc_rows', 'gsc_dims'] as $t) $this->db->exec('DELETE FROM ' . $this->db->t($t) . ' WHERE day<?', [$old]);
        return sprintf('Search Console %s → %s: %d giorni, %d righe ricerca/pagina', $from->format('Y-m-d'), $today->modify('-1 day')->format('Y-m-d'), $r['days'], $r['rows']);
    }

    private function jobInspect(?float $deadline = null): string
    {
        $g = $this->gsc();
        if (!$g) return 'Search Console non collegato: indicizzazione non controllata';
        $urls = $this->readJson('health.json')['urls'] ?? [];
        if (!$urls) $urls = (new TpsSeoHealth($this->settings()['docroot'], $this->base()))->sitemapUrls();
        $done = [];
        foreach ($this->db->rows('SELECT url, checked_at FROM ' . $this->db->t('gsc_index')) as $r) $done[$r['url']] = $r['checked_at'];
        usort($urls, fn($a, $b) => ($done[$a] ?? '') <=> ($done[$b] ?? '')); // prima mai controllati, poi i più vecchi
        $n = 0; $errors = 0;
        $limit = (int)$this->settings()['inspect_per_day'];
        if ($deadline !== null) $limit = min($limit, self::MANUAL_INSPECT);
        $stopped = false;
        foreach (array_slice($urls, 0, $limit) as $url) {
            if ($deadline !== null && microtime(true) > $deadline) { $stopped = true; break; }
            try {
                $r = $g->inspect($url);
                $this->db->put('gsc_index', ['uh' => sha1($url)], ['url' => mb_substr($url, 0, 400), 'verdict' => mb_substr($r['verdict'], 0, 20), 'coverage' => mb_substr($r['coverage'], 0, 120),
                    'last_crawl' => mb_substr($r['last_crawl'], 0, 40), 'google_canonical' => mb_substr($r['google_canonical'], 0, 400), 'checked_at' => $this->now()]);
                $n++;
            } catch (Throwable $e) {
                if (++$errors >= 3) throw $e;
            }
        }
        // indirizzi non più in sitemap: tolti
        if ($urls) {
            $keep = array_flip(array_map('sha1', $urls));
            foreach ($this->db->rows('SELECT uh FROM ' . $this->db->t('gsc_index')) as $r) if (!isset($keep[$r['uh']])) $this->db->exec('DELETE FROM ' . $this->db->t('gsc_index') . ' WHERE uh=?', [$r['uh']]);
        }
        return "Indicizzazione: $n indirizzi controllati" . ($errors ? ", $errors errori" : '') . ($deadline !== null ? ' (dal pannello al massimo ' . self::MANUAL_INSPECT . ': gli altri li controlla il cron di notte)' : '') . ($stopped ? ', fermato per tempo' : '');
    }

    private function jobHealth(): string
    {
        $s = $this->settings();
        if (!is_dir($s['docroot'])) throw new RuntimeException('cartella del sito non trovata');
        $h = (new TpsSeoHealth($s['docroot'], $this->base(), explode(',', $s['langs'])))->run($this->now());
        $this->writeJson('health.json', $h);
        $err = 0;
        foreach ($h['counts'] as $code => $n) if ((TpsSeoHealth::LABELS[$code][1] ?? '') === 'error') $err += $n;
        return sprintf('Salute del sito: %d pagine, %d errori, %d segnalazioni', $h['pages'], $err, array_sum($h['counts']) - $err);
    }

    // ------------------------------------------------------------------ file

    public function readJson(string $name): array
    {
        $f = $this->dataDir . '/' . $name;
        $j = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
        return is_array($j) ? $j : [];
    }

    public function writeJson(string $name, array $data): void
    {
        $f = $this->dataDir . '/' . $name;
        $tmp = $f . '.tmp';
        file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        @chmod($tmp, 0600);
        rename($tmp, $f);
    }
}
