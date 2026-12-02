<?php
declare(strict_types=1);
// Static, non-privileged readiness response. No diagnostics, secrets or paths exposed.
header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
$ready = PHP_VERSION_ID >= 80400 && extension_loaded('pdo_mysql') && extension_loaded('sodium') && extension_loaded('openssl') && defined('PASSWORD_ARGON2ID') && extension_loaded('mbstring') && extension_loaded('curl');
http_response_code($ready ? 200 : 503);
echo $ready ? "TWC backend runtime ready\n" : "TWC backend runtime prerequisites incomplete\n";
