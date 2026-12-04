<?php
declare(strict_types=1);
/**
 * TPS Core — ricerca nel sito (tema: lib/search.ts e views/Search.astro; risposta pubblica: backend/search.php).
 *
 * L'indice si costruisce dalle pagine finite (HTML pubblicato), quindi trova tutto ciò che sta sul sito, chiunque l'abbia
 * generato: pagine, articoli, ricette, schede prodotto. Si aggiorna a ogni pagina scritta dal Core (TpsPagePublisher) e
 * dopo ogni deploy (content-run.php search).
 *
 * Ricerca: tutte le parole devono esserci (in campi diversi va bene); ogni parola vale anche come inizio di parola
 * ("pannell" trova "pannelli"); per le parole lunghe si toglie la vocale finale (singolare/plurale, maschile/femminile);
 * maiuscole e accenti non contano. Ordine: titolo, poi descrizione e sottotitoli, poi testo. Estratto con le parole evidenziate.
 */

final class TpsSearch
{
    private const MAX_BODY = 30000;
    private const MAX_WORDS = 8;

    public function __construct(private readonly PDO $db) {}

    private static function table(): string { return contentTable('search'); }

    public static function migrate(PDO $db): void
    {
        $mysql = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $text = $mysql ? 'MEDIUMTEXT' : 'TEXT';
        $end = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin' : '';
        $db->exec('CREATE TABLE IF NOT EXISTS ' . self::table() . " (path VARCHAR(255) NOT NULL PRIMARY KEY, lang VARCHAR(8) NOT NULL, title VARCHAR(300) NOT NULL,
            description VARCHAR(500) NOT NULL, body $text NOT NULL, norm_title VARCHAR(600) NOT NULL, norm $text NOT NULL, updated_at DATETIME NOT NULL)$end");
    }

    // ------------------------------------------------------------------ testo

    private const FOLD = ['à' => 'a', 'á' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a', 'ą' => 'a', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'ę' => 'e',
        'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c', 'ć' => 'c', 'ñ' => 'n', 'ń' => 'n', 'ł' => 'l', 'ś' => 's', 'ż' => 'z', 'ź' => 'z', 'ÿ' => 'y', 'ý' => 'y', 'œ' => 'o', 'æ' => 'a', 'ß' => 's'];

    /** Forma normalizzata, carattere per carattere (stessa lunghezza del testo: le posizioni coincidono per l'estratto). */
    public static function fold(string $s): string
    {
        $out = '';
        foreach (mb_str_split($s) as $ch) {
            $l = mb_substr(mb_strtolower($ch), 0, 1);
            $l = self::FOLD[$l] ?? $l;
            $out .= preg_match('/^[\p{L}\p{N}]$/u', $l) ? $l : ' ';
        }
        return $out;
    }

    /** Parole della ricerca, normalizzate, con la radice per le parole lunghe. @return list<string> */
    public static function terms(string $q): array
    {
        $words = array_values(array_unique(array_filter(explode(' ', self::fold(mb_substr($q, 0, 100))), fn($w) => mb_strlen($w) >= 2 || ctype_digit($w))));
        $out = [];
        // parole di 1-2 caratteri ("ca", "di", "40"): solo come parola intera (spazio finale), altrimenti troverebbero tutto
        foreach (array_slice($words, 0, self::MAX_WORDS) as $w) $out[] = mb_strlen($w) <= 2 ? $w . ' ' : (mb_strlen($w) >= 5 ? (preg_replace('/[aeiou]$/u', '', $w) ?? $w) : $w);
        return array_values(array_unique($out));
    }

    private static function clean(string $s): string { return trim(preg_replace('/\s+/u', ' ', html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? ''); }

    /**
     * Testi di una pagina dal suo HTML: lingua, titolo (H1, altrimenti <title>), descrizione, sottotitoli e testo di <main>
     * senza script, stili, moduli e navigazione. null se la pagina non va nella ricerca.
     */
    public static function extract(string $html, bool $production): ?array
    {
        if (str_contains($html, 'data-tps-search') || !preg_match('/<main\b[^>]*>(.*)<\/main>/s', $html, $m)) return null;
        if ($production && preg_match('/<meta name="robots" content="[^"]*noindex/', $html)) return null;
        $lang = preg_match('/<html[^>]*\blang="([a-z]{2})"/', $html, $l) ? $l[1] : '';
        $main = preg_replace('#<(script|style|noscript|template|svg|form|nav|button|select|dialog)\b.*?</\1>#s', ' ', $m[1]) ?? '';
        $h1 = preg_match('#<h1\b[^>]*>(.*?)</h1>#s', $main, $x) ? self::clean(strip_tags($x[1])) : '';
        $title = $h1 !== '' ? $h1 : (preg_match('#<title>(.*?)</title>#s', $html, $x) ? self::clean($x[1]) : '');
        $desc = preg_match('/<meta name="description" content="([^"]*)"/', $html, $x) ? self::clean($x[1]) : '';
        preg_match_all('#<h[23]\b[^>]*>(.*?)</h[23]>#s', $main, $hs);
        $heads = self::clean(implode(' · ', array_map('strip_tags', $hs[1])));
        // testo dopo il titolo (le briciole di pane e il titolo stesso non servono nell'estratto); spazio fra i blocchi,
        // nessuno dentro le parole formattate (grassetto, corsivo…)
        $after = preg_match('#</h1>(.*)$#s', $main, $x) ? $x[1] : $main;
        $body = self::clean(strip_tags(preg_replace('#<(?!/?(?:b|i|em|strong|mark|small|abbr|sup|sub|u|s|q|cite|code)\b)#', ' <', $after) ?? ''));
        if ($title === '' && $body === '') return null;
        return ['lang' => $lang, 'title' => mb_substr($title, 0, 300), 'description' => mb_substr($desc, 0, 500), 'headings' => $heads, 'body' => mb_substr($body, 0, self::MAX_BODY)];
    }

    // ------------------------------------------------------------------ indice

    public function index(string $path, string $html, bool $production): bool
    {
        self::migrate($this->db);
        $d = self::extract($html, $production);
        if (!$d) { $this->remove($path); return false; }
        $norm = ' ' . self::fold($d['title']) . ' ' . self::fold($d['description']) . ' ' . self::fold($d['headings']) . ' ' . self::fold($d['body']) . ' ';
        $this->db->prepare('DELETE FROM ' . self::table() . ' WHERE path=?')->execute([$path]);
        $this->db->prepare('INSERT INTO ' . self::table() . ' (path,lang,title,description,body,norm_title,norm,updated_at) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$path, $d['lang'], $d['title'], $d['description'], $d['body'], ' ' . self::fold($d['title']) . ' ', $norm, gmdate('Y-m-d H:i:s')]);
        return true;
    }

    public function remove(string $path): void
    {
        self::migrate($this->db);
        $this->db->prepare('DELETE FROM ' . self::table() . ' WHERE path=?')->execute([$path]);
    }

    /** Ricostruisce l'indice da tutte le pagine del sito (dopo il deploy). @return int pagine nell'indice */
    public function reindex(string $root, bool $production): int
    {
        self::migrate($this->db);
        $root = rtrim($root, '/');
        $seen = []; $n = 0;
        $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            function (SplFileInfo $f) use ($root) {
                $rel = substr($f->getPathname(), strlen($root));
                if ($f->isLink()) return false;
                if ($f->isDir()) return !preg_match('#^/(backend|media|_tps)(/|$)#', $rel);
                return $f->getFilename() === 'index.html';
            }));
        foreach ($it as $f) {
            $path = substr(dirname($f->getPathname()), strlen($root)) . '/';
            $seen[$path] = true;
            if ($this->index($path, (string)file_get_contents($f->getPathname()), $production)) $n++;
        }
        foreach ($this->db->query('SELECT path FROM ' . self::table())->fetchAll(PDO::FETCH_COLUMN) as $p) if (!isset($seen[$p])) $this->remove($p);
        return $n;
    }

    // ------------------------------------------------------------------ ricerca

    /** @return array{total:int,results:list<array{url:string,title:string,snippet:string}>} */
    public function search(string $q, string $lang, int $limit = 20): array
    {
        self::migrate($this->db);
        $terms = self::terms($q);
        if (!$terms) return ['total' => 0, 'results' => []];
        $sql = 'SELECT path,title,description,body,norm_title,norm FROM ' . self::table() . ' WHERE lang=?';
        $args = [$lang];
        foreach ($terms as $t) { $sql .= ' AND norm LIKE ?'; $args[] = '% ' . $t . '%'; }
        $q2 = $this->db->prepare($sql . ' LIMIT 500');
        $q2->execute($args);
        $rows = $q2->fetchAll(PDO::FETCH_ASSOC);
        $phrase = ' ' . implode(' ', array_filter(explode(' ', self::fold($q)))) . ' ';
        foreach ($rows as &$r) {
            $score = 0;
            $nt = $r['norm_title']; $nd = ' ' . self::fold($r['description']) . ' ';
            foreach ($terms as $t) {
                $w = ' ' . $t;
                if (str_contains($nt, $w)) $score += 10;
                if (str_contains($nd, $w)) $score += 4;
                $score += min(5, substr_count($r['norm'], $w));
            }
            if (trim($phrase) !== '' && str_contains($nt, $phrase)) $score += 15;
            elseif (trim($phrase) !== '' && str_contains($r['norm'], $phrase)) $score += 5;
            $r['score'] = $score;
        }
        unset($r);
        usort($rows, fn($a, $b) => $b['score'] <=> $a['score'] ?: strcmp($a['path'], $b['path']));
        $out = [];
        foreach (array_slice($rows, 0, max(1, min(50, $limit))) as $r)
            $out[] = ['url' => $r['path'], 'title' => $r['title'], 'snippet' => self::snippet($r['body'] !== '' ? $r['body'] : $r['description'], $terms)];
        return ['total' => count($rows), 'results' => $out];
    }

    /** Estratto attorno alla prima parola trovata, con escape HTML e le parole in <mark>. */
    public static function snippet(string $text, array $terms, int $len = 220): string
    {
        $norm = ' ' . self::fold($text);
        $pos = null;
        foreach ($terms as $t) { $p = mb_strpos($norm, ' ' . $t); if ($p !== false && ($pos === null || $p < $pos)) $pos = $p; }
        $start = $pos === null ? 0 : max(0, $pos - 60);
        if ($start > 0) { $sp = mb_strpos($text, ' ', $start); if ($sp !== false && $sp < $start + 20) $start = $sp + 1; }
        $piece = mb_substr($text, $start, $len);
        $np = self::fold($piece);
        // segni: inizio e fine di ogni parola trovata (fino alla fine della parola)
        $marks = [];
        foreach ($terms as $t) {
            $off = 0;
            while (($p = mb_strpos(' ' . $np, ' ' . $t, $off)) !== false) {
                $e = $p + mb_strlen(rtrim($t));
                while ($e < mb_strlen($np) && mb_substr($np, $e, 1) !== ' ') $e++;
                $marks[$p] = max($marks[$p] ?? 0, $e);
                $off = $p + 1;
            }
        }
        ksort($marks);
        $h = fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $out = ''; $i = 0;
        foreach ($marks as $s => $e) {
            if ($s < $i) continue;
            $out .= $h(mb_substr($piece, $i, $s - $i)) . '<mark>' . $h(mb_substr($piece, $s, $e - $s)) . '</mark>';
            $i = $e;
        }
        $out .= $h(mb_substr($piece, $i));
        return ($start > 0 ? '… ' : '') . $out . ($start + $len < mb_strlen($text) ? ' …' : '');
    }
}
