<?php
declare(strict_types=1);
/**
 * TPS Core, contenuti — file caricati dall'editor (foto e video) in <sito>/media/AAAA/MM/.
 * Foto JPG, PNG, WebP: ridotte a 2400 px sul lato lungo e ricodificate (via EXIF e posizione GPS) se il server ha GD.
 * Video MP4, WebM. Nella cartella dei media non si esegue nulla (.htaccess). Logica ripresa dal plugin tps-content-editor 1.0.
 */
final class TpsContentMedia
{
    public const MAX_IMAGE = 10 * 1024 * 1024;
    public const MAX_VIDEO = 200 * 1024 * 1024;
    private const IMAGE_EDGE = 2400;

    public function __construct(private readonly TpsContentStore $store, private readonly string $mediaDir, private readonly string $mediaUrl = '/media') {}

    /**
     * Salva e registra un file. $meta: id (facoltativo, altrimenti dal nome), alt (obbligatorio per le foto), author, license.
     * @return array{id:string,kind:string,src:string,width:int,height:int}
     */
    public function store(string $tmp, string $name, int $size, array $meta, string $by, bool $uploaded = true): array
    {
        $head = (string)file_get_contents($tmp, false, null, 0, 16);
        $img = @getimagesize($tmp);
        $kind = $img && in_array($img[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) ? 'image'
            : (substr($head, 4, 4) === 'ftyp' ? 'mp4' : (str_starts_with($head, "\x1A\x45\xDF\xA3") ? 'webm' : ''));
        if ($kind === '') throw new TpsContentInvalid(['tipo di file non ammesso (JPG, PNG, WebP, MP4, WebM)']);
        if ($kind === 'image' && $size > self::MAX_IMAGE) throw new TpsContentInvalid(['foto oltre 10 MB']);
        if ($kind !== 'image' && $size > self::MAX_VIDEO) throw new TpsContentInvalid(['video oltre 200 MB']);
        $id = strtolower(trim((string)($meta['id'] ?? '')));
        if ($id === '') $id = self::idFromName($name);
        if (!preg_match(TpsContentStore::MEDIA_ID, $id)) throw new TpsContentInvalid(['id: solo lettere minuscole, numeri e trattini (almeno 2 caratteri)']);
        $sub = gmdate('Y/m');
        $dir = $this->mediaDir . '/' . $sub;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) throw new RuntimeException('cartella dei media non scrivibile');
        $this->protect();
        $w = $h = 0;
        if ($kind === 'image') {
            [$w, $h] = [$img[0], $img[1]];
            $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$img[2]];
            $file = $id . '-' . bin2hex(random_bytes(3)) . '.' . $ext;
            $dest = $dir . '/' . $file;
            if (!$this->reencode($tmp, $img[2], $dest, $w, $h) && !copy($tmp, $dest)) throw new RuntimeException('salvataggio del file non riuscito');
        } else {
            $file = $id . '-' . bin2hex(random_bytes(3)) . '.' . $kind;
            $dest = $dir . '/' . $file;
            if (!($uploaded ? move_uploaded_file($tmp, $dest) : copy($tmp, $dest))) throw new RuntimeException('salvataggio del file non riuscito');
        }
        @chmod($dest, 0644);
        $src = rtrim($this->mediaUrl, '/') . '/' . $sub . '/' . $file;
        try {
            $this->store->addMedia($id, $kind === 'image' ? 'image' : 'video', $src, (string)($meta['alt'] ?? ''), (string)($meta['author'] ?? ''), (string)($meta['license'] ?? ''), $by);
        } catch (Throwable $e) { @unlink($dest); throw $e; }
        return ['id' => $id, 'kind' => $kind === 'image' ? 'image' : 'video', 'src' => $src, 'width' => $w, 'height' => $h];
    }

    /** Elimina un file non usato da nessun contenuto. */
    public function delete(string $id): void
    {
        $src = $this->store->deleteMedia($id);
        $base = rtrim($this->mediaUrl, '/');
        $path = $this->mediaDir . substr($src, strlen($base));
        if (str_starts_with($src, $base . '/') && !str_contains($src, '..') && is_file($path)) {
            if (class_exists('TpsImageVariants')) TpsImageVariants::remove($path); // varianti responsive della foto
            @unlink($path);
        }
    }

    public static function idFromName(string $name): string
    {
        $id = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower(pathinfo($name, PATHINFO_FILENAME))), '-');
        return substr($id, 0, 70);
    }

    /** Ridimensiona e ricodifica (toglie EXIF e posizione GPS). false = GD non disponibile: si salva il file così com'è. */
    private function reencode(string $src, int $type, string $dest, int &$w, int &$h): bool
    {
        $open = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp'][$type];
        if (!function_exists($open) || !function_exists('imagecreatetruecolor')) return false;
        $im = @$open($src);
        if (!$im) throw new TpsContentInvalid(['immagine non leggibile']);
        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $o = (int)(@exif_read_data($src)['Orientation'] ?? 1);
            $rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
            if ($rot) { $r = imagerotate($im, $rot, 0); if ($r) { imagedestroy($im); $im = $r; } }
        }
        $w = imagesx($im); $h = imagesy($im);
        $k = min(1, self::IMAGE_EDGE / max($w, $h));
        if ($k < 1) {
            $nw = (int)round($w * $k); $nh = (int)round($h * $k);
            $out = imagecreatetruecolor($nw, $nh);
            imagealphablending($out, false); imagesavealpha($out, true);
            imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($im); $im = $out; $w = $nw; $h = $nh;
        }
        $ok = match ($type) { IMAGETYPE_JPEG => imagejpeg($im, $dest, 85), IMAGETYPE_PNG => imagepng($im, $dest, 6), IMAGETYPE_WEBP => imagewebp($im, $dest, 85) };
        imagedestroy($im);
        return $ok;
    }

    /** Nella cartella dei media non si esegue nulla: solo file statici. */
    private function protect(): void
    {
        $f = $this->mediaDir . '/.htaccess';
        if (is_file($f)) return;
        @file_put_contents($f, "# TPS Core: solo foto e video, nessuno script.\nOptions -Indexes -ExecCGI\nRemoveHandler .php .phtml .php3 .php4 .php5 .php7 .php8 .phar .cgi .pl .py\nRemoveType .php .phtml .phar\n<FilesMatch \"(?i)\\.(php[0-9]?|phtml|phar|cgi|pl|py|sh|html?|svg|js)$\">\n  Require all denied\n</FilesMatch>\nHeader set X-Content-Type-Options nosniff\n");
    }
}
