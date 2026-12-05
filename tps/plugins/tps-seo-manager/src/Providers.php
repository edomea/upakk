<?php
declare(strict_types=1);
/**
 * TPS SEO Manager — fornitori gratuiti oltre a Google Search Console:
 *  - Bing Webmaster Tools API (chiave API): clic, impressioni, ricerche e pagine su Bing (motore anche di ChatGPT Search,
 *    Copilot, DuckDuckGo, Ecosia, Yahoo);
 *  - IndexNow: avviso immediato di pagine nuove, cambiate o tolte a Bing, Yandex, Seznam, Naver;
 *  - PageSpeed Insights API (chiave API Google): punteggi Lighthouse e Core Web Vitals reali (CrUX) da mobile.
 * Il trasporto HTTP è quello del plugin (iniettabile nei test): callable(metodo, url, intestazioni, corpo) → [stato, corpo].
 */

final class TpsSeoBing
{
    private const API = 'https://ssl.bing.com/webmaster/api.svc/json/';

    public function __construct(private readonly string $apiKey, private readonly string $siteUrl, private readonly mixed $http) {}

    /** Data .NET JSON ("/Date(1733270400000-0800)/") → Y-m-d. */
    public static function day(string $d): ?string
    {
        if (!preg_match('/Date\((-?\d+)/', $d, $m)) return null;
        return gmdate('Y-m-d', intdiv((int)$m[1], 1000));
    }

    /** JSON di Bing: toglie l'eventuale BOM UTF-8 in testa. */
    private static function json(string $raw): mixed
    {
        return json_decode(str_starts_with($raw, "\xEF\xBB\xBF") ? substr($raw, 3) : $raw, true);
    }

    private function get(string $method): array
    {
        [$code, $raw] = ($this->http)('GET', self::API . $method . '?siteUrl=' . rawurlencode($this->siteUrl) . '&apikey=' . rawurlencode($this->apiKey), ['Accept: application/json'], '');
        $j = self::json((string)$raw);
        if ($code !== 200 || !is_array($j)) {
            $msg = is_array($j) ? (string)($j['Message'] ?? $j['ErrorCode'] ?? '') : '';
            throw new RuntimeException('Bing ' . $method . ': HTTP ' . $code . ($msg !== '' ? ' — ' . mb_substr($msg, 0, 200) : ''));
        }
        return is_array($j['d'] ?? null) ? $j['d'] : [];
    }

    /** Siti dell'account (per verificare chiave e indirizzo). @return list<string> */
    public function sites(): array
    {
        [$code, $raw] = ($this->http)('GET', self::API . 'GetUserSites?apikey=' . rawurlencode($this->apiKey), ['Accept: application/json'], '');
        $j = self::json((string)$raw);
        if ($code !== 200 || !is_array($j)) {
            $msg = is_array($j) ? (string)($j['Message'] ?? $j['ErrorCode'] ?? '') : mb_substr(trim(strip_tags((string)$raw)), 0, 160);
            throw new RuntimeException($code === 0 ? 'Bing non raggiungibile dal server (' . $msg . ')' : 'Bing: chiave non accettata (HTTP ' . $code . ($msg !== '' ? ' — ' . $msg : '') . ')');
        }
        return array_values(array_map(fn($s) => (string)($s['Url'] ?? ''), (array)($j['d'] ?? [])));
    }

    /** Scarica totali giornalieri, ricerche e pagine; sostituisce i dati Bing salvati. @return array{days:int,queries:int,pages:int} */
    public function sync(TpsSeoDb $db): array
    {
        $days = $this->get('GetRankAndTrafficStats');
        $queries = $this->get('GetQueryStats');
        $pages = $this->get('GetPageStats');
        $db->pdo->beginTransaction();
        try {
            $db->exec('DELETE FROM ' . $db->t('bing_rows'));
            foreach ($days as $r) {
                $d = self::day((string)($r['Date'] ?? ''));
                if ($d !== null) $db->put('bing_days', ['day' => $d], ['clicks' => (int)($r['Clicks'] ?? 0), 'impressions' => (int)($r['Impressions'] ?? 0)]);
            }
            $ins = $db->pdo->prepare('INSERT INTO ' . $db->t('bing_rows') . ' (day,kind,k,clicks,impressions,position) VALUES (?,?,?,?,?,?)');
            foreach (['q' => $queries, 'p' => $pages] as $kind => $list) foreach ($list as $r) {
                $d = self::day((string)($r['Date'] ?? ''));
                $k = (string)($r['Query'] ?? '');
                if ($d === null || $k === '') continue;
                $ins->execute([$d, $kind, mb_substr($kind === 'q' ? mb_strtolower($k) : $k, 0, 400), (int)($r['Clicks'] ?? 0), (int)($r['Impressions'] ?? 0), round((float)($r['AvgImpressionPosition'] ?? 0), 2)]);
            }
            $db->pdo->commit();
        } catch (Throwable $e) { $db->pdo->rollBack(); throw $e; }
        return ['days' => count($days), 'queries' => count($queries), 'pages' => count($pages)];
    }
}

final class TpsSeoIndexNow
{
    public const ENDPOINT = 'https://api.indexnow.org/IndexNow';

    public static function validKey(string $k): bool { return (bool)preg_match('/^[A-Za-z0-9-]{8,128}$/D', $k); }

    /** Il file della chiave deve stare nella radice del sito e contenere la chiave. */
    public static function keyFileOk(string $docroot, string $key): bool
    {
        $f = rtrim($docroot, '/') . '/' . $key . '.txt';
        return self::validKey($key) && is_file($f) && trim((string)file_get_contents($f)) === $key;
    }

    /** Invia fino a 10.000 indirizzi. @param list<string> $urls */
    public static function submit(callable $http, string $host, string $key, array $urls): int
    {
        if (!$urls) return 0;
        $body = json_encode(['host' => $host, 'key' => $key, 'keyLocation' => 'https://' . $host . '/' . $key . '.txt', 'urlList' => array_values(array_slice($urls, 0, 10000))], JSON_UNESCAPED_SLASHES);
        [$code, $raw] = $http('POST', self::ENDPOINT, ['Content-Type: application/json; charset=utf-8'], (string)$body);
        if ($code !== 200 && $code !== 202) throw new RuntimeException('IndexNow: HTTP ' . $code . ' ' . mb_substr(trim(strip_tags($raw)), 0, 160));
        return count($urls);
    }

    /**
     * Confronta l'impronta delle pagine con l'ultima inviata. @param array<string,string> $now url => impronta
     * @return array{changed:list<string>,removed:list<string>}
     */
    public static function diff(array $now, array $before): array
    {
        $changed = [];
        foreach ($now as $u => $h) if (($before[$u] ?? null) !== $h) $changed[] = $u;
        return ['changed' => $changed, 'removed' => array_values(array_diff(array_keys($before), array_keys($now)))];
    }
}

final class TpsSeoPsi
{
    private const API = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

    public function __construct(private readonly string $apiKey, private readonly mixed $http) {}

    /** Misura una pagina (mobile). @return array<string,float|int|string|null> */
    public function run(string $url, string $strategy = 'mobile'): array
    {
        $q = 'url=' . rawurlencode($url) . '&strategy=' . $strategy . '&locale=it&key=' . rawurlencode($this->apiKey);
        foreach (['performance', 'seo', 'accessibility', 'best-practices'] as $c) $q .= '&category=' . $c;
        [$code, $raw] = ($this->http)('GET', self::API . '?' . $q, ['Accept: application/json'], '');
        $j = json_decode($raw, true);
        if ($code !== 200 || !is_array($j)) throw new RuntimeException('PageSpeed: HTTP ' . $code . ' ' . mb_substr((string)(is_array($j) ? ($j['error']['message'] ?? '') : ''), 0, 200));
        $lh = $j['lighthouseResult'] ?? [];
        $cat = fn(string $k) => isset($lh['categories'][$k]['score']) ? (int)round((float)$lh['categories'][$k]['score'] * 100) : null;
        $au = fn(string $k) => isset($lh['audits'][$k]['numericValue']) ? (float)$lh['audits'][$k]['numericValue'] : null;
        $field = $j['loadingExperience']['metrics'] ?? [];
        $fp = fn(string $k) => isset($field[$k]['percentile']) ? (float)$field[$k]['percentile'] : null;
        return [
            'perf' => $cat('performance'), 'seo' => $cat('seo'), 'a11y' => $cat('accessibility'), 'bp' => $cat('best-practices'),
            'lcp' => $au('largest-contentful-paint'), 'cls' => $au('cumulative-layout-shift'), 'tbt' => $au('total-blocking-time'), 'fcp' => $au('first-contentful-paint'),
            'f_lcp' => $fp('LARGEST_CONTENTFUL_PAINT_MS'), 'f_inp' => $fp('INTERACTION_TO_NEXT_PAINT'),
            'f_cls' => ($v = $fp('CUMULATIVE_LAYOUT_SHIFT_SCORE')) === null ? null : $v / 100,
            'f_cat' => (string)($j['loadingExperience']['overall_category'] ?? ''),
        ];
    }

    /** Giudizio Google per una metrica (soglie Core Web Vitals). */
    public static function grade(string $metric, ?float $v): ?string
    {
        if ($v === null) return null;
        $t = ['lcp' => [2500, 4000], 'inp' => [200, 500], 'cls' => [0.1, 0.25], 'tbt' => [200, 600], 'fcp' => [1800, 3000]][$metric] ?? null;
        if (!$t) return null;
        return $v <= $t[0] ? 'good' : ($v <= $t[1] ? 'warning' : 'critical');
    }
}
