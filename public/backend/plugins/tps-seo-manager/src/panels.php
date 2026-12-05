<?php
declare(strict_types=1);
// TPS SEO Manager — sezioni del pannello: Analytics e SEO (operativo), SEO Manager (tecnico).

const TPS_SEO_PERIODS = [7, 28, 90, 365];
const TPS_SEO_CHANNELS = ['Ricerca' => 'c-search', 'Diretto' => 'c-direct', 'Social' => 'c-social', 'AI' => 'c-ai', 'Siti esterni' => 'c-ref', 'Email' => 'c-mail', 'Campagne' => 'c-camp'];
const TPS_SEO_LANGS = ['it' => 'Italiano', 'en' => 'Inglese', 'pl' => 'Polacco', 'es' => 'Spagnolo', 'fr' => 'Francese', 'de' => 'Tedesco'];

function tpsSeoDays(array $q): int { $d = (int)($q['days'] ?? 28); return in_array($d, TPS_SEO_PERIODS, true) ? $d : 28; }

function tpsSeoOpForm(array $user, string $action, string $inner, string $button, string $tab, string $cls = ''): string
{
    return '<form method="post" class="seo-form ' . TpsSeoUi::e($cls) . '"><input type="hidden" name="csrf" value="' . TpsSeoUi::e($user['csrf']) . '"><input type="hidden" name="section" value="seo"><input type="hidden" name="tab" value="' . TpsSeoUi::e($tab) . '">'
        . $inner . '<button name="action" value="' . TpsSeoUi::e($action) . '">' . TpsSeoUi::e($button) . '</button></form>';
}

/** Data dell'ultimo aggiornamento di un lavoro. */
function tpsSeoLastRun(TpsSeoReport $r, string $job): string
{
    $x = $r->runs(1, $job)[0] ?? null;
    if (!$x) return 'mai';
    return TpsSeoUi::e(substr((string)$x['started_at'], 0, 16)) . ' UTC' . ((int)$x['ok'] ? '' : ' (errore)');
}

// ====================================================================== ANALYTICS (traffico)

function tpsSeoAnalytics(TpsSeoManager $m, array $q): string
{
    $r = new TpsSeoReport($m->db);
    $days = tpsSeoDays($q);
    $p = TpsSeoReport::period($m->today(), $days);
    $base = $m->base();
    $u = 'TpsSeoUi';
    $h = TpsSeoUi::css() . '<div class="seo"><section class="panel"><h2>Traffico del sito</h2><p>Visite misurate dai log del server: niente cookie, niente script nelle pagine, nessun dato personale conservato. Bot e crawler sono contati a parte.'
        . ' Ultimo aggiornamento: ' . tpsSeoLastRun($r, 'log') . '.</p>' . TpsSeoUi::nav('analytics', [], 'traffico', $days, TPS_SEO_PERIODS) . '</section>';
    $now = $r->trafficTotals($p['from'], $p['to']); $prev = $r->trafficTotals($p['pfrom'], $p['pto']);
    if ($now['views'] === 0 && $prev['views'] === 0) {
        return $h . '<section class="panel"><p class="empty">Nessuna visita registrata ancora. I dati arrivano con la lettura oraria del log del server (cron del Core): se resta vuoto, controlla il log nel pannello tecnico → SEO Manager.</p></section></div>';
    }
    $ppv = fn($t) => $t['visitors'] ? $t['views'] / $t['visitors'] : 0;
    $h .= '<div class="metrics">'
        . TpsSeoUi::kpi('Visitatori unici', TpsSeoUi::n($now['visitors']), TpsSeoUi::delta($now['visitors'], $prev['visitors']), 'somma dei giorni')
        . TpsSeoUi::kpi('Pagine viste', TpsSeoUi::n($now['views']), TpsSeoUi::delta($now['views'], $prev['views']))
        . TpsSeoUi::kpi('Pagine per visitatore', TpsSeoUi::n($ppv($now), 1), TpsSeoUi::delta($ppv($now), $ppv($prev), 'up', false, 1))
        . TpsSeoUi::kpi('Ingressi da Google e motori', TpsSeoUi::n($now['search']), TpsSeoUi::delta($now['search'], $prev['search']), $now['entries'] ? TpsSeoUi::pct($now['search'] / $now['entries'], 0) . ' degli ingressi' : '')
        . '</div>';
    $daysList = TpsSeoReport::days($p['from'], $p['to']);
    $daily = $r->trafficDaily($p['from'], $p['to']);
    $h .= '<section class="panel"><h2>Andamento giornaliero</h2>' . TpsSeoUi::chart($daysList, [
        ['label' => 'Visitatori', 'cls' => 's1', 'values' => array_map(fn($d) => (float)$d['visitors'], $daily)],
        ['label' => 'Pagine viste', 'cls' => 's2', 'values' => array_map(fn($d) => (float)$d['views'], $daily)],
    ]) . '</section>';

    // canali e fonti
    $ch = $r->channels($p['from'], $p['to']);
    $max = max(1, ...array_map(fn($x) => (int)$x['views'], $ch ?: [['views' => 1]]));
    $tot = max(1, array_sum(array_map(fn($x) => (int)$x['views'], $ch)));
    $rows = array_map(fn($x) => ['<strong>' . TpsSeoUi::e($x['channel']) . '</strong>', TpsSeoUi::n((int)$x['views']), TpsSeoUi::pct((int)$x['views'] / $tot, 0), TpsSeoUi::bar((int)$x['views'], $max, TPS_SEO_CHANNELS[$x['channel']] ?? '')], $ch);
    $src = $r->sources($p['from'], $p['to'], 15);
    $smax = max(1, ...array_map(fn($x) => (int)$x['views'], $src ?: [['views' => 1]]));
    $srows = array_map(fn($x) => [TpsSeoUi::e($x['source']), TpsSeoUi::e($x['channel']), TpsSeoUi::n((int)$x['views']), TpsSeoUi::bar((int)$x['views'], $smax, TPS_SEO_CHANNELS[$x['channel']] ?? '')], $src);
    $h .= '<div class="panels"><section class="panel"><h2>Da dove arrivano (ingressi)</h2>' . TpsSeoUi::table(['Canale', 'Ingressi', 'Quota', ''], $rows)
        . '<p class="seo-note">Ingresso = prima pagina vista arrivando da fuori. "AI" = ChatGPT, Perplexity, Gemini, Copilot, Claude.</p></section>'
        . '<section class="panel"><h2>Fonti principali</h2>' . TpsSeoUi::table(['Fonte', 'Canale', 'Ingressi', ''], $srows, 'Nessun ingresso da motori, social o altri siti nel periodo.') . '</section></div>';

    // pagine
    $pages = $r->topPages($p['from'], $p['to'], 25);
    $pmax = max(1, ...array_map(fn($x) => (int)$x['views'], $pages ?: [['views' => 1]]));
    $prow = array_map(fn($x) => [TpsSeoUi::link((string)$x['path'], $base), TpsSeoUi::n((int)$x['views']), TpsSeoUi::n((int)$x['entries']), TpsSeoUi::n((int)$x['search']), TpsSeoUi::bar((int)$x['views'], $pmax)], $pages);
    $h .= '<section class="panel"><h2>Pagine più viste</h2>' . TpsSeoUi::table(['Pagina', 'Viste', 'Ingressi', 'Da motori di ricerca', ''], $prow) . '</section>';

    // lingue e dispositivi
    $dimTable = function (string $dim, array $labels) use ($r, $p): string {
        $rows = $r->dims($dim, $p['from'], $p['to']);
        $t = max(1, array_sum(array_map(fn($x) => (int)$x['views'], $rows)));
        return TpsSeoUi::table([$dim === 'lang' ? 'Lingua' : 'Dispositivo', 'Viste', 'Quota', ''], array_map(fn($x) => [TpsSeoUi::e($labels[$x['val']] ?? $x['val']), TpsSeoUi::n((int)$x['views']), TpsSeoUi::pct((int)$x['views'] / $t, 0), TpsSeoUi::bar((int)$x['views'], $t)], $rows));
    };
    $h .= '<div class="panels"><section class="panel"><h2>Lingue</h2>' . $dimTable('lang', TPS_SEO_LANGS) . '</section><section class="panel"><h2>Dispositivi</h2>' . $dimTable('device', ['mobile' => 'Smartphone', 'desktop' => 'Computer', 'tablet' => 'Tablet']) . '</section></div>';

    // bot
    $bots = $r->bots($p['from'], $p['to']);
    $cat = [];
    foreach (TpsSeoAccessLog::BOTS as $name => [, $c]) $cat[$name] = $c;
    $brow = fn(array $list) => array_map(fn($x) => ['<strong>' . TpsSeoUi::e($x['bot']) . '</strong>', TpsSeoUi::n((int)$x['hits']), TpsSeoUi::n((int)$x['pages']), TpsSeoUi::n((int)$x['s3xx']), (int)$x['s4xx'] ? '<span class="seo-warn">' . TpsSeoUi::n((int)$x['s4xx']) . '</span>' : '0', (int)$x['s5xx'] ? '<span class="seo-err">' . TpsSeoUi::n((int)$x['s5xx']) . '</span>' : '0'], $list);
    $search = array_values(array_filter($bots, fn($b) => ($cat[$b['bot']] ?? '') === 'search'));
    $ai = array_values(array_filter($bots, fn($b) => ($cat[$b['bot']] ?? '') === 'ai'));
    $other = array_values(array_filter($bots, fn($b) => ($cat[$b['bot']] ?? 'other') === 'other'));
    $gb = $r->googlebotDaily($p['from'], $p['to']);
    $h .= '<section class="panel"><h2>Motori di ricerca che leggono il sito</h2><p>Quante volte i crawler hanno chiesto pagine e file. Errori 4xx/5xx frequenti vanno controllati.</p>'
        . TpsSeoUi::table(['Crawler', 'Richieste', 'Pagine', '3xx', '4xx', '5xx'], $brow($search), 'Nessun passaggio registrato.')
        . ($gb ? '<h3>Pagine lette da Googlebot al giorno</h3>' . TpsSeoUi::chart($daysList, [['label' => 'Googlebot', 'cls' => 's3', 'values' => array_map('floatval', $gb)]], ['height' => 150]) : '') . '</section>';
    $h .= '<div class="panels"><section class="panel"><h2>Crawler delle AI</h2><p>Letture per addestramento o per rispondere agli utenti (ChatGPT, Claude, Perplexity…): sono il segnale che il sito può essere citato dalle AI.</p>'
        . TpsSeoUi::table(['Crawler', 'Richieste', 'Pagine', '3xx', '4xx', '5xx'], $brow($ai), 'Nessun crawler AI nel periodo.') . '</section>'
        . '<section class="panel"><h2>Altri bot</h2>' . TpsSeoUi::table(['Bot', 'Richieste', 'Pagine', '3xx', '4xx', '5xx'], $brow($other), 'Nessuno.') . '</section></div>';

    // 404
    $nf = $r->notFound($p['from'], $p['to']);
    $h .= '<section class="panel"><h2>Pagine non trovate (404)</h2><p>Indirizzi chiesti da persone o da Googlebot che non esistono. Se arrivano da un altro sito o da Google, serve un redirect 301 verso la pagina giusta.</p>'
        . TpsSeoUi::table(['Indirizzo', 'Richieste', 'Da persone', 'Provenienza', 'Ultima volta'], array_map(fn($x) => ['<code>' . TpsSeoUi::e($x['path']) . '</code>', TpsSeoUi::n((int)$x['hits']), TpsSeoUi::n((int)$x['humans']), TpsSeoUi::e($x['referer'] ?: '—'), TpsSeoUi::e(TpsSeoUi::date((string)$x['last_day']))], $nf), 'Nessuna pagina non trovata nel periodo.') . '</section>';
    return $h . '</div>';
}

// ====================================================================== SEO (posizionamento)

function tpsSeoSeo(TpsSeoManager $m, array $q, array $user): string
{
    $r = new TpsSeoReport($m->db);
    $days = tpsSeoDays($q);
    $tabs = ['panoramica' => 'Panoramica', 'ricerche' => 'Ricerche', 'pagine' => 'Pagine', 'parole' => 'Parole chiave', 'opportunita' => 'Opportunità', 'indicizzazione' => 'Indicizzazione', 'salute' => 'Salute del sito', 'registro' => 'Registro'];
    $tab = isset($tabs[$q['tab'] ?? '']) ? (string)$q['tab'] : 'panoramica';
    $h = TpsSeoUi::css() . '<div class="seo">';
    $gsc = $r->hasGsc();
    $last = $r->gscLastDay();
    $intro = $gsc ? 'Dati di Google Search Console fino al ' . TpsSeoUi::e(TpsSeoUi::date((string)$last)) . ' (Google li pubblica con 2–3 giorni di ritardo).'
        : ($m->gscKey() ? 'Search Console collegato: i dati arrivano con il primo aggiornamento notturno (o con "Aggiorna adesso" nel pannello tecnico).'
            : 'Search Console non ancora collegato: posizioni, ricerche e indicizzazione compaiono dopo il collegamento (pannello tecnico → SEO Manager). Salute del sito, parole chiave e registro funzionano già.');
    $h .= '<section class="panel"><h2>SEO e posizionamento</h2><p>' . $intro . '</p>' . TpsSeoUi::nav('seo', $tabs, $tab, $days, TPS_SEO_PERIODS) . '</section>';
    $p = TpsSeoReport::period($last ?? $m->today(), $days);
    $base = $m->base();
    $fn = 'tpsSeoTab' . ucfirst($tab);
    return $h . $fn($m, $r, $p, $base, $q, $user, $gsc) . '</div>';
}

function tpsSeoNeedGsc(bool $gsc): string
{
    return $gsc ? '' : '<section class="panel"><p class="empty">Questa scheda usa i dati di Search Console, non ancora disponibili.</p></section>';
}

function tpsSeoPosCell(float $pos, ?float $prev): string
{
    return TpsSeoUi::n($pos, 1) . ' ' . TpsSeoUi::delta($pos, $prev, 'down', false, 1);
}

function tpsSeoTabPanoramica(TpsSeoManager $m, TpsSeoReport $r, array $p, string $base, array $q, array $user, bool $gsc): string
{
    $health = $m->readJson('health.json');
    $h = '';
    if ($gsc) {
        $now = $r->gscTotals($p['from'], $p['to']); $prev = $r->gscTotals($p['pfrom'], $p['pto']);
        $h .= '<div class="metrics">'
            . TpsSeoUi::kpi('Clic da Google', TpsSeoUi::n($now['clicks']), TpsSeoUi::delta($now['clicks'], $prev['clicks']))
            . TpsSeoUi::kpi('Impressioni', TpsSeoUi::n($now['impressions']), TpsSeoUi::delta($now['impressions'], $prev['impressions']), 'volte in cui il sito è apparso nei risultati')
            . TpsSeoUi::kpi('CTR medio', TpsSeoUi::pct($now['ctr']), TpsSeoUi::delta($now['ctr'], $prev['ctr']))
            . TpsSeoUi::kpi('Posizione media', $now['impressions'] ? TpsSeoUi::n($now['position'], 1) : '—', $now['impressions'] && $prev['impressions'] ? TpsSeoUi::delta($now['position'], $prev['position'], 'down', false, 1) : '')
            . '</div>';
        $daysList = TpsSeoReport::days($p['from'], $p['to']);
        $d = $r->gscDaily($p['from'], $p['to']);
        $h .= '<section class="panel"><h2>Clic e impressioni</h2>' . TpsSeoUi::chart($daysList, [
            ['label' => 'Clic', 'cls' => 's1', 'values' => array_map(fn($x) => (float)$x['clicks'], $d)],
            ['label' => 'Impressioni', 'cls' => 's2', 'values' => array_map(fn($x) => (float)$x['impressions'], $d), 'axis' => 'right'],
        ]) . '</section>';
        $h .= '<section class="panel"><h2>Posizione media</h2>' . TpsSeoUi::chart($daysList, [['label' => 'Posizione (più in alto = meglio)', 'cls' => 's3', 'values' => array_map(fn($x) => $x['impressions'] ? (float)$x['position'] : null, $d)]], ['invert' => true, 'height' => 170, 'format' => fn($v) => TpsSeoUi::n($v, 1)]) . '</section>';
        $qs = $r->gscTop('query', $p['from'], $p['to'], $p['pfrom'], $p['pto'], 10);
        $ps = $r->gscTop('page', $p['from'], $p['to'], $p['pfrom'], $p['pto'], 10);
        $h .= '<div class="panels"><section class="panel"><h2>Ricerche principali</h2>' . TpsSeoUi::table(['Ricerca', 'Clic', 'Impr.', 'Pos.'], array_map(fn($x) => [TpsSeoUi::e($x['key']), TpsSeoUi::n($x['clicks']), TpsSeoUi::n($x['impressions']), tpsSeoPosCell($x['position'], $x['prev_position'])], $qs)) . '</section>'
            . '<section class="panel"><h2>Pagine principali</h2>' . TpsSeoUi::table(['Pagina', 'Clic', 'Impr.', 'Pos.'], array_map(fn($x) => [TpsSeoUi::link($x['key'], $base), TpsSeoUi::n($x['clicks']), TpsSeoUi::n($x['impressions']), tpsSeoPosCell($x['position'], $x['prev_position'])], $ps)) . '</section></div>';
        $langs = $r->gscLangs($p['from'], $p['to']);
        $countries = $r->gscDim('country', $p['from'], $p['to'], 8);
        $devices = $r->gscDim('device', $p['from'], $p['to']);
        $h .= '<div class="panels"><section class="panel"><h2>Per lingua del sito</h2>' . TpsSeoUi::table(['Lingua', 'Clic', 'Impressioni'], array_map(fn($k, $x) => [TpsSeoUi::e(TPS_SEO_LANGS[$k] ?? $k), TpsSeoUi::n($x['clicks']), TpsSeoUi::n($x['impressions'])], array_keys($langs), $langs)) . '</section>'
            . '<section class="panel"><h2>Paesi e dispositivi</h2>' . TpsSeoUi::table(['Paese', 'Clic', 'Impressioni'], array_map(fn($x) => [TpsSeoUi::e(strtoupper((string)$x['val'])), TpsSeoUi::n((int)$x['clicks']), TpsSeoUi::n((int)$x['impressions'])], $countries))
            . TpsSeoUi::table(['Dispositivo', 'Clic', 'Impressioni'], array_map(fn($x) => [TpsSeoUi::e(['mobile' => 'Smartphone', 'desktop' => 'Computer', 'tablet' => 'Tablet'][$x['val']] ?? $x['val']), TpsSeoUi::n((int)$x['clicks']), TpsSeoUi::n((int)$x['impressions'])], $devices)) . '</section></div>';
    }
    // riepilogo salute + parole chiave
    $err = $warn = 0;
    foreach ($health['counts'] ?? [] as $code => $n) { $lvl = TpsSeoHealth::LABELS[$code][1] ?? 'info'; if ($lvl === 'error') $err += $n; elseif ($lvl === 'warn') $warn += $n; }
    $kw = $gsc ? $r->keywordRanks((string)$r->gscLastDay()) : [];
    $top3 = count(array_filter($kw, fn($k) => $k['position'] !== null && $k['position'] <= 3));
    $top10 = count(array_filter($kw, fn($k) => $k['position'] !== null && $k['position'] <= 10));
    $h .= '<div class="metrics">'
        . TpsSeoUi::kpi('Pagine controllate', TpsSeoUi::n((int)($health['pages'] ?? 0)), '', isset($health['checked_at']) ? 'controllo del ' . substr((string)$health['checked_at'], 0, 10) : 'controllo non ancora eseguito')
        . TpsSeoUi::kpi('Errori SEO', '<a href="?section=seo&amp;tab=salute">' . TpsSeoUi::n($err) . '</a>', '', $warn . ' avvisi')
        . TpsSeoUi::kpi('Parole chiave seguite', TpsSeoUi::n(count($r->keywords())), '', $gsc ? "$top3 tra le prime 3 · $top10 in prima pagina" : '')
        . TpsSeoUi::kpi('Indicizzazione', $gsc ? TpsSeoUi::n(count(array_filter($r->indexStatus(), fn($x) => $x['verdict'] === 'PASS'))) . ' / ' . TpsSeoUi::n(count($r->indexStatus())) : '—', '', 'pagine indicizzate su controllate')
        . '</div>';
    return $h;
}

function tpsSeoTabRicerche(TpsSeoManager $m, TpsSeoReport $r, array $p, string $base, array $q, array $user, bool $gsc): string
{
    if (!$gsc) return tpsSeoNeedGsc($gsc);
    $f = mb_substr(trim((string)($q['q'] ?? '')), 0, 80);
    $rows = $r->gscTop('query', $p['from'], $p['to'], $p['pfrom'], $p['pto'], 200, $f);
    $form = '<form method="get" class="seo-filter"><input type="hidden" name="section" value="seo"><input type="hidden" name="tab" value="ricerche"><input type="hidden" name="days" value="' . $p['days'] . '"><label>Filtra <input name="q" value="' . TpsSeoUi::e($f) . '" maxlength="80"></label><button>Filtra</button></form>';
    return '<section class="panel"><h2>Ricerche con cui il sito compare su Google</h2>' . $form . TpsSeoUi::table(['Ricerca', 'Clic', 'Impressioni', 'CTR', 'Posizione', 'Clic periodo prec.'],
        array_map(fn($x) => [TpsSeoUi::e($x['key']), TpsSeoUi::n($x['clicks']), TpsSeoUi::n($x['impressions']), TpsSeoUi::pct($x['ctr']), tpsSeoPosCell($x['position'], $x['prev_position']), TpsSeoUi::n($x['prev_clicks'])], $rows)) . '</section>';
}

function tpsSeoTabPagine(TpsSeoManager $m, TpsSeoReport $r, array $p, string $base, array $q, array $user, bool $gsc): string
{
    if (!$gsc) return tpsSeoNeedGsc($gsc);
    $rows = $r->gscTop('page', $p['from'], $p['to'], $p['pfrom'], $p['pto'], 200);
    $crawl = $r->lastCrawl();
    return '<section class="panel"><h2>Pagine nei risultati di Google</h2>' . TpsSeoUi::table(['Pagina', 'Clic', 'Impressioni', 'CTR', 'Posizione', 'Ultima visita di Googlebot'],
        array_map(fn($x) => [TpsSeoUi::link($x['key'], $base), TpsSeoUi::n($x['clicks']), TpsSeoUi::n($x['impressions']), TpsSeoUi::pct($x['ctr']), tpsSeoPosCell($x['position'], $x['prev_position']), TpsSeoUi::e(isset($crawl[(string)parse_url($x['key'], PHP_URL_PATH)]) ? TpsSeoUi::date($crawl[(string)parse_url($x['key'], PHP_URL_PATH)]) : '—')], $rows)) . '</section>';
}

function tpsSeoTabParole(TpsSeoManager $m, TpsSeoReport $r, array $p, string $base, array $q, array $user, bool $gsc): string
{
    $can = ($user['can'])('seo.manage');
    $last = $r->gscLastDay() ?? $m->today();
    $ranks = $r->keywordRanks($last, 28);
    $days = TpsSeoReport::days((new DateTimeImmutable($last))->modify('-27 days')->format('Y-m-d'), $last);
    $rows = [];
    foreach ($ranks as $k) {
        $pos = $k['position'];
        $badge = $pos === null ? '<span class="seo-muted">non in classifica</span>' : '<strong class="seo-rank ' . ($pos <= 3 ? 'top3' : ($pos <= 10 ? 'top10' : ($pos <= 20 ? 'top20' : 'far'))) . '">' . TpsSeoUi::n($pos, 1) . '</strong>';
        $target = $k['target'] !== '' ? TpsSeoUi::link($k['target'], $base) : '<span class="seo-muted">—</span>';
        $mismatch = $k['target'] !== '' && $k['page'] !== '' && rtrim((string)parse_url($k['page'], PHP_URL_PATH), '/') !== rtrim((string)parse_url($k['target'], PHP_URL_PATH) ?: $k['target'], '/');
        $rows[] = ['<strong>' . TpsSeoUi::e($k['keyword']) . '</strong>', $badge . ' ' . TpsSeoUi::delta($pos, $k['prev'], 'down', false, 1), TpsSeoUi::spark($days, $k['series']), TpsSeoUi::n($k['impressions']), TpsSeoUi::n($k['clicks']),
            ($k['page'] !== '' ? TpsSeoUi::link($k['page'], $base) : '<span class="seo-muted">—</span>') . ($mismatch ? ' <span class="seo-warn" title="Google mostra una pagina diversa da quella obiettivo">≠ obiettivo</span>' : ''), $target,
            $can ? tpsSeoOpForm($user, 'p_seo_kw_remove', '<input type="hidden" name="id" value="' . (int)$k['id'] . '">', 'Togli', 'parole', 'seo-inline') : ''];
    }
    $h = '<section class="panel"><h2>Ranking delle parole chiave</h2><p>Posizione media su Google negli ultimi 7 giorni (pesata sulle impressioni), variazione rispetto ai 7 precedenti e tendenza di 28 giorni. Fonte: Search Console, senza costi.</p>'
        . TpsSeoUi::table(['Parola chiave', 'Posizione', 'Tendenza 28 gg', 'Impressioni', 'Clic', 'Pagina che si posiziona', 'Pagina obiettivo', ''], $rows, 'Nessuna parola chiave seguita: aggiungile qui sotto.') . '</section>';
    if ($can) {
        $h .= '<section class="panel"><h2>Aggiungi parole chiave</h2>' . tpsSeoOpForm($user, 'p_seo_kw_add',
            '<label>Parole chiave (una per riga, massimo 50) <textarea name="keywords" rows="4" maxlength="5000" required></textarea></label><label>Pagina obiettivo (facoltativa, vale per tutte) <input name="target" maxlength="400" placeholder="/ricette/fileja-alla-nduja/"></label>', 'Aggiungi', 'parole') . '</section>';
        $sugg = $gsc ? $r->keywordSuggestions($p['from'], $p['to']) : [];
        if ($sugg) $h .= '<section class="panel"><h2>Ricerche già presenti su Google, non ancora seguite</h2>' . TpsSeoUi::table(['Ricerca', 'Impressioni', 'Posizione', ''],
            array_map(fn($s) => [TpsSeoUi::e($s['query']), TpsSeoUi::n($s['impressions']), TpsSeoUi::n($s['position'], 1), tpsSeoOpForm($user, 'p_seo_kw_add', '<input type="hidden" name="keywords" value="' . TpsSeoUi::e($s['query']) . '">', 'Segui', 'parole', 'seo-inline')], $sugg)) . '</section>';
    }
    return $h;
}

function tpsSeoTabOpportunita(TpsSeoManager $m, TpsSeoReport $r, array $p, string $base, array $q, array $user, bool $gsc): string
{
    $h = '';
    $health = $m->readJson('health.json');
    $urls = $health['urls'] ?? [];
    if ($gsc) {
        $sd = $r->strikingDistance($p['from'], $p['to']);
        $h .= '<section class="panel"><h2>Vicine alle prime posizioni (4–20)</h2><p>Ricerche per cui una pagina è già vicina alla cima: arricchire il testo con quella ricerca, migliorare titolo e collegamenti interni verso la pagina è il modo più rapido per guadagnare clic.</p>'
            . TpsSeoUi::table(['Ricerca', 'Pagina', 'Posizione', 'Impressioni', 'Clic'], array_map(fn($x) => [TpsSeoUi::e($x['query']), TpsSeoUi::link($x['page'], $base), TpsSeoUi::n($x['position'], 1), TpsSeoUi::n($x['impressions']), TpsSeoUi::n($x['clicks'])], $sd), 'Nessuna ricerca in questa fascia (servono almeno 10 impressioni).') . '</section>';
        $lc = $r->lowCtr($p['from'], $p['to']);
        $h .= '<section class="panel"><h2>Titolo e descrizione da migliorare</h2><p>Pagine in prima pagina che ricevono molti meno clic del normale per la loro posizione: il risultato non invoglia.</p>'
            . TpsSeoUi::table(['Pagina', 'Posizione', 'Impressioni', 'CTR', 'CTR atteso'], array_map(fn($x) => [TpsSeoUi::link($x['page'], $base), TpsSeoUi::n($x['position'], 1), TpsSeoUi::n($x['impressions']), TpsSeoUi::pct($x['ctr']), TpsSeoUi::pct($x['expected'], 0)], $lc), 'Nessuna pagina con CTR anomalo (servono almeno 50 impressioni).') . '</section>';
        if ($urls) {
            $none = $r->noImpressions($urls, $p['from'], $p['to']);
            $h .= '<section class="panel"><h2>Pagine mai apparse su Google nel periodo</h2><p>' . count($none) . ' pagine della sitemap su ' . count($urls) . ' senza impressioni: da collegare meglio dalle pagine forti o da rivedere nel contenuto.</p>'
                . TpsSeoUi::table(['Pagina'], array_map(fn($u) => [TpsSeoUi::link($u, $base)], array_slice($none, 0, 60)), 'Tutte le pagine hanno impressioni.') . '</section>';
        }
    }
    // pagine mai lette da Googlebot (dai log)
    if ($urls) {
        $crawl = $r->lastCrawl('Google');
        $limit = (new DateTimeImmutable($m->today()))->modify('-30 days')->format('Y-m-d');
        $stale = [];
        foreach ($urls as $u) { $path = (string)parse_url($u, PHP_URL_PATH); $d = $crawl[$path] ?? null; if ($d === null || $d < $limit) $stale[] = [TpsSeoUi::link($u, $base), $d === null ? '<span class="seo-warn">mai (da quando si leggono i log)</span>' : TpsSeoUi::e(TpsSeoUi::date($d))]; }
        $h .= '<section class="panel"><h2>Pagine che Googlebot non visita da 30 giorni</h2><p>Dai log del server. Le pagine nuove o poco collegate vengono visitate meno: aggiungere collegamenti interni e chiedere l\'indicizzazione in Search Console.</p>'
            . TpsSeoUi::table(['Pagina', 'Ultima visita di Googlebot'], array_slice($stale, 0, 60), 'Googlebot ha visitato tutte le pagine della sitemap negli ultimi 30 giorni.') . '</section>';
    }
    $nf = array_filter($r->notFound($p['from'], $p['to'], 50), fn($x) => (int)$x['humans'] > 0 || $x['referer'] !== '');
    $h .= '<section class="panel"><h2>Redirect da creare</h2><p>Indirizzi non trovati che ricevono visite da persone o collegamenti: un 301 verso la pagina giusta recupera traffico e valore SEO.</p>'
        . TpsSeoUi::table(['Indirizzo', 'Richieste', 'Da persone', 'Provenienza'], array_map(fn($x) => ['<code>' . TpsSeoUi::e($x['path']) . '</code>', TpsSeoUi::n((int)$x['hits']), TpsSeoUi::n((int)$x['humans']), TpsSeoUi::e($x['referer'] ?: '—')], $nf), 'Nessun indirizzo da reindirizzare.') . '</section>';
    return $h;
}

function tpsSeoTabIndicizzazione(TpsSeoManager $m, TpsSeoReport $r, array $p, string $base, array $q, array $user, bool $gsc): string
{
    $rows = $r->indexStatus();
    if (!$rows) return '<section class="panel"><p class="empty">' . ($m->gscKey() ? 'Il primo controllo dell\'indicizzazione parte con l\'aggiornamento notturno (fino a ' . (int)$m->settings()['inspect_per_day'] . ' pagine al giorno).' : 'Serve il collegamento a Search Console.') . '</p></section>';
    $ok = count(array_filter($rows, fn($x) => $x['verdict'] === 'PASS'));
    $label = ['PASS' => 'Indicizzata', 'NEUTRAL' => 'Non indicizzata', 'FAIL' => 'Errore', 'PARTIAL' => 'Parziale'];
    return '<section class="panel"><h2>Stato di indicizzazione</h2><p>' . $ok . ' pagine indicizzate su ' . count($rows) . ' controllate. Controllo a rotazione con l\'API di Search Console; per una pagina nuova si può chiedere l\'indicizzazione da Search Console.</p>'
        . TpsSeoUi::table(['Pagina', 'Esito', 'Stato secondo Google', 'Ultima scansione', 'Canonical scelto da Google', 'Controllo'], array_map(fn($x) => [
            TpsSeoUi::link((string)$x['url'], $base), '<span class="' . ($x['verdict'] === 'PASS' ? 'seo-ok' : 'seo-warn') . '">' . TpsSeoUi::e($label[$x['verdict']] ?? $x['verdict']) . '</span>', TpsSeoUi::e($x['coverage']),
            TpsSeoUi::e($x['last_crawl'] ? substr((string)$x['last_crawl'], 0, 10) : '—'),
            $x['google_canonical'] !== '' && rtrim((string)$x['google_canonical'], '/') !== rtrim((string)$x['url'], '/') ? '<span class="seo-warn">' . TpsSeoUi::e($x['google_canonical']) . '</span>' : '<span class="seo-muted">uguale</span>',
            TpsSeoUi::e(substr((string)$x['checked_at'], 0, 10))], $rows)) . '</section>';
}

function tpsSeoTabSalute(TpsSeoManager $m, TpsSeoReport $r, array $p, string $base, array $q, array $user, bool $gsc): string
{
    $h = $m->readJson('health.json');
    if (!$h) return '<section class="panel"><p class="empty">Il controllo della salute del sito parte con l\'aggiornamento notturno.</p></section>';
    $out = '<section class="panel"><h2>Salute SEO delle pagine</h2><p>Controllo del ' . TpsSeoUi::e(substr((string)$h['checked_at'], 0, 16)) . ' UTC su ' . (int)$h['pages'] . ' pagine della sitemap, letto dai file pubblicati.</p>';
    $order = ['error' => 0, 'warn' => 1, 'info' => 2];
    $codes = array_keys($h['issues'] ?? []);
    usort($codes, fn($a, $b) => ($order[TpsSeoHealth::LABELS[$a][1] ?? 'info'] <=> $order[TpsSeoHealth::LABELS[$b][1] ?? 'info']) ?: count($h['issues'][$b]) <=> count($h['issues'][$a]));
    if (!$codes) return $out . '<p class="seo-ok">Nessun problema trovato.</p></section>';
    $lvl = ['error' => ['Errore', 'seo-err'], 'warn' => ['Avviso', 'seo-warn'], 'info' => ['Info', 'seo-muted']];
    $out .= TpsSeoUi::table(['Problema', 'Gravità', 'Pagine'], array_map(fn($c) => [TpsSeoUi::e(TpsSeoHealth::LABELS[$c][0] ?? $c), '<span class="' . $lvl[TpsSeoHealth::LABELS[$c][1] ?? 'info'][1] . '">' . $lvl[TpsSeoHealth::LABELS[$c][1] ?? 'info'][0] . '</span>', (string)count($h['issues'][$c])], $codes)) . '</section>';
    foreach ($codes as $c) {
        $list = $h['issues'][$c];
        $out .= '<details class="panel seo-details"><summary><strong>' . TpsSeoUi::e(TpsSeoHealth::LABELS[$c][0] ?? $c) . '</strong> — ' . count($list) . ' pagine</summary>'
            . TpsSeoUi::table(['Pagina', 'Dettaglio'], array_map(fn($i) => [TpsSeoUi::link($i['url'], $base), TpsSeoUi::e($i['detail'])], array_slice($list, 0, 200))) . '</details>';
    }
    return $out;
}

function tpsSeoTabRegistro(TpsSeoManager $m, TpsSeoReport $r, array $p, string $base, array $q, array $user, bool $gsc): string
{
    $log = $r->editorLog(60);
    $h = '<section class="panel"><h2>Modifiche di SEO Autopilot e redazione</h2>';
    if (!$log['available']) return $h . '<p>Archivio dell\'editor non disponibile in questo ambiente.</p></section>';
    $act = ['seo' => 'Campi SEO', 'save' => 'Salvataggio', 'translation' => 'Traduzione', 'rollback' => 'Ripristino', 'rename' => 'Cambio indirizzo', 'import' => 'Import', 'publish' => 'Pubblicazione'];
    $h .= '<p>Ogni modifica è una revisione annullabile nell\'editor (Post → storico). Misure registrate dall\'autopilot: ' . TpsSeoUi::n($log['observations']) . '.</p>'
        . TpsSeoUi::table(['Data (UTC)', 'Autore', 'Operazione', 'Contenuto', 'Lingua'], array_map(fn($x) => [TpsSeoUi::e(substr((string)$x['created_at'], 0, 16)), TpsSeoUi::e($x['author'] === 'autopilot' ? 'SEO Autopilot' : 'Claude (redazione)'),
            TpsSeoUi::e($act[$x['action']] ?? $x['action']), TpsSeoUi::e(($x['title'] !== '' ? $x['title'] . ' · ' : '') . $x['type'] . '/' . $x['slug']), TpsSeoUi::e(strtoupper((string)$x['lang']))], $log['revisions']), 'Nessuna modifica automatica registrata.') . '</section>';
    $h .= '<section class="panel"><h2>Raccolta dei dati</h2>' . TpsSeoUi::table(['Quando (UTC)', 'Lavoro', 'Esito', 'Dettaglio'], array_map(fn($x) => [TpsSeoUi::e(substr((string)$x['started_at'], 0, 16)), TpsSeoUi::e(['log' => 'Log del server', 'gsc' => 'Search Console', 'inspect' => 'Indicizzazione', 'health' => 'Salute del sito'][$x['job']] ?? $x['job']),
        (int)$x['ok'] ? '<span class="seo-ok">OK</span>' : '<span class="seo-err">Errore</span>', TpsSeoUi::e($x['message'])], $r->runs(25)), 'Nessun lavoro eseguito.') . '</section>';
    return $h;
}

/** Azioni operative: parole chiave. */
function tpsSeoKwAdd(TpsSeoManager $m, array $post, array $user): array
{
    $target = trim((string)($post['target'] ?? ''));
    if ($target !== '') {
        if (str_starts_with($target, 'http')) { if (!str_starts_with($target, $m->base() . '/')) throw new InvalidArgumentException('La pagina obiettivo deve essere del sito.'); $target = (string)parse_url($target, PHP_URL_PATH); }
        if (!preg_match('#^/[^\s<>"]{0,398}$#u', $target)) throw new InvalidArgumentException('Pagina obiettivo non valida: scrivi il percorso, es. /ricette/…/');
    }
    $list = array_slice(array_values(array_unique(array_filter(array_map(fn($k) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', $k))), preg_split('/\R/u', (string)($post['keywords'] ?? ''))), fn($k) => $k !== '' && mb_strlen($k) <= 150))), 0, 50);
    if (!$list) throw new InvalidArgumentException('Nessuna parola chiave.');
    $n = 0;
    foreach ($list as $k) if ($m->db->insertNew('keywords', ['keyword' => $k, 'target' => $target, 'created_at' => $m->now(), 'created_by' => mb_substr((string)$user['username'], 0, 80)])) $n++;
    return ['notice' => "$n parole chiave aggiunte" . ($n < count($list) ? ' (' . (count($list) - $n) . ' già seguite)' : '') . '.', 'query' => 'tab=parole'];
}

function tpsSeoKwRemove(TpsSeoManager $m, array $post): array
{
    $n = $m->db->exec('DELETE FROM ' . $m->db->t('keywords') . ' WHERE id=?', [(int)($post['id'] ?? 0)]);
    return ['notice' => $n ? 'Parola chiave tolta.' : 'Parola chiave non trovata.', 'query' => 'tab=parole'];
}

// ====================================================================== PANNELLO TECNICO

function tpsSeoTechForm(string $action, string $inner, string $button, bool $reauth): string
{
    $auth = $reauth ? '<label>Password attuale <input type="password" name="current_password" autocomplete="current-password" required></label><label>Codice Authenticator attuale <input type="text" name="otp" inputmode="numeric" autocomplete="one-time-code" required></label>' : '';
    return '<form method="post" class="seo-form"><input type="hidden" name="csrf" value="' . TpsSeoUi::e($_SESSION['csrf'] ?? '') . '">' . $inner . $auth . '<button name="action" value="' . TpsSeoUi::e($action) . '">' . TpsSeoUi::e($button) . '</button></form>';
}

function tpsSeoTechnical(TpsSeoManager $m): string
{
    $r = new TpsSeoReport($m->db);
    $s = $m->settings();
    $log = $m->logPath();
    $state = $m->readJson('log-state.json');
    $key = $m->gscKey();
    $ok = fn(bool $v, string $yes, string $no) => $v ? '<span class="seo-ok">' . TpsSeoUi::e($yes) . '</span>' : '<span class="seo-warn">' . TpsSeoUi::e($no) . '</span>';
    $h = TpsSeoUi::css() . '<div class="seo"><h2>SEO Manager</h2><p>Raccoglie i dati per le sezioni <strong>Analytics</strong> e <strong>SEO</strong> del pannello operativo. Lavori automatici con il cron del Core: log del server ogni ora; Search Console, indicizzazione e salute del sito ogni notte.</p>';
    $h .= '<dl class="health">'
        . '<div><dt>Sito</dt><dd>' . TpsSeoUi::e($m->base()) . '</dd></div>'
        . '<div><dt>Log del server</dt><dd>' . ($log ? $ok(is_readable($log), basename($log) . ' leggibile', basename($log) . ' NON leggibile') : $ok(false, '', 'non trovato in ~/access-logs')) . (isset($state['read_at']) ? ' · ultima lettura ' . TpsSeoUi::e(substr((string)$state['read_at'], 0, 16)) . ' UTC' : '') . '</dd></div>'
        . '<div><dt>Search Console</dt><dd>' . ($key ? $ok(true, 'collegato con ' . $key['client_email'], '') . ' · proprietà ' . TpsSeoUi::e($s['property']) : $ok(false, '', 'non collegato')) . '</dd></div>'
        . '<div><dt>Dati di ricerca fino al</dt><dd>' . TpsSeoUi::e($r->gscLastDay() ?? '—') . '</dd></div>'
        . '<div><dt>Cartella del sito</dt><dd>' . TpsSeoUi::e($s['docroot']) . ' ' . $ok(is_file(rtrim($s['docroot'], '/') . '/sitemap.xml'), 'sitemap trovata', 'sitemap non trovata') . '</dd></div>'
        . '</dl>';
    $h .= '<h3>Aggiorna adesso</h3><div class="seo-buttons">';
    foreach (['log' => 'Leggi il log', 'gsc' => 'Scarica Search Console', 'inspect' => 'Controlla indicizzazione', 'health' => 'Controlla salute del sito'] as $job => $label) $h .= tpsSeoTechForm('seo_run', '<input type="hidden" name="job" value="' . $job . '">', $label, false);
    $h .= '</div>';
    $h .= '<h3>Collega Google Search Console</h3>'
        . '<ol class="seo-steps"><li>Google Cloud Console → crea (o scegli) un progetto → <em>API e servizi</em> → abilita <strong>Google Search Console API</strong>.</li>'
        . '<li><em>IAM e amministrazione → Account di servizio</em> → crea un account (es. <code>upakk-seo</code>), nessun ruolo → <em>Chiavi → Aggiungi chiave → JSON</em>: si scarica un file.</li>'
        . '<li>Search Console → proprietà <code>' . TpsSeoUi::e($s['property']) . '</code> → <em>Impostazioni → Utenti e autorizzazioni → Aggiungi utente</em>: l\'email dell\'account di servizio con permesso <strong>Limitato</strong>.</li>'
        . '<li>Incolla qui sotto il contenuto del file JSON. Viene cifrato e conservato nella cartella privata, fuori dal sito.</li></ol>'
        . tpsSeoTechForm('seo_gsc_key', '<label>Chiave JSON dell\'account di servizio <textarea name="key" rows="6" maxlength="20000" required spellcheck="false" autocomplete="off"></textarea></label><label>Proprietà <input name="property" value="' . TpsSeoUi::e($s['property']) . '" maxlength="200"></label>', 'Verifica e collega', true);
    if ($key) $h .= tpsSeoTechForm('seo_gsc_remove', '', 'Scollega Search Console', true);
    $h .= '<h3>Impostazioni</h3>' . tpsSeoTechForm('seo_settings',
        '<label>Host del sito <input name="host" value="' . TpsSeoUi::e($s['host']) . '" maxlength="190"></label>'
        . '<label>Percorso del log (vuoto = automatico) <input name="log_path" value="' . TpsSeoUi::e($m->readJson('settings.json')['log_path'] ?? '') . '" maxlength="400" placeholder="' . TpsSeoUi::e($log ?? '/home/utente/access-logs/dominio-ssl_log') . '"></label>'
        . '<label>Fuso orario dei giorni <input name="timezone" value="' . TpsSeoUi::e($s['timezone']) . '" maxlength="60"></label>'
        . '<label>Lingue del sito (hreflang attesi) <input name="langs" value="' . TpsSeoUi::e($s['langs']) . '" maxlength="40"></label>'
        . '<label>Pagine da controllare in Search Console al giorno <input type="number" name="inspect_per_day" min="0" max="500" value="' . (int)$s['inspect_per_day'] . '"></label>', 'Salva impostazioni', false);
    $h .= '<h3>Ultimi lavori</h3>' . TpsSeoUi::table(['Quando (UTC)', 'Lavoro', 'Esito', 'Dettaglio'], array_map(fn($x) => [TpsSeoUi::e(substr((string)$x['started_at'], 0, 16)), TpsSeoUi::e($x['job']), (int)$x['ok'] ? '<span class="seo-ok">OK</span>' : '<span class="seo-err">Errore</span>', TpsSeoUi::e($x['message'])], $r->runs(20)), 'Nessun lavoro eseguito.');
    return $h . '</div>';
}

function tpsSeoTechAction(TpsSeoManager $m, string $action, array $post): string
{
    switch ($action) {
        case 'seo_run':
            $job = (string)($post['job'] ?? '');
            if (!in_array($job, ['log', 'gsc', 'inspect', 'health'], true)) return 'Lavoro non valido.';
            try { return 'Fatto. ' . $m->job($job); } catch (Throwable $e) { return 'Non riuscito: ' . mb_substr($e->getMessage(), 0, 300); }
        case 'seo_gsc_key':
            try {
                if (trim((string)($post['property'] ?? '')) !== '') $m->saveSettings(['property' => (string)$post['property']]);
                $k = TpsSeoGsc::parseKey((string)($post['key'] ?? ''));
                $prop = $m->settings()['property'];
                $sites = $m->gscWith($k)->sites();
                if (!isset($sites[$prop])) return 'Chiave valida, ma l\'account ' . $k['client_email'] . ' non vede la proprietà ' . $prop . '. Aggiungilo come utente in Search Console e riprova.'
                    . ($sites ? ' Proprietà visibili: ' . implode(', ', array_keys($sites)) . '.' : '');
                $m->saveGscKey((string)$post['key']);
                return 'Search Console collegato (' . $sites[$prop] . '). I dati arrivano con "Scarica Search Console" o di notte.';
            } catch (Throwable $e) { return 'Collegamento non riuscito: ' . mb_substr($e->getMessage(), 0, 300); }
        case 'seo_gsc_remove':
            $m->removeGscKey();
            return 'Search Console scollegato. I dati già scaricati restano.';
        case 'seo_settings':
            try { $m->saveSettings(array_intersect_key($post, TpsSeoManager::DEFAULTS)); return 'Impostazioni salvate.'; }
            catch (Throwable $e) { return 'Non salvate: ' . $e->getMessage(); }
    }
    return 'Azione sconosciuta.';
}
