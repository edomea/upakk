<?php
declare(strict_types=1);
/**
 * TPS SEO Manager — salute SEO delle pagine pubblicate, letta dai file statici del sito (nessuna richiesta web).
 * Parte dalla sitemap e controlla ogni pagina: titolo, descrizione, H1, canonical, hreflang, noindex, dati strutturati,
 * testi alternativi, contenuto scarso, collegamenti interni rotti; poi doppioni e pagine orfane su tutto il sito.
 */
final class TpsSeoHealth
{
    public const LABELS = [
        'missing' => ['Pagina della sitemap assente sul server', 'error'],
        'title_missing' => ['Titolo mancante', 'error'],
        'title_short' => ['Titolo corto (meno di 25 caratteri)', 'warn'],
        'title_long' => ['Titolo lungo (oltre 65 caratteri, Google lo taglia)', 'warn'],
        'desc_missing' => ['Descrizione mancante', 'error'],
        'desc_short' => ['Descrizione corta (meno di 70 caratteri)', 'warn'],
        'desc_long' => ['Descrizione lunga (oltre 165 caratteri)', 'warn'],
        'h1_missing' => ['H1 mancante', 'error'],
        'h1_many' => ['Più di un H1', 'warn'],
        'canonical_missing' => ['Canonical mancante', 'error'],
        'canonical_other' => ['Canonical diverso dall\'indirizzo della sitemap', 'error'],
        'noindex' => ['Pagina in sitemap ma con noindex', 'error'],
        'hreflang_missing' => ['hreflang mancanti (versioni nelle altre lingue)', 'warn'],
        'jsonld_invalid' => ['Dati strutturati (JSON-LD) non leggibili', 'error'],
        'jsonld_missing' => ['Nessun dato strutturato', 'info'],
        'img_alt' => ['Immagini senza testo alternativo', 'warn'],
        'thin' => ['Contenuto scarso (meno di 250 parole)', 'info'],
        'broken_link' => ['Collegamenti interni a pagine inesistenti', 'error'],
        'title_dup' => ['Titolo uguale a un\'altra pagina', 'warn'],
        'desc_dup' => ['Descrizione uguale a un\'altra pagina', 'warn'],
        'orphan' => ['Pagina orfana (nessun collegamento interno la raggiunge)', 'warn'],
    ];

    /** @param list<string> $langs lingue attese per gli hreflang */
    public function __construct(private readonly string $docroot, private readonly string $base, private readonly array $langs = ['it', 'en', 'pl']) {}

    /** Indirizzi della sitemap (anche indice di sitemap). @return list<string> */
    public function sitemapUrls(): array
    {
        $urls = [];
        $queue = ['/sitemap.xml'];
        $seen = [];
        while ($queue && count($seen) < 20) {
            $p = array_shift($queue);
            if (isset($seen[$p])) continue;
            $seen[$p] = true;
            $f = $this->file($p, false);
            if ($f === null) continue;
            $xml = (string)file_get_contents($f);
            if (!preg_match_all('#<loc>\s*([^<\s]+)\s*</loc>#i', $xml, $m)) continue;
            foreach ($m[1] as $loc) {
                $loc = html_entity_decode($loc, ENT_QUOTES | ENT_XML1, 'UTF-8');
                if (str_contains($xml, '<sitemapindex') && str_ends_with($loc, '.xml')) $queue[] = (string)parse_url($loc, PHP_URL_PATH);
                elseif (str_starts_with($loc, $this->base)) $urls[] = $loc;
            }
        }
        return array_values(array_unique($urls));
    }

    /** File statico che serve un percorso (cartella → index.html). */
    public function file(string $path, bool $page = true): ?string
    {
        $path = rawurldecode((string)parse_url($path, PHP_URL_PATH));
        if (str_contains($path, '..') || str_contains($path, "\0")) return null;
        $f = rtrim($this->docroot, '/') . $path;
        if ($page && (str_ends_with($path, '/') || is_dir($f))) $f = rtrim($f, '/') . '/index.html';
        return is_file($f) ? $f : null;
    }

    /** Percorsi raggiunti da un redirect 301 del .htaccess del sito (regole RewriteRule ^percorso/?$). @return array<string,true> */
    public function redirected(): array
    {
        $f = rtrim($this->docroot, '/') . '/.htaccess';
        $out = [];
        if (!is_file($f)) return $out;
        if (preg_match_all('#^\s*RewriteRule\s+\^([^\s$]+?)/?\??\$\s+\S+\s+\[[^\]]*R=301#mi', (string)file_get_contents($f), $m)) {
            foreach ($m[1] as $p) $out['/' . trim(stripslashes($p), '/') . '/'] = true;
        }
        return $out;
    }

    /**
     * Controllo completo. @return array{checked_at:string,pages:int,urls:list<string>,issues:array<string,list<array{url:string,detail:string}>>,counts:array<string,int>}
     */
    public function run(string $now): array
    {
        $urls = $this->sitemapUrls();
        $issues = [];
        $titles = $descs = $linksTo = $hashes = [];
        $redir = $this->redirected();
        $add = function (string $code, string $url, string $detail = '') use (&$issues): void { $issues[$code][] = ['url' => $url, 'detail' => mb_substr($detail, 0, 300)]; };
        foreach ($urls as $url) {
            $path = (string)parse_url($url, PHP_URL_PATH);
            $f = $this->file($path);
            if ($f === null) { $add('missing', $url); continue; }
            $p = self::page((string)file_get_contents($f));
            $hashes[$url] = $p['hash'];
            $tl = mb_strlen($p['title']); $dl = mb_strlen($p['description']);
            if ($tl === 0) $add('title_missing', $url); elseif ($tl < 25) $add('title_short', $url, $p['title']); elseif ($tl > 65) $add('title_long', $url, "$tl caratteri: " . $p['title']);
            if ($dl === 0) $add('desc_missing', $url); elseif ($dl < 70) $add('desc_short', $url, "$dl caratteri"); elseif ($dl > 165) $add('desc_long', $url, "$dl caratteri");
            if ($p['h1'] === 0) $add('h1_missing', $url); elseif ($p['h1'] > 1) $add('h1_many', $url, $p['h1'] . ' H1');
            if ($p['canonical'] === '') $add('canonical_missing', $url); elseif (rtrim($p['canonical'], '/') !== rtrim($url, '/')) $add('canonical_other', $url, $p['canonical']);
            if ($p['noindex']) $add('noindex', $url);
            $missing = array_diff(array_merge($this->langs, ['x-default']), array_keys($p['hreflang']));
            if (count($this->langs) > 1 && $missing) $add('hreflang_missing', $url, implode(', ', $missing));
            if ($p['jsonld_bad'] > 0) $add('jsonld_invalid', $url, $p['jsonld_bad'] . ' blocchi');
            elseif ($p['jsonld'] === []) $add('jsonld_missing', $url);
            if ($p['img_noalt'] > 0) $add('img_alt', $url, $p['img_noalt'] . ' immagini');
            if ($p['words'] < 250) $add('thin', $url, $p['words'] . ' parole');
            if ($p['title'] !== '') $titles[$p['title']][] = $url;
            if ($p['description'] !== '') $descs[$p['description']][] = $url;
            $broken = [];
            foreach ($p['links'] as $href) {
                $lp = $this->internalPath($href);
                if ($lp === null) continue;
                if ($lp !== $path) $linksTo[$lp] = true;
                if ($this->file($lp) === null && $this->file($lp, false) === null && !isset($redir[rtrim($lp, '/') . '/'])) $broken[$lp] = true;
            }
            if ($broken) $add('broken_link', $url, implode(' · ', array_slice(array_keys($broken), 0, 8)));
        }
        foreach ([[$titles, 'title_dup'], [$descs, 'desc_dup']] as [$map, $code]) {
            foreach ($map as $text => $list) if (count($list) > 1) foreach ($list as $u) $add($code, $u, 'anche ' . implode(', ', array_map(fn($x) => (string)parse_url($x, PHP_URL_PATH), array_diff($list, [$u]))));
        }
        foreach ($urls as $url) {
            $path = (string)parse_url($url, PHP_URL_PATH);
            if ($path === '/' || preg_match('#^/[a-z]{2}/$#', $path)) continue; // home delle lingue
            if (!isset($linksTo[$path]) && !isset($linksTo[rtrim($path, '/')])) $add('orphan', $url);
        }
        $counts = array_map('count', $issues);
        return ['checked_at' => $now, 'pages' => count($urls), 'urls' => $urls, 'issues' => $issues, 'counts' => $counts, 'hashes' => $hashes];
    }

    /** Percorso interno di un collegamento, o null se esterno/ancora/file. */
    private function internalPath(string $href): ?string
    {
        $href = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($href === '' || $href[0] === '#' || preg_match('#^(mailto|tel|javascript|data):#i', $href)) return null;
        if (preg_match('#^https?://#i', $href)) {
            if (!str_starts_with(strtolower($href), strtolower(rtrim($this->base, '/')) . '/') && strtolower(rtrim($href, '/')) !== strtolower(rtrim($this->base, '/'))) return null;
            $href = (string)(parse_url($href, PHP_URL_PATH) ?: '/');
        } elseif ($href[0] !== '/') return null; // relativi: non usati dal sito
        $href = (string)parse_url($href, PHP_URL_PATH);
        if (str_starts_with($href, '/backend') || str_starts_with($href, '/api/')) return null;
        $b = basename($href);
        if (str_contains($b, '.') && !str_ends_with($b, '.html')) return null; // file (immagini, pdf, feed)
        return $href;
    }

    /** Elementi SEO di una pagina HTML. */
    public static function page(string $html): array
    {
        $out = ['title' => '', 'description' => '', 'canonical' => '', 'h1' => 0, 'noindex' => false, 'hreflang' => [], 'jsonld' => [], 'jsonld_bad' => 0, 'img_noalt' => 0, 'words' => 0, 'links' => [], 'hash' => ''];
        $prev = libxml_use_internal_errors(true);
        $d = new DOMDocument();
        $d->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors(); libxml_use_internal_errors($prev);
        $x = new DOMXPath($d);
        $out['title'] = trim(preg_replace('/\s+/u', ' ', (string)$x->evaluate('string(//title)')));
        foreach ($x->query('//meta[@name]') as $m) {
            $n = strtolower($m->getAttribute('name'));
            if ($n === 'description') $out['description'] = trim($m->getAttribute('content'));
            if ($n === 'robots' && str_contains(strtolower($m->getAttribute('content')), 'noindex')) $out['noindex'] = true;
        }
        foreach ($x->query('//link[@rel]') as $l) {
            $rel = strtolower($l->getAttribute('rel'));
            if ($rel === 'canonical') $out['canonical'] = $l->getAttribute('href');
            if ($rel === 'alternate' && $l->hasAttribute('hreflang')) $out['hreflang'][strtolower($l->getAttribute('hreflang'))] = $l->getAttribute('href');
        }
        $out['h1'] = $x->query('//h1')->length;
        foreach ($x->query('//script[@type="application/ld+json"]') as $s) {
            $j = json_decode($s->textContent, true);
            if (!is_array($j)) { $out['jsonld_bad']++; continue; }
            foreach (isset($j['@graph']) ? $j['@graph'] : (array_is_list($j) ? $j : [$j]) as $item) if (is_array($item)) $out['jsonld'][] = (string)(is_array($item['@type'] ?? null) ? implode('/', $item['@type']) : ($item['@type'] ?? '?'));
        }
        foreach ($x->query('//img') as $i) if (!$i->hasAttribute('alt') || ($i->getAttribute('alt') === '' && $i->getAttribute('role') !== 'presentation' && $i->getAttribute('aria-hidden') !== 'true')) $out['img_noalt']++;
        $main = $x->query('//main')->item(0) ?? $x->query('//body')->item(0);
        if ($main) {
            $text = '';
            foreach ($x->query('.//text()[not(ancestor::script) and not(ancestor::style) and not(ancestor::nav)]', $main) as $t) $text .= ' ' . $t->textContent;
            $out['words'] = count(preg_split('/[\s\p{P}]+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY));
        }
        foreach ($x->query('//a[@href]') as $a) $out['links'][] = $a->getAttribute('href');
        // impronta del contenuto (titolo, descrizione, canonical, testo principale): cambia solo se cambia la pagina, non a ogni pubblicazione
        $out['hash'] = sha1($out['title'] . "\n" . $out['description'] . "\n" . $out['canonical'] . "\n" . preg_replace('/\s+/u', ' ', $main ? $main->textContent : ''));
        return $out;
    }
}
