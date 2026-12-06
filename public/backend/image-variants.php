<?php
declare(strict_types=1);
/**
 * TPS Core — varianti responsive delle foto (contratto "images.variants", docs/tps/IMMAGINI.md).
 *
 * Convenzione: accanto a un originale raster <cartella>/<nome>.<jpg|jpeg|png|webp> le varianti sono
 *   <cartella>/<nome>-<larghezza>.webp   e   <cartella>/<nome>-<larghezza>.avif
 * con <larghezza> in pixel (2–4 cifre), sempre più stretta dell'originale. Le crea un plugin con la capacità
 * "images.variants" (es. tps-image-optimizer) o la build del tema (foto Wikimedia in /foto/). L'originale non si tocca mai.
 *
 * Il Core non dipende dal plugin:
 *  - le varianti si usano solo se un plugin con la capacità "images.variants" è acceso (plugin spento = sito come prima);
 *  - si usano solo le varianti che esistono davvero su disco, non vuote e non più vecchie dell'originale:
 *    un <source> che punta a un file inesistente rompe la foto (il browser non torna al JPG).
 * Dopo un caricamento il Core chiede al plugin di creare subito le varianti (servizio "images.optimize"), se c'è.
 */
final class TpsImageVariants
{
    public const CAPABILITY = 'images.variants';
    /** Formati delle varianti, nell'ordine dei <source> (il browser prende il primo che conosce). */
    public const TYPES = ['avif' => 'image/avif', 'webp' => 'image/webp'];
    public const ORIGINAL = '/\.(jpe?g|png|webp)$/iD';

    private static ?string $privateDir = null;
    private static ?string $pluginsDir = null;
    private static ?bool $active = null;

    /** Cartella privata e dei plugin dell'installazione (se non indicate: ambiente corrente e backend/plugins). */
    public static function configure(?string $privateDir, ?string $pluginsDir = null): void
    {
        self::$privateDir = $privateDir;
        if ($pluginsDir !== null) self::$pluginsDir = $pluginsDir;
        self::$active = null;
    }

    /** Un plugin con la capacità images.variants è acceso (attivato, non spento, non in quarantena)? */
    public static function active(): bool
    {
        if (self::$active !== null) return self::$active;
        $priv = self::$privateDir;
        if ($priv === null && defined('WEB_CORE_ENVIRONMENT') && function_exists('webCorePrivateDir')) {
            try { $priv = webCorePrivateDir((string)WEB_CORE_ENVIRONMENT); } catch (Throwable) { $priv = null; }
        }
        return self::$active = $priv !== null && self::providers($priv, self::$pluginsDir ?? __DIR__ . '/plugins') !== [];
    }

    /** Plugin accesi che dichiarano la capacità. @return list<string> */
    public static function providers(string $privateDir, string $pluginsDir): array
    {
        $f = rtrim($privateDir, '/') . '/plugin-runtime.json';
        if (!is_file($f) || is_link($f)) return [];
        $state = json_decode((string)file_get_contents($f), true);
        $out = [];
        foreach ((array)($state['plugins'] ?? []) as $id => $s) {
            if (!is_string($id) || !preg_match('/^[a-z][a-z0-9-]{2,62}$/D', $id) || !is_array($s) || empty($s['enabled']) || !empty($s['quarantined'])) continue;
            $mf = $pluginsDir . '/' . $id . '/twc-plugin.json';
            $m = is_file($mf) && !is_link($mf) ? json_decode((string)file_get_contents($mf), true) : null;
            if (is_array($m) && in_array(self::CAPABILITY, (array)($m['capabilities'] ?? []), true)) $out[] = $id;
        }
        return $out;
    }

    /** true se il file è una variante (nome-<w>.webp|avif) di un originale presente nella stessa cartella. */
    public static function isVariant(string $file): bool
    {
        if (!preg_match('/^(.+)-(\d{2,4})\.(webp|avif)$/D', basename($file), $m)) return false;
        $dir = dirname($file);
        foreach (['jpg', 'jpeg', 'png', 'webp', 'JPG', 'JPEG', 'PNG', 'WEBP'] as $ext) if (is_file("$dir/{$m[1]}.$ext")) return true;
        return false;
    }

    /** Percorso della variante di un originale. */
    public static function path(string $original, int $width, string $type): string
    {
        if (!isset(self::TYPES[$type]) || $width < 10 || $width > 9999) throw new InvalidArgumentException('variante non valida');
        return dirname($original) . '/' . pathinfo($original, PATHINFO_FILENAME) . '-' . $width . '.' . $type;
    }

    /**
     * Varianti esistenti di un originale, per formato, dalla più stretta: non vuote, non collegamenti, non più vecchie
     * dell'originale. @return array<string,list<array{w:int,file:string}>>
     */
    public static function files(string $original): array
    {
        if (!preg_match(self::ORIGINAL, $original) || !is_file($original) || is_link($original)) return [];
        $stem = pathinfo($original, PATHINFO_FILENAME);
        $dir = dirname($original);
        $mtime = (int)filemtime($original);
        $out = [];
        foreach (array_keys(self::TYPES) as $type) {
            foreach (glob($dir . '/' . addcslashes($stem, '*?[]\\') . '-*.' . $type) ?: [] as $f) {
                if (!preg_match('/^' . preg_quote($stem, '/') . '-(\d{2,4})\.' . $type . '$/D', basename($f), $m)) continue;
                if (is_link($f) || !is_file($f) || (int)filesize($f) === 0 || (int)filemtime($f) < $mtime) continue;
                $out[$type][] = ['w' => (int)$m[1], 'file' => $f];
            }
            if (isset($out[$type])) usort($out[$type], fn($a, $b) => $a['w'] <=> $b['w']);
        }
        return $out;
    }

    /**
     * Varianti con il loro indirizzo, se un plugin images.variants è acceso. $url è l'indirizzo dell'originale.
     * @return array{srcset?:list<array{w:int,src:string}>,avif?:list<array{w:int,src:string}>} (srcset = WebP)
     */
    public static function forUrl(string $original, string $url): array
    {
        if (!self::active()) return [];
        $base = substr($url, 0, strrpos($url, '/') + 1);
        $out = [];
        foreach (self::files($original) as $type => $list) {
            $out[$type === 'webp' ? 'srcset' : 'avif'] = array_map(fn($v) => ['w' => $v['w'], 'src' => $base . basename($v['file'])], $list);
        }
        return $out;
    }

    /** Cancella le varianti di un originale (quando si cancella l'originale). @return int file cancellati */
    public static function remove(string $original): int
    {
        if (!preg_match(self::ORIGINAL, $original)) return 0;
        $stem = pathinfo($original, PATHINFO_FILENAME);
        $n = 0;
        foreach (array_keys(self::TYPES) as $type) foreach (glob(dirname($original) . '/' . addcslashes($stem, '*?[]\\') . '-*.' . $type) ?: [] as $f) {
            if (preg_match('/^' . preg_quote($stem, '/') . '-\d{2,4}\.' . $type . '$/D', basename($f)) && !is_link($f) && @unlink($f)) $n++;
        }
        return $n;
    }

    /** Attributo srcset da un elenco di varianti. */
    public static function srcset(array $list): string
    {
        return implode(', ', array_map(fn($v) => $v['src'] . ' ' . (int)$v['w'] . 'w', $list));
    }

    /**
     * Subito dopo un caricamento: il plugin crea le varianti (servizio "images.optimize", fn(string $file): array).
     * Mai bloccante: un errore del plugin non ferma il caricamento (il cron del plugin ci riprova).
     */
    public static function notify(?object $runtime, string $file): void
    {
        if (!$runtime || !property_exists($runtime, 'services')) return;
        $factory = $runtime->services['images.optimize'] ?? null;
        if (!is_callable($factory)) return;
        try {
            $fn = $factory();
            if (is_callable($fn)) $fn($file);
        } catch (Throwable $e) {
            error_log('TPS immagini: varianti non create subito (' . get_class($e) . '): ci pensa il cron');
        }
    }
}
