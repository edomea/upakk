<?php
declare(strict_types=1);
/**
 * TPS SEO Manager — componenti HTML del pannello. La CSP del pannello non ammette script né stili in linea:
 * grafici e barre sono SVG disegnati dal server (attributi, non stili), tooltip con <title>, stili in assets/seo.css.
 */
final class TpsSeoUi
{
    public static function e(mixed $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

    public static function n(int|float $v, int $dec = 0): string { return number_format((float)$v, $dec, ',', '.'); }

    public static function pct(float $v, int $dec = 1): string { return self::n($v * 100, $dec) . '%'; }

    public static function date(string $d): string { $t = DateTimeImmutable::createFromFormat('Y-m-d', substr($d, 0, 10)); return $t ? $t->format('d/m') : $d; }

    /** Variazione rispetto al periodo precedente. $better: 'up' (più è meglio) o 'down' (posizione: meno è meglio). */
    public static function delta(?float $now, ?float $prev, string $better = 'up', bool $percent = true, int $dec = 0): string
    {
        if ($now === null || $prev === null) return '<span class="seo-delta">—</span>';
        if ($percent) {
            if ($prev == 0.0) return $now > 0 ? '<span class="seo-delta up">nuovo</span>' : '<span class="seo-delta">—</span>';
            $d = ($now - $prev) / $prev * 100; $txt = ($d > 0 ? '+' : '') . self::n($d, 0) . '%';
        } else {
            $d = $now - $prev; $txt = $better === 'down' ? self::n(abs($d), $dec) . ($d < 0 ? ' più in alto' : ' più in basso') : ($d > 0 ? '+' : '') . self::n($d, $dec);
        }
        if (abs($d) < 0.05) return '<span class="seo-delta">=</span>';
        $good = $better === 'up' ? $d > 0 : $d < 0;
        return '<span class="seo-delta ' . ($good ? 'up' : 'down') . '">' . ($good ? '▲ ' : '▼ ') . self::e($txt) . '</span>';
    }

    /** Riquadro numero chiave. */
    public static function kpi(string $label, string $value, string $delta = '', string $note = ''): string
    {
        return '<section class="panel metric seo-kpi"><h2>' . self::e($label) . '</h2><strong>' . $value . '</strong><p>' . $delta . ($note !== '' ? ' <span class="seo-muted">' . self::e($note) . '</span>' : '') . '</p></section>';
    }

    /** Barra proporzionale (SVG). */
    public static function bar(float $v, float $max, string $cls = ''): string
    {
        $w = $max > 0 ? max(0.5, min(100, $v / $max * 100)) : 0;
        return '<svg class="seo-bar ' . self::e($cls) . '" viewBox="0 0 100 6" preserveAspectRatio="none" aria-hidden="true"><rect class="seo-bar-bg" width="100" height="6" rx="1"/><rect class="seo-bar-fg" width="' . round($w, 2) . '" height="6" rx="1"/></svg>';
    }

    /**
     * Grafico a linee su giorni.
     * @param list<string> $days
     * @param array<string,array{label:string,cls:string,values:array<string,?float>}> $series una sola scala: misure diverse vanno in grafici separati
     * @param array{invert?:bool,height?:int,format?:callable} $opt invert: asse invertito (posizione)
     */
    public static function chart(array $days, array $series, array $opt = []): string
    {
        $W = (int)($opt['width'] ?? 720); $H = (int)($opt['height'] ?? 220); $pl = 44; $pr = 20; $pt = 12; $pb = 26;
        $n = count($days);
        if ($n === 0) return '';
        $ranges = [];
        foreach ($series as $s) {
            $ax = $s['axis'] ?? 'left';
            foreach ($s['values'] as $v) if ($v !== null) { $ranges[$ax][0] = min($ranges[$ax][0] ?? $v, $v); $ranges[$ax][1] = max($ranges[$ax][1] ?? $v, $v); }
        }
        $invert = !empty($opt['invert']);
        foreach ($ranges as $ax => &$r) {
            if ($invert) { $r[0] = max(1, floor($r[0])); $r[1] = max($r[0] + 1, ceil($r[1])); }
            else { $r[0] = 0; $r[1] = max(1, self::nice($r[1])); }
        }
        unset($r);
        $x = fn(int $i) => $pl + ($n > 1 ? $i * ($W - $pl - $pr) / ($n - 1) : ($W - $pl - $pr) / 2);
        $y = function (float $v, string $ax) use ($ranges, $H, $pt, $pb, $invert): float {
            [$lo, $hi] = $ranges[$ax] ?? [0, 1];
            $f = ($v - $lo) / max(1e-9, $hi - $lo);
            return $invert ? $pt + $f * ($H - $pt - $pb) : $H - $pb - $f * ($H - $pt - $pb);
        };
        $svg = '<svg class="seo-chart" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="' . self::e(implode(', ', array_column($series, 'label'))) . '">';
        // griglia e assi
        foreach ([0, 0.25, 0.5, 0.75, 1] as $f) {
            $gy = $pt + $f * ($H - $pt - $pb);
            $svg .= '<line class="seo-grid" x1="' . $pl . '" x2="' . ($W - $pr) . '" y1="' . round($gy, 1) . '" y2="' . round($gy, 1) . '"/>';
            foreach (['left' => [$pl - 6, 'end'], 'right' => [$W - $pr + 6, 'start']] as $ax => [$tx, $anchor]) {
                if (!isset($ranges[$ax])) continue;
                [$lo, $hi] = $ranges[$ax];
                $val = $invert ? $lo + $f * ($hi - $lo) : $hi - $f * ($hi - $lo);
                $svg .= '<text class="seo-axis" x="' . $tx . '" y="' . round($gy + 4, 1) . '" text-anchor="' . $anchor . '">' . self::e(self::short($val)) . '</text>';
            }
        }
        $step = max(1, (int)ceil($n / 8));
        for ($i = 0; $i < $n; $i += $step) $svg .= '<text class="seo-axis" x="' . round($x($i), 1) . '" y="' . ($H - 6) . '" text-anchor="middle">' . self::e(self::date($days[$i])) . '</text>';
        foreach ($series as $s) {
            $ax = $s['axis'] ?? 'left';
            $pts = []; $dots = '';
            foreach ($days as $i => $d) {
                $v = $s['values'][$d] ?? ($invert ? null : 0.0);
                if ($v === null) { if (count($pts) > 0) $pts[] = null; continue; }
                $px = round($x($i), 1); $py = round($y((float)$v, $ax), 1);
                $pts[] = "$px,$py";
                if ($n <= 31) $dots .= '<circle class="seo-dot ' . self::e($s['cls']) . '" cx="' . $px . '" cy="' . $py . '" r="4"/>';
                $dots .= '<circle class="seo-hit" cx="' . $px . '" cy="' . $py . '" r="10"><title>' . self::e(self::date($d) . ' · ' . $s['label'] . ': ' . (isset($opt['format']) ? ($opt['format'])((float)$v) : self::n((float)$v, $invert ? 1 : 0))) . '</title></circle>';
            }
            // segmenti continui (un giorno senza dati interrompe la linea)
            $seg = [];
            foreach ($pts as $p) { if ($p === null) { if (count($seg) > 1) $svg .= '<polyline class="seo-line ' . self::e($s['cls']) . '" points="' . implode(' ', $seg) . '"/>'; $seg = []; } else $seg[] = $p; }
            if (count($seg) > 1) $svg .= '<polyline class="seo-line ' . self::e($s['cls']) . '" points="' . implode(' ', $seg) . '"/>';
            $svg .= $dots;
        }
        $svg .= '</svg>';
        if (count($series) === 1) return '<div class="seo-chart-wrap">' . $svg . '</div>';
        $legend = '<p class="seo-legend">';
        foreach ($series as $s) $legend .= '<span><svg viewBox="0 0 12 12" aria-hidden="true"><rect class="seo-key ' . self::e($s['cls']) . '" width="12" height="12" rx="2"/></svg> ' . self::e($s['label']) . '</span>';
        return '<div class="seo-chart-wrap">' . $svg . $legend . '</p></div>';
    }

    /** Linea minima di tendenza (posizione: asse invertito). @param array<string,?float> $values */
    public static function spark(array $days, array $values, bool $invert = true): string
    {
        $vals = array_filter(array_map(fn($d) => $values[$d] ?? null, $days), fn($v) => $v !== null);
        if (count($vals) < 2) return '<span class="seo-muted">—</span>';
        $lo = min($vals); $hi = max($vals); $n = count($days);
        $pts = [];
        foreach ($days as $i => $d) {
            if (!isset($values[$d])) continue;
            $f = ($values[$d] - $lo) / max(0.001, $hi - $lo);
            $pts[] = round($i * 100 / max(1, $n - 1), 1) . ',' . round($invert ? 2 + $f * 16 : 18 - $f * 16, 1);
        }
        return '<svg class="seo-spark" viewBox="0 0 100 20" preserveAspectRatio="none" aria-hidden="true"><polyline points="' . implode(' ', $pts) . '"/></svg>';
    }


    // ------------------------------------------------------------------ cruscotto

    /** Stato (colore di stato + icona + etichetta: mai il colore da solo). */
    public const STATUS = ['good' => ['✓', 'seo-st-good'], 'warning' => ['!', 'seo-st-warn'], 'serious' => ['!', 'seo-st-serious'], 'critical' => ['✕', 'seo-st-crit']];

    public static function status(string $level, string $label): string
    {
        [$icon, $cls] = self::STATUS[$level] ?? self::STATUS['warning'];
        return '<span class="seo-status ' . $cls . '"><span class="seo-status-icon" aria-hidden="true">' . $icon . '</span>' . self::e($label) . '</span>';
    }

    /**
     * Riquadro con numero, variazione e tendenza. $hero: numero grande, occupa due colonne.
     * @param list<?float> $trend valori giornalieri (null = giorno senza dati)
     */
    public static function tile(string $label, string $value, string $delta = '', array $trend = [], string $note = '', bool $hero = false, bool $invert = false): string
    {
        $spark = count(array_filter($trend, fn($v) => $v !== null)) >= 2 ? self::trend($trend, $invert, $hero ? 60 : 34, $label) : '';
        return '<section class="panel seo-tile' . ($hero ? ' seo-hero' : '') . '"><h2>' . self::e($label) . '</h2><p class="seo-tile-value">' . $value . '</p>'
            . '<p class="seo-tile-meta">' . $delta . ($note !== '' ? ' <span class="seo-muted">' . self::e($note) . '</span>' : '') . '</p>' . $spark . '</section>';
    }

    /** Tendenza di un riquadro: linea 2px, punto finale, tooltip per giorno. @param list<?float> $values */
    public static function trend(array $values, bool $invert, int $h, string $label): string
    {
        $vals = array_values($values);
        $ok = array_filter($vals, fn($v) => $v !== null);
        $lo = min($ok); $hi = max($ok); $n = count($vals); $W = 300;
        if ($hi - $lo < 1e-9) { $lo -= 1; $hi += 1; }
        $pts = []; $last = null;
        foreach ($vals as $i => $v) {
            if ($v === null) continue;
            $f = ($v - $lo) / ($hi - $lo);
            $x = round(4 + $i * ($W - 8) / max(1, $n - 1), 1);
            $y = round($invert ? 4 + $f * ($h - 8) : $h - 4 - $f * ($h - 8), 1);
            $pts[] = "$x,$y"; $last = [$x, $y];
        }
        return '<svg class="seo-trend" viewBox="0 0 ' . $W . ' ' . $h . '" preserveAspectRatio="none" role="img" aria-label="' . self::e('Tendenza: ' . $label) . '">'
            . '<polyline points="' . implode(' ', $pts) . '"/></svg>';
    }

    /**
     * Barra segmentata (un intero diviso in parti), con legenda: nome, valore e quota per ogni parte.
     * @param list<array{label:string,value:float,cls:string}> $parts
     */
    public static function segbar(array $parts, string $unit = ''): string
    {
        $parts = array_values(array_filter($parts, fn($p) => $p['value'] > 0));
        $tot = array_sum(array_column($parts, 'value'));
        if ($tot <= 0) return '<p class="seo-muted">Nessun dato nel periodo.</p>';
        $W = 1000; $gap = 4; $x = 0.0;
        $usable = $W - $gap * (count($parts) - 1);
        $svg = '<svg class="seo-segbar" viewBox="0 0 ' . $W . ' 28" preserveAspectRatio="none" role="img" aria-label="' . self::e(implode(', ', array_map(fn($p) => $p['label'] . ' ' . self::pct($p['value'] / $tot, 0), $parts))) . '">';
        foreach ($parts as $i => $p) {
            $w = max(2, $p['value'] / $tot * $usable);
            $svg .= '<rect class="seo-seg ' . self::e($p['cls']) . '" x="' . round($x, 1) . '" y="0" width="' . round($w, 1) . '" height="28" rx="4"><title>' . self::e($p['label'] . ': ' . self::n($p['value']) . ($unit !== '' ? " $unit" : '') . ' (' . self::pct($p['value'] / $tot, 0) . ')') . '</title></rect>';
            $x += $w + $gap;
        }
        $svg .= '</svg><ul class="seo-seglegend">';
        foreach ($parts as $p) $svg .= '<li><svg viewBox="0 0 12 12" aria-hidden="true"><rect class="seo-seg ' . self::e($p['cls']) . '" width="12" height="12" rx="3"/></svg><span>' . self::e($p['label']) . '</span><strong>' . self::pct($p['value'] / $tot, 0) . '</strong><span class="seo-muted">' . self::n($p['value']) . '</span></li>';
        return $svg . '</ul>';
    }

    /** Elenco di misure: nome, barra e valore per riga, barre allineate. @param list<array{label:string,value:float,max:float,text:string,cls?:string}> $rows */
    public static function meters(array $rows): string
    {
        if (!$rows) return '<p class="seo-muted">Nessun dato nel periodo.</p>';
        $h = '<ul class="seo-meters">';
        foreach ($rows as $r) {
            $w = $r['max'] > 0 ? max(0.8, min(100, $r['value'] / $r['max'] * 100)) : 0;
            $h .= '<li><span class="seo-meter-name">' . self::e($r['label']) . '</span><svg class="seo-meter" viewBox="0 0 100 10" preserveAspectRatio="none" aria-hidden="true"><rect class="seo-meter-track" width="100" height="10" rx="3"/><rect class="seo-meter-fill ' . self::e($r['cls'] ?? '') . '" width="' . round($w, 2) . '" height="10" rx="3"/></svg><span class="seo-meter-value">' . $r['text'] . '</span></li>';
        }
        return $h . '</ul>';
    }

    /** Misura singola su un massimo, con stato (es. salute SEO su 100, pagine indicizzate su controllate). */
    public static function gaugeTile(string $label, float $value, float $max, string $valueText, string $level, string $statusLabel, string $note = ''): string
    {
        $w = $max > 0 ? max(1, min(100, $value / $max * 100)) : 0;
        $cls = self::STATUS[$level][1] ?? 'seo-st-warn';
        return '<section class="panel seo-tile seo-gauge"><h2>' . self::e($label) . '</h2><p class="seo-tile-value">' . $valueText . '</p>'
            . '<svg class="seo-meter seo-meter-big" viewBox="0 0 100 12" preserveAspectRatio="none" role="img" aria-label="' . self::e("$label: $valueText") . '"><rect class="seo-meter-track" width="100" height="12" rx="4"/><rect class="seo-meter-fill ' . $cls . '" width="' . round($w, 2) . '" height="12" rx="4"/></svg>'
            . '<p class="seo-tile-meta">' . self::status($level, $statusLabel) . ($note !== '' ? ' <span class="seo-muted">' . self::e($note) . '</span>' : '') . '</p></section>';
    }

    private static function nice(float $v): float
    {
        if ($v <= 0) return 1;
        $e = 10 ** floor(log10($v)); $f = $v / $e;
        return ($f <= 1 ? 1 : ($f <= 2 ? 2 : ($f <= 5 ? 5 : 10))) * $e;
    }

    private static function short(float $v): string
    {
        if (abs($v) >= 1000000) return self::n($v / 1000000, 1) . 'M';
        if (abs($v) >= 1000) return self::n($v / 1000, abs($v) >= 10000 ? 0 : 1) . 'k';
        return self::n($v, $v != floor($v) ? 1 : 0);
    }

    /** Tabella semplice. @param list<string> $head @param list<list<string>> $rows celle già in HTML */
    public static function table(array $head, array $rows, string $empty = 'Nessun dato nel periodo.', string $cls = ''): string
    {
        $h = '<div class="audit-scroll"><table class="seo-table ' . self::e($cls) . '"><thead><tr>';
        foreach ($head as $c) $h .= '<th>' . self::e($c) . '</th>';
        $h .= '</tr></thead><tbody>';
        foreach ($rows as $r) $h .= '<tr><td>' . implode('</td><td>', $r) . '</td></tr>';
        if (!$rows) $h .= '<tr><td colspan="' . count($head) . '" class="seo-muted">' . self::e($empty) . '</td></tr>';
        return $h . '</tbody></table></div>';
    }

    /** Percorso o URL mostrato corto, con collegamento alla pagina pubblica. */
    public static function link(string $urlOrPath, string $base): string
    {
        $url = str_starts_with($urlOrPath, 'http') ? $urlOrPath : rtrim($base, '/') . $urlOrPath;
        $label = (string)(parse_url($url, PHP_URL_PATH) ?: '/');
        return '<a href="' . self::e($url) . '" target="_blank" rel="noopener noreferrer" class="seo-url">' . self::e(rawurldecode($label)) . '</a>';
    }

    /** Selettore del periodo e schede. @param array<string,string> $tabs */
    public static function nav(string $section, array $tabs, string $tab, int $days, array $periods = [7, 28, 90]): string
    {
        $h = $tabs ? '<nav class="seo-tabs" aria-label="Schede">' : '';
        foreach ($tabs as $id => $label) $h .= '<a href="?section=' . self::e($section) . '&amp;tab=' . self::e($id) . '&amp;days=' . $days . '"' . ($id === $tab ? ' aria-current="page"' : '') . '>' . self::e($label) . '</a>';
        $h .= ($tabs ? '</nav>' : '') . '<p class="seo-periods">Periodo: ';
        foreach ($periods as $p) $h .= '<a href="?section=' . self::e($section) . '&amp;tab=' . self::e($tab) . '&amp;days=' . $p . '"' . ($p === $days ? ' aria-current="true"' : '') . '>' . ($p === 365 ? '12 mesi' : $p . ' giorni') . '</a> ';
        return $h . '</p>';
    }

    public static function css(): string { return '<link rel="stylesheet" href="./?plugin_asset=tps-seo-manager/seo.css">'; }
}
