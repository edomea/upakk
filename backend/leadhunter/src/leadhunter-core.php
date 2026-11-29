<?php
declare(strict_types=1);
/**
 * uPakk Lead Hunter — modulo del Core (manifest: ../manifest.json, API twc-plugin-api-1).
 *
 * Ragiona su temi, mercati e community, mai su singole persone. Non fa chiamate di rete:
 * legge la configurazione curata nel repository (markets/topics/communities/manual-signals.json)
 * e le rilevazioni aggregate pubblicate dai workflow GitHub Actions nella cartella privata
 * <private>/leadhunter/ (radar.json, results.json). Vedi docs/lead-hunter.md.
 */

const LH_RADAR_SCHEMA = 'upakk.leadhunter.radar/1';
const LH_RESULTS_SCHEMA = 'upakk.leadhunter.results/1';
const LH_MAX_FILE = 2_000_000;
const LH_STALE_DAYS = 10;

/** Stato e soglie delle fonti: floor evita che 2→4 visite sembri +100%. */
function lhSources(): array
{
    return [
        'wikipedia' => ['label' => 'Wikipedia (visite alle voci)', 'scope' => 'lingua', 'floor' => 30],
        'youtube' => ['label' => 'YouTube Data API (video nuovi per settimana)', 'scope' => 'paese', 'floor' => 5],
        'google_trends_rss' => ['label' => 'Google Trends — Di tendenza ora (RSS)', 'scope' => 'paese', 'floor' => 0],
        'google_trends_api' => ['label' => 'Google Trends API (alpha, su invito)', 'scope' => 'paese', 'floor' => 10],
        'instagram_hashtags' => ['label' => 'Instagram — ricerca hashtag (API ufficiale)', 'scope' => 'globale', 'floor' => 200],
        'tiktok_manual' => ['label' => 'TikTok Creative Center (inserimento manuale)', 'scope' => 'paese', 'floor' => 0],
    ];
}

function lhCommunityVocab(): array
{
    return [
        'kind' => ['ricerca' => 'Ricerca da fare', 'gruppo' => 'Gruppo', 'pagina' => 'Pagina', 'ente' => 'Ente / associazione'],
        'platform' => ['facebook_group' => 'Gruppo Facebook', 'facebook_page' => 'Pagina Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok',
            'whatsapp_community' => 'Community WhatsApp', 'association' => 'Associazione / ente', 'forum' => 'Forum', 'other' => 'Altro'],
        'audience' => ['italiani_estero' => 'Italiani all\'estero', 'calabresi_estero' => 'Calabresi all\'estero', 'appassionati_cucina' => 'Appassionati di cucina italiana',
            'polacchi_italia' => 'Polacchi in Italia', 'calabresi_fuori_regione' => 'Calabresi fuori regione'],
        'promo_policy' => ['sconosciuta' => 'Da leggere', 'vietata' => 'Promozione vietata', 'solo_admin' => 'Solo con permesso admin',
            'giorno_dedicato' => 'Solo nel giorno dedicato', 'consentita' => 'Consentita'],
        'status' => ['da_verificare' => 'Da verificare', 'da_iscriversi' => 'Da iscriversi', 'in_attesa' => 'Iscrizione in attesa',
            'attiva' => 'Attiva', 'esclusa' => 'Esclusa'],
    ];
}

/** @return array<string,mixed> */
function lhReadJson(string $path, int $max = LH_MAX_FILE): array
{
    if (!is_file($path) || is_link($path)) throw new RuntimeException('File non trovato: ' . basename($path));
    $size = filesize($path);
    if ($size === false || $size > $max) throw new RuntimeException('File troppo grande: ' . basename($path));
    $raw = file_get_contents($path);
    if ($raw === false) throw new RuntimeException('File non leggibile: ' . basename($path));
    $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($data)) throw new RuntimeException('JSON non valido: ' . basename($path));
    return $data;
}

function lhSlug(mixed $v): bool
{
    return is_string($v) && preg_match('/^[a-z0-9][a-z0-9-]{1,63}$/D', $v) === 1;
}

function lhText(mixed $v, int $max, bool $nullable = false): ?string
{
    if ($v === null && $nullable) return null;
    if (!is_string($v) || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $v) || mb_strlen($v, 'UTF-8') > $max) throw new InvalidArgumentException('Testo non valido');
    return $v;
}

/**
 * Carica e valida la configurazione curata.
 * @return array{markets:array<string,array>,topics:array<string,array>,communities:list<array>,manual:list<array>}
 */
function lhConfig(string $moduleDir): array
{
    $m = lhReadJson($moduleDir . '/markets.json');
    if (($m['schema'] ?? null) !== 'upakk.leadhunter.markets/1') throw new RuntimeException('markets.json: schema');
    $markets = [];
    foreach ($m['markets'] ?? [] as $row) {
        $code = $row['code'] ?? null;
        if (!is_string($code) || !preg_match('/^[A-Z]{2}$/D', $code) || isset($markets[$code])) throw new RuntimeException('markets.json: codice paese');
        $langs = $row['languages'] ?? null;
        if (!is_array($langs) || $langs === []) throw new RuntimeException("markets.json: lingue $code");
        foreach ($langs as $l) if (!is_string($l) || !preg_match('/^[a-z]{2}$/D', $l)) throw new RuntimeException("markets.json: lingua $code");
        $markets[$code] = ['code' => $code, 'name' => lhText($row['name'] ?? null, 60), 'languages' => array_values($langs)];
    }
    if ($markets === []) throw new RuntimeException('markets.json: nessun mercato');

    $t = lhReadJson($moduleDir . '/topics.json');
    if (($t['schema'] ?? null) !== 'upakk.leadhunter.topics/1') throw new RuntimeException('topics.json: schema');
    $topics = [];
    $hashtags = [];
    foreach ($t['topics'] ?? [] as $row) {
        $id = $row['id'] ?? null;
        if (!lhSlug($id) || isset($topics[$id])) throw new RuntimeException('topics.json: id');
        foreach ($row['hashtags'] ?? [] as $h) {
            if (!is_string($h) || !preg_match('/^[\p{L}\p{N}_]{2,50}$/uD', $h)) throw new RuntimeException("topics.json: hashtag $id");
            $hashtags[mb_strtolower($h, 'UTF-8')] = true;
        }
        $topics[$id] = ['id' => $id, 'label' => lhText($row['label'] ?? null, 80), 'packs' => array_values(array_filter($row['packs'] ?? [], 'lhSlug'))];
    }
    if (count($hashtags) > 25) throw new RuntimeException('topics.json: oltre 25 hashtag (limite Instagram 30 ogni 7 giorni)');

    $c = lhReadJson($moduleDir . '/communities.json');
    if (($c['schema'] ?? null) !== 'upakk.leadhunter.communities/1') throw new RuntimeException('communities.json: schema');
    $communities = [];
    $seen = [];
    foreach ($c['communities'] ?? [] as $row) $communities[] = lhValidateCommunity($row, $markets, $seen);

    $manual = [];
    $ms = lhReadJson($moduleDir . '/manual-signals.json');
    if (($ms['schema'] ?? null) !== 'upakk.leadhunter.manual/1') throw new RuntimeException('manual-signals.json: schema');
    foreach ($ms['signals'] ?? [] as $row) {
        $mk = $row['market'] ?? null;
        if (!is_string($mk) || !isset($markets[$mk])) throw new RuntimeException('manual-signals.json: mercato');
        $date = $row['date'] ?? null;
        if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) throw new RuntimeException('manual-signals.json: data');
        $topic = $row['topic'] ?? null;
        if ($topic !== null && !isset($topics[$topic])) throw new RuntimeException('manual-signals.json: tema');
        $manual[] = ['date' => $date, 'market' => $mk, 'source' => 'tiktok_manual', 'term' => lhText($row['term'] ?? null, 80), 'topic' => $topic, 'note' => lhText($row['note'] ?? '', 200)];
    }
    return ['markets' => $markets, 'topics' => $topics, 'communities' => $communities, 'manual' => $manual];
}

/** @param array<string,bool> $seen */
function lhValidateCommunity(mixed $row, array $markets, array &$seen): array
{
    if (!is_array($row)) throw new RuntimeException('communities.json: voce');
    $id = $row['id'] ?? null;
    if (!lhSlug($id) || isset($seen[$id])) throw new RuntimeException('communities.json: id duplicato o non valido');
    $seen[$id] = true;
    $v = lhCommunityVocab();
    foreach (['kind', 'platform', 'audience', 'promo_policy', 'status'] as $k) {
        if (!isset($v[$k][$row[$k] ?? ''])) throw new RuntimeException("communities.json: $k non valido ($id)");
    }
    if (!isset($markets[$row['country'] ?? ''])) throw new RuntimeException("communities.json: paese ($id)");
    $url = $row['url'] ?? null;
    if ($url !== null) {
        $p = is_string($url) ? parse_url($url) : false;
        if (!is_array($p) || ($p['scheme'] ?? '') !== 'https' || empty($p['host']) || isset($p['user']) || strlen($url) > 300) throw new RuntimeException("communities.json: url ($id)");
    }
    if ($row['kind'] !== 'ricerca' && $url === null && $row['status'] !== 'da_verificare') throw new RuntimeException("communities.json: url mancante ($id)");
    $size = $row['size'] ?? null;
    if ($size !== null && (!is_int($size) || $size < 0 || $size > 50_000_000)) throw new RuntimeException("communities.json: size ($id)");
    foreach (['size_checked_at', 'last_post_at'] as $d) {
        $val = $row[$d] ?? null;
        if ($val !== null && (!is_string($val) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $val))) throw new RuntimeException("communities.json: $d ($id)");
    }
    return [
        'id' => $id, 'name' => lhText($row['name'] ?? null, 120), 'kind' => $row['kind'], 'platform' => $row['platform'],
        'country' => $row['country'], 'city' => lhText($row['city'] ?? null, 60, true), 'audience' => $row['audience'],
        'language' => is_string($row['language'] ?? null) && preg_match('/^[a-z]{2}$/D', $row['language']) ? $row['language'] : 'it',
        'url' => $url, 'size' => $size, 'size_checked_at' => $row['size_checked_at'] ?? null, 'promo_policy' => $row['promo_policy'],
        'status' => $row['status'], 'notes' => lhText($row['notes'] ?? '', 400), 'last_post_at' => $row['last_post_at'] ?? null,
    ];
}

/** Rilevazione pubblicata dal workflow; null se assente. Eccezione se presente ma non valida. */
function lhLoadSnapshot(string $privateDir, array $config): ?array
{
    $path = $privateDir . '/radar.json';
    if (!is_file($path)) return null;
    $s = lhReadJson($path);
    if (($s['schema'] ?? null) !== LH_RADAR_SCHEMA) throw new RuntimeException('radar.json: schema');
    $gen = $s['generated_at'] ?? null;
    if (!is_string($gen) || ($ts = strtotime($gen)) === false) throw new RuntimeException('radar.json: data');
    $sources = lhSources();
    $signals = [];
    foreach ($s['signals'] ?? [] as $row) {
        if (!is_array($row) || !isset($sources[$row['source'] ?? ''], $config['topics'][$row['topic'] ?? ''])) continue;
        $market = $row['market'] ?? null;
        if ($market !== null && !isset($config['markets'][$market])) continue;
        $cur = $row['current'] ?? null;
        $prev = $row['previous'] ?? null;
        if (!(is_int($cur) || is_float($cur)) || !(is_int($prev) || is_float($prev)) || $cur < 0 || $prev < 0) continue;
        $signals[] = ['source' => $row['source'], 'market' => $market, 'lang' => is_string($row['lang'] ?? null) ? substr($row['lang'], 0, 2) : null,
            'topic' => $row['topic'], 'current' => (float)$cur, 'previous' => (float)$prev];
    }
    $mentions = [];
    foreach ($s['mentions'] ?? [] as $row) {
        if (!is_array($row) || !isset($sources[$row['source'] ?? ''], $config['markets'][$row['market'] ?? ''])) continue;
        try {
            $mentions[] = ['source' => $row['source'], 'market' => $row['market'], 'term' => lhText($row['term'] ?? null, 120),
                'topic' => isset($config['topics'][$row['topic'] ?? '']) ? $row['topic'] : null, 'date' => is_string($row['date'] ?? null) ? substr($row['date'], 0, 10) : null];
        } catch (InvalidArgumentException) {
        }
    }
    $status = [];
    foreach ($sources as $k => $_) {
        $st = $s['sources'][$k]['status'] ?? 'not_configured';
        $status[$k] = ['status' => in_array($st, ['ok', 'partial', 'error', 'not_configured', 'pending_access'], true) ? $st : 'error',
            'note' => is_string($s['sources'][$k]['note'] ?? null) ? mb_substr($s['sources'][$k]['note'], 0, 200, 'UTF-8') : ''];
    }
    return ['generated_at' => gmdate('Y-m-d H:i', $ts) . ' UTC', 'age_days' => intdiv(max(0, time() - $ts), 86400),
        'period' => ['from' => (string)($s['period']['from'] ?? ''), 'to' => (string)($s['period']['to'] ?? '')],
        'signals' => $signals, 'mentions' => $mentions, 'sources' => $status];
}

/** Variazione relativa con pavimento, limitata a ±300% per non far dominare i numeri piccoli. */
function lhChange(float $current, float $previous, float $floor): float
{
    $base = max($previous, $floor, 1.0);
    return max(-3.0, min(3.0, ($current - $previous) / $base));
}

function lhTrendLabel(float $momentum): string
{
    return $momentum >= 0.15 ? 'sale' : ($momentum <= -0.15 ? 'scende' : 'stabile');
}

/**
 * Radar per mercato: ogni tema riceve un "momentum" = media delle variazioni delle fonti disponibili
 * (i segnali di lingua valgono per tutti i mercati che la parlano, quelli globali con peso ridotto).
 * @return array<string,array{market:array,topics:list<array>,headline:?string,mentions:list<array>}>
 */
function lhRadar(?array $snapshot, array $config): array
{
    $sources = lhSources();
    $out = [];
    foreach ($config['markets'] as $code => $market) {
        $acc = [];
        foreach ($snapshot['signals'] ?? [] as $s) {
            $weight = 1.0;
            if ($s['market'] === null) {
                if ($s['lang'] !== null && !in_array($s['lang'], $market['languages'], true)) continue;
                $weight = $s['lang'] === null ? 0.5 : 1.0;
            } elseif ($s['market'] !== $code) {
                continue;
            }
            $t = $s['topic'];
            $acc[$t]['w'] = ($acc[$t]['w'] ?? 0) + $weight;
            $acc[$t]['sum'] = ($acc[$t]['sum'] ?? 0) + $weight * lhChange($s['current'], $s['previous'], (float)$sources[$s['source']]['floor']);
            $acc[$t]['sources'][$s['source']] = true;
            $acc[$t]['volume'][$s['source']] = ($acc[$t]['volume'][$s['source']] ?? 0) + $s['current'];
        }
        $rows = [];
        foreach ($acc as $topic => $a) {
            $m = $a['sum'] / $a['w'];
            $rows[] = ['topic' => $topic, 'label' => $config['topics'][$topic]['label'], 'packs' => $config['topics'][$topic]['packs'],
                'momentum' => $m, 'trend' => lhTrendLabel($m), 'sources' => array_keys($a['sources']), 'volume' => $a['volume']];
        }
        usort($rows, fn($x, $y) => $y['momentum'] <=> $x['momentum'] ?: strcmp($x['topic'], $y['topic']));
        $mentions = array_values(array_filter(array_merge($snapshot['mentions'] ?? [], $config['manual']), fn($r) => $r['market'] === $code));
        $up = array_values(array_filter($rows, fn($r) => $r['trend'] === 'sale'));
        $headline = $up ? 'Sale ' . implode(', ', array_map(fn($r) => $r['label'] . ' (' . lhPercent($r['momentum']) . ')', array_slice($up, 0, 2))) : null;
        $out[$code] = ['market' => $market, 'topics' => $rows, 'headline' => $headline, 'mentions' => $mentions];
    }
    return $out;
}

function lhPercent(float $v): string
{
    $p = (int)round($v * 100);
    return ($p > 0 ? '+' : '') . $p . '%';
}

/** @return array<string,array{visits:int,orders:?int,period:string}> esiti per community da results.json (ordini null finché il backend non li attribuisce) */
function lhLoadResults(string $privateDir): array
{
    $path = $privateDir . '/results.json';
    if (!is_file($path)) return [];
    $r = lhReadJson($path);
    if (($r['schema'] ?? null) !== LH_RESULTS_SCHEMA) throw new RuntimeException('results.json: schema');
    $out = [];
    foreach ($r['communities'] ?? [] as $id => $row) {
        if (!lhSlug($id) || !is_array($row)) continue;
        $out[$id] = ['visits' => max(0, (int)($row['visits'] ?? 0)), 'orders' => isset($row['orders']) ? max(0, (int)$row['orders']) : null, 'period' => mb_substr((string)($r['period'] ?? ''), 0, 60, 'UTF-8')];
    }
    return $out;
}

/** Filtri GET ammessi: solo valori presenti nei vocabolari. */
function lhFilters(array $query, array $config): array
{
    $v = lhCommunityVocab();
    $pick = fn(string $k, array $allowed) => is_string($query[$k] ?? null) && isset($allowed[$query[$k]]) ? $query[$k] : '';
    $campaign = is_string($query['utm'] ?? null) && preg_match('/^[a-z0-9-]{3,40}$/D', $query['utm']) ? $query['utm'] : '';
    return ['country' => $pick('country', $config['markets']), 'platform' => $pick('platform', $v['platform']),
        'status' => $pick('status', $v['status']), 'audience' => $pick('audience', $v['audience']), 'utm' => $campaign];
}

function lhFilterCommunities(array $communities, array $f): array
{
    return array_values(array_filter($communities, fn($c) => ($f['country'] === '' || $c['country'] === $f['country'])
        && ($f['platform'] === '' || $c['platform'] === $f['platform']) && ($f['status'] === '' || $c['status'] === $f['status'])
        && ($f['audience'] === '' || $c['audience'] === $f['audience'])));
}

/** Link tracciato per un post in una community. utm_term porta l'id nel report Campagne di Matomo (parola chiave), utm_content per gli altri strumenti. */
function lhUtmLink(string $origin, string $platform, string $campaign, string $communityId, string $path = '/'): string
{
    $source = match ($platform) {
        'facebook_group', 'facebook_page' => 'facebook', 'instagram' => 'instagram', 'tiktok' => 'tiktok',
        'whatsapp_community' => 'whatsapp', default => 'community',
    };
    return rtrim($origin, '/') . $path . '?' . http_build_query(['utm_source' => $source, 'utm_medium' => 'community',
        'utm_campaign' => $campaign, 'utm_term' => $communityId, 'utm_content' => $communityId], '', '&', PHP_QUERY_RFC3986);
}

/** Tutto ciò che serve alla pagina; gli errori diventano messaggi, mai pagine bianche. */
function lhDashboardData(string $moduleDir, string $privateDir, array $query, string $origin): array
{
    $data = ['errors' => [], 'config' => null, 'snapshot' => null, 'radar' => [], 'results' => [], 'filters' => [], 'communities' => [], 'origin' => $origin];
    try {
        $data['config'] = lhConfig($moduleDir);
    } catch (Throwable $e) {
        $data['errors'][] = 'Configurazione Lead Hunter non valida: ' . $e->getMessage();
        return $data;
    }
    try {
        $data['snapshot'] = lhLoadSnapshot($privateDir, $data['config']);
    } catch (Throwable $e) {
        $data['errors'][] = 'Rilevazione radar non leggibile: ' . $e->getMessage();
    }
    try {
        $data['results'] = lhLoadResults($privateDir);
    } catch (Throwable $e) {
        $data['errors'][] = 'Esiti community non leggibili: ' . $e->getMessage();
    }
    $data['radar'] = lhRadar($data['snapshot'], $data['config']);
    $data['filters'] = lhFilters($query, $data['config']);
    $data['communities'] = lhFilterCommunities($data['config']['communities'], $data['filters']);
    return $data;
}
