<?php
declare(strict_types=1);
// Redirect 301 della build nel .htaccess del sito (content-run.php htaccess, dopo ogni deploy): il blocco si sostituisce,
// le altre regole (dominio, blocco del Core) restano; un blocco con regole estranee è rifiutato; senza blocco si toglie.
require __DIR__ . '/../backend/content/content-core.php';
function ok(bool $v, string $why): void { if (!$v) throw new RuntimeException('FAIL: ' . $why); }
$d = sys_get_temp_dir() . '/tps-ht-' . bin2hex(random_bytes(4));
mkdir($d);
try {
    $base = "RewriteEngine On\nRewriteCond %{HTTP_HOST} ^esempio\\.com\$\nRewriteRule ^ https://www.esempio.com%{REQUEST_URI} [R=301,L]\n\n# BEGIN TPS redirect (scritto dal Core: non modificare a mano)\nRedirect 301 /a/ /b/\n# END TPS redirect\n";
    file_put_contents("$d/.htaccess", $base);
    $block = static fn(array $rules) => "# BEGIN TPS redirect (build: indirizzi cambiati, tradotti o uniti; non modificare a mano)\n<IfModule mod_rewrite.c>\nRewriteEngine On\n" . implode("\n", $rules) . "\n</IfModule>\n# END TPS redirect (build)\n";
    file_put_contents("$d/b.txt", $block(['RewriteRule ^en/pantry/fagioli/?$ /en/pantry/dried-beans/ [R=301,L]', 'RewriteRule ^pl/spizarnia/fagioli/?$ /pl/spizarnia/suszona-fasola/ [R=301,L]']));
    ok(TpsPagePublisher::buildRedirects($d, "$d/b.txt") === 2, 'due redirect');
    $ht = (string)file_get_contents("$d/.htaccess");
    ok(str_starts_with($ht, $base) && str_contains($ht, '/en/pantry/dried-beans/') && is_file("$d/.htaccess.tps-bak"), 'blocco in fondo, resto intatto, copia');
    file_put_contents("$d/b.txt", $block(['RewriteRule ^en/pantry/fave/?$ /en/pantry/dried-broad-beans/ [R=301,L]']));
    TpsPagePublisher::buildRedirects($d, "$d/b.txt");
    $ht = (string)file_get_contents("$d/.htaccess");
    ok(substr_count($ht, '# BEGIN TPS redirect (build') === 1 && !str_contains($ht, 'dried-beans/') && str_contains($ht, 'dried-broad-beans'), 'blocco sostituito, non aggiunto');
    foreach (["RewriteRule ^x https://altro.sito/ [R=301,L]", "Require all granted", "RewriteRule ^en/x/?$ /y/ [R=302,L]"] as $bad) {
        file_put_contents("$d/b.txt", $block([$bad]));
        try { TpsPagePublisher::buildRedirects($d, "$d/b.txt"); ok(false, "regola estranea accettata: $bad"); } catch (RuntimeException $e) { ok(str_contains($e->getMessage(), 'non valido'), 'rifiutato'); }
    }
    unlink("$d/b.txt");
    ok(TpsPagePublisher::buildRedirects($d, "$d/b.txt") === 0 && (string)file_get_contents("$d/.htaccess") === $base, 'senza blocco: si toglie, il file torna com\'era');
    echo "Redirect 301 della build nel .htaccess del sito: inserimento, sostituzione, regole estranee rifiutate, rimozione — OK\n";
} finally { exec('rm -rf ' . escapeshellarg($d)); }
