<?php
declare(strict_types=1);
/**
 * TPS Social & Ads — client minimo della Graph API / Marketing API di Meta (S1, S4).
 * Solo HTTPS verso graph.facebook.com, timeout brevi, nessun redirect; il token non finisce mai nei messaggi d'errore.
 * Il trasporto è iniettabile: nei test nessuna chiamata di rete.
 */
final class TpsSocialGraphError extends RuntimeException {}

final class TpsSocialGraph
{
    public const BASE = 'https://graph.facebook.com/';

    /** @var Closure(string,string,array):array{0:int,1:string} */
    private Closure $transport;

    public function __construct(private readonly string $version = TpsSocialChannels::META_GRAPH_VERSION, ?callable $transport = null)
    {
        $this->transport = $transport !== null ? Closure::fromCallable($transport) : Closure::fromCallable([self::class, 'curl']);
    }

    /** @return array{0:int,1:string} */
    public static function curl(string $method, string $url, array $params): array
    {
        if (!function_exists('curl_init')) throw new TpsSocialGraphError('cURL non disponibile sul server');
        $ch = curl_init();
        $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 40,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_USERAGENT => 'TPS-Social-Ads/0.2'];
        if ($method === 'GET') $opts[CURLOPT_URL] = $url . '?' . http_build_query($params);
        else { $opts[CURLOPT_URL] = $url; $opts[CURLOPT_POST] = true; $opts[CURLOPT_POSTFIELDS] = http_build_query($params); }
        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($body === false) throw new TpsSocialGraphError('rete: ' . mb_substr($err, 0, 120));
        return [$status, (string)$body];
    }

    /** Chiamata alla Graph API. Array e oggetti nei parametri vengono inviati come JSON (come vuole Meta). */
    public function call(string $method, string $path, array $params, string $token): array
    {
        if (!preg_match('~^[A-Za-z0-9_/.-]{1,200}$~D', $path) || str_contains($path, '..')) throw new TpsSocialGraphError('percorso non valido');
        foreach ($params as $k => $v) if (is_array($v)) $params[$k] = json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $params['access_token'] = $token;
        [$status, $body] = ($this->transport)($method, self::BASE . $this->version . '/' . ltrim($path, '/'), $params);
        $data = json_decode($body, true);
        if (!is_array($data)) throw new TpsSocialGraphError("risposta non valida da Meta (HTTP $status)");
        if ($status >= 400 || isset($data['error'])) {
            $e = (array)($data['error'] ?? []);
            $msg = (string)($e['error_user_msg'] ?? $e['message'] ?? 'errore');
            $msg = str_replace($token, '[token]', $msg);
            throw new TpsSocialGraphError('Meta: ' . mb_substr($msg, 0, 240) . (isset($e['code']) ? ' (codice ' . (int)$e['code'] . (isset($e['error_subcode']) ? '/' . (int)$e['error_subcode'] : '') . ')' : '') . " [HTTP $status]");
        }
        return $data;
    }

    public function get(string $path, array $params, string $token): array { return $this->call('GET', $path, $params, $token); }
    public function post(string $path, array $params, string $token): array { return $this->call('POST', $path, $params, $token); }

    /** Token della Pagina a partire dal token dell'utente di sistema (per pubblicare come Pagina). */
    public function pageToken(string $pageId, string $systemToken): string
    {
        $r = $this->get($pageId, ['fields' => 'access_token,name'], $systemToken);
        $t = (string)($r['access_token'] ?? '');
        return $t !== '' ? $t : $systemToken;
    }
}
