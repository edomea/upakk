<?php
declare(strict_types=1);
/**
 * TPS Image Optimizer — varianti responsive di una foto con GD (contratto images.variants del Core, backend/image-variants.php).
 *
 *  - <nome>-<w>.webp (e .avif se il server lo sa scrivere) accanto all'originale, per le larghezze più strette dell'originale;
 *  - l'originale non si tocca mai; una variante si rifà solo se manca, è vuota o è più vecchia dell'originale;
 *  - scrittura atomica: file temporaneo nella stessa cartella, poi rename (mai una variante a metà sul sito);
 *  - memoria: si controlla prima di aprire la foto (una 2400×1600 occupa circa 15 MB in GD) e si libera subito.
 */
final class TpsImgEncoder
{
    public const TYPES = ['avif', 'webp'];
    /** Foto oltre questo numero di pixel non si aprono (memoria). */
    public const MAX_PIXELS = 40_000_000;

    /** @var array<string,bool> */ private static array $can = [];

    /** Formato scrivibile da questo server (prova vera di scrittura e rilettura, una volta per richiesta). */
    public static function canWrite(string $type): bool
    {
        if (isset(self::$can[$type])) return self::$can[$type];
        $fn = ['webp' => 'imagewebp', 'avif' => 'imageavif'][$type] ?? null;
        $ok = false;
        if ($fn && function_exists($fn) && function_exists('imagecreatetruecolor')) {
            $tmp = tempnam(sys_get_temp_dir(), 'tps-img-');
            try {
                $im = imagecreatetruecolor(8, 8);
                imagefill($im, 0, 0, imagecolorallocate($im, 200, 120, 40));
                $ok = @$fn($im, $tmp, 60) && filesize($tmp) > 0 && @getimagesize($tmp) !== false;
                imagedestroy($im);
            } catch (Throwable) { $ok = false; }
            finally { if ($tmp) @unlink($tmp); }
        }
        return self::$can[$type] = $ok;
    }

    /** Solo per i test: formati come se il server li supportasse o no. */
    public static function forceSupport(array $map): void { self::$can = $map + self::$can; }

    /** Stato del server per il pannello. */
    public static function server(): array
    {
        $gd = function_exists('gd_info') ? gd_info() : [];
        return [
            'gd' => (bool)$gd, 'gd_version' => (string)($gd['GD Version'] ?? ''),
            'jpeg' => function_exists('imagecreatefromjpeg'), 'png' => function_exists('imagecreatefrompng'), 'webp_read' => function_exists('imagecreatefromwebp'),
            'webp' => self::canWrite('webp'), 'avif' => self::canWrite('avif'), 'exif' => function_exists('exif_read_data'),
            'memory' => self::memoryLimit(), 'memory_raw' => (string)ini_get('memory_limit'), 'time' => (int)ini_get('max_execution_time'), 'php' => PHP_VERSION,
        ];
    }

    public static function memoryLimit(): int
    {
        $v = trim((string)ini_get('memory_limit'));
        if ($v === '' || $v === '-1') return PHP_INT_MAX;
        $n = (int)$v;
        return match (strtolower(substr($v, -1))) { 'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n };
    }

    /** C'è memoria per aprire una foto w×h e scriverne una variante? (GD: circa 5 byte per pixel, più margine). */
    public static function fits(int $w, int $h, int $maxVariant): bool
    {
        if ($w * $h > self::MAX_PIXELS) return false;
        $need = (int)($w * $h * 5.2) + (int)($maxVariant * $maxVariant * 5.2) + 8 * 1024 * 1024;
        return memory_get_usage(true) + $need < self::memoryLimit();
    }

    /** Orientamento EXIF di un JPG (1 = normale). */
    public static function orientation(string $file): int
    {
        if (!function_exists('exif_read_data')) return 1;
        $e = @exif_read_data($file);
        return is_array($e) ? (int)($e['Orientation'] ?? 1) : 1;
    }

    /** Larghezze da creare per un originale largo $w: solo più strette dell'originale. @return list<int> */
    public static function widthsFor(int $w, array $widths): array
    {
        $out = array_values(array_filter(array_map('intval', $widths), fn($x) => $x >= 16 && $x < $w));
        sort($out);
        return $out;
    }

    /** Varianti previste per un originale: [[w, type, path]]. */
    public static function plan(string $file, int $w, array $widths, array $types): array
    {
        $out = [];
        foreach (self::widthsFor($w, $widths) as $vw) foreach ($types as $t) $out[] = [$vw, $t, TpsImageVariants::path($file, $vw, $t)];
        return $out;
    }

    /** Una variante è da rifare se manca, è vuota, è un collegamento o è più vecchia dell'originale. */
    public static function stale(string $variant, int $origMtime): bool
    {
        return !is_file($variant) || is_link($variant) || (int)filesize($variant) === 0 || (int)filemtime($variant) < $origMtime;
    }

    /**
     * Crea le varianti mancanti o vecchie di un originale.
     * @param array<string,int> $quality per formato (webp, avif)
     * @return array{made:int,kept:int,pending:int,error:string,width:int,height:int,variants:list<array{w:int,type:string,bytes:int}>}
     */
    public static function variants(string $file, array $widths, array $types, array $quality, ?float $deadline = null): array
    {
        $res = ['made' => 0, 'kept' => 0, 'pending' => 0, 'error' => '', 'width' => 0, 'height' => 0, 'variants' => []];
        $info = @getimagesize($file);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) { $res['error'] = 'formato non gestito'; return $res; }
        [$w, $h] = [(int)$info[0], (int)$info[1]];
        // JPG con rotazione EXIF: la foto mostrata dal browser è ruotata, le varianti devono esserlo uguale
        $rot = 0;
        if ($info[2] === IMAGETYPE_JPEG) $rot = [3 => 180, 6 => -90, 8 => 90][self::orientation($file)] ?? 0;
        if ($rot === 90 || $rot === -90) [$w, $h] = [$h, $w];
        $res['width'] = $w; $res['height'] = $h;
        $types = array_values(array_filter($types, [self::class, 'canWrite']));
        $plan = self::plan($file, $w, $widths, $types);
        if (!$plan) return $res;
        $mtime = (int)filemtime($file);
        $todo = [];
        foreach ($plan as [$vw, $t, $path]) {
            if (self::stale($path, $mtime)) $todo[] = [$vw, $t, $path];
            else { $res['kept']++; $res['variants'][] = ['w' => $vw, 'type' => $t, 'bytes' => (int)filesize($path)]; }
        }
        if (!$todo) return $res;
        if (!self::fits($w, $h, max(array_column($todo, 0)))) { $res['error'] = sprintf('memoria insufficiente per %d×%d px (memory_limit %s)', $w, $h, ini_get('memory_limit')); $res['pending'] = count($todo); return $res; }
        $open = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp'][$info[2]];
        if (!function_exists($open)) { $res['error'] = 'GD non legge questo formato'; $res['pending'] = count($todo); return $res; }
        $src = @$open($file);
        if (!$src) { $res['error'] = 'foto non leggibile'; $res['pending'] = count($todo); return $res; }
        try {
            if ($rot) { $r = imagerotate($src, $rot, 0); if ($r) { imagedestroy($src); $src = $r; } }
            if (!imageistruecolor($src)) imagepalettetotruecolor($src);
            $alpha = $info[2] !== IMAGETYPE_JPEG;
            $perm = fileperms($file) & 0666;
            foreach ($todo as $i => [$vw, $t, $path]) {
                if ($deadline !== null && microtime(true) > $deadline) { $res['pending'] = count($todo) - $i; break; }
                $vh = max(1, (int)round($h * $vw / $w));
                $dst = imagecreatetruecolor($vw, $vh);
                if ($alpha) { imagealphablending($dst, false); imagesavealpha($dst, true); imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127)); }
                imagecopyresampled($dst, $src, 0, 0, 0, 0, $vw, $vh, imagesx($src), imagesy($src));
                try { $bytes = self::write($dst, $t, $path, (int)($quality[$t] ?? 75), $perm, $mtime); }
                finally { imagedestroy($dst); }
                $res['made']++;
                $res['variants'][] = ['w' => $vw, 'type' => $t, 'bytes' => $bytes];
            }
        } catch (Throwable $e) {
            $res['error'] = mb_substr($e->getMessage(), 0, 160);
        } finally {
            imagedestroy($src);
        }
        usort($res['variants'], fn($a, $b) => [$a['type'], $a['w']] <=> [$b['type'], $b['w']]);
        return $res;
    }

    /** Scrittura atomica nella cartella dell'originale: temporaneo nascosto, controllo, rename. @return int byte scritti */
    private static function write(GdImage $im, string $type, string $path, int $q, int $perm, int $origMtime): int
    {
        $tmp = dirname($path) . '/.tps-img-' . bin2hex(random_bytes(6)) . '.tmp';
        try {
            $ok = $type === 'avif' ? @imageavif($im, $tmp, max(0, min(100, $q)), 6) : @imagewebp($im, $tmp, max(0, min(100, $q)));
            clearstatcache(true, $tmp);
            if (!$ok || !is_file($tmp) || filesize($tmp) === 0) throw new RuntimeException("scrittura $type non riuscita");
            @chmod($tmp, $perm ?: 0644);
            // mai più vecchia dell'originale (orologi sfasati): altrimenti il Core la considererebbe superata
            @touch($tmp, max(time(), $origMtime));
            if (!rename($tmp, $path)) throw new RuntimeException('rinomina della variante non riuscita');
            clearstatcache(true, $path);
            return (int)filesize($path);
        } finally {
            if (is_file($tmp)) @unlink($tmp);
        }
    }
}
