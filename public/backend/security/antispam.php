<?php
declare(strict_types=1);
// TPS Security — AntiSpam (Cloudflare Turnstile). Modulo del Core, sezione Sicurezza dell'Amministratore Tecnico.
// Protegge: accesso al pannello (login) e iscrizione alla newsletter del sito pubblico.
// Chiavi: site key (pubblica) e secret key, salvate cifrate con la chiave d'istanza (antispam.enc).
// Per la newsletter (script separato dal Core) il pannello scrive turnstile.json (0600) nella sua cartella privata.
// Sicurezza contro il blocco: una protezione si attiva solo dopo una verifica Turnstile riuscita con le chiavi salvate.
// Se Cloudflare non risponde (rete), l'accesso NON viene bloccato (password + TOTP restano obbligatori) e l'evento è registrato.
if (PHP_SAPI !== 'cli' && realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) { http_response_code(404); exit; }

const TWC_TURNSTILE_VERIFY = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
const TWC_TURNSTILE_ORIGIN = 'https://challenges.cloudflare.com';
const TWC_ANTISPAM_PLACES = ['login' => 'Accesso al pannello', 'newsletter' => 'Iscrizione alla newsletter'];

function twcAsKey(string $dir): string {
 $p = $dir.'/app.key'; clearstatcache(true, $p);
 if (is_link($p) || !is_file($p) || (fileperms($p) & 0777) !== 0600) throw new RuntimeException('key');
 return webCoreDecodeKey((string)file_get_contents($p));
}
function twcAsSeal(string $s, string $k): string { $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES); return base64_encode($n.sodium_crypto_secretbox($s, $n, $k)); }
function twcAsUnseal(string $s, string $k): string {
 $v = base64_decode($s, true);
 if ($v === false || strlen($v) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) throw new RuntimeException('cipher');
 $p = sodium_crypto_secretbox_open(substr($v, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($v, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $k);
 if ($p === false) throw new RuntimeException('cipher'); return $p;
}
function twcAsWrite(string $path, string $content): void {
 $tmp = dirname($path).'/.'.basename($path).'-'.bin2hex(random_bytes(8)).'.tmp';
 $fp = fopen($tmp, 'xb'); if (!$fp) throw new RuntimeException('write');
 try { chmod($tmp, 0600); if (fwrite($fp, $content) !== strlen($content) || !fflush($fp)) throw new RuntimeException('write'); } finally { fclose($fp); }
 if (!rename($tmp, $path)) { @unlink($tmp); throw new RuntimeException('write'); }
}

/** @return array{site_key?:string,secret?:string,login?:bool,newsletter?:bool,verified_at?:string} */
function twcAntispamLoad(string $dir): array {
 $p = $dir.'/antispam.enc'; if (!file_exists($p)) return [];
 if (is_link($p) || (fileperms($p) & 0777) !== 0600) throw new RuntimeException('antispam config');
 $c = json_decode(twcAsUnseal((string)file_get_contents($p), twcAsKey($dir)), true, 4, JSON_THROW_ON_ERROR);
 return is_array($c) ? $c : [];
}
function twcAntispamSave(string $dir, array $c, ?string $newsletterDir): void {
 $c = ['site_key' => (string)($c['site_key'] ?? ''), 'secret' => (string)($c['secret'] ?? ''), 'login' => (bool)($c['login'] ?? false), 'newsletter' => (bool)($c['newsletter'] ?? false), 'verified_at' => (string)($c['verified_at'] ?? '')];
 twcAsWrite($dir.'/antispam.enc', twcAsSeal(json_encode($c, JSON_THROW_ON_ERROR), twcAsKey($dir)));
 if ($newsletterDir !== null) {
  if (!is_dir($newsletterDir) && !mkdir($newsletterDir, 0700, true)) throw new RuntimeException('newsletter dir');
  $public = $c['newsletter'] && $c['site_key'] !== '' && $c['secret'] !== '' ? ['site_key' => $c['site_key'], 'secret' => $c['secret'], 'newsletter' => true] : ['newsletter' => false];
  twcAsWrite($newsletterDir.'/turnstile.json', json_encode($public, JSON_THROW_ON_ERROR));
 }
}
function twcAntispamValidKeys(string $site, string $secret): bool {
 return (bool)preg_match('/^[0-9]x[A-Za-z0-9_-]{10,60}$/D', $site) && (bool)preg_match('/^[0-9]x[A-Za-z0-9_-]{20,80}$/D', $secret);
}
function twcAntispamReady(array $c): bool { return ($c['site_key'] ?? '') !== '' && ($c['secret'] ?? '') !== ''; }
function twcAntispamEnforced(array $c, string $place): bool { return twcAntispamReady($c) && !empty($c[$place]); }

/**
 * Verifica un token Turnstile.
 * @return string 'ok' | 'invalid' | 'unavailable' (Cloudflare non raggiungibile: chi chiama decide se lasciar passare)
 */
function twcAntispamVerify(array $c, string $token, string $ip, string $action, string $host, callable $http): string {
 if (!twcAntispamReady($c)) return 'invalid';
 if ($token === '' || strlen($token) > 2048) return 'invalid';
 try {
  $r = $http('POST', TWC_TURNSTILE_VERIFY, ['Content-Type: application/x-www-form-urlencoded'],
   http_build_query(['secret' => $c['secret'], 'response' => $token, 'remoteip' => filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '', 'idempotency_key' => bin2hex(random_bytes(16))]));
 } catch (Throwable) { return 'unavailable'; }
 if ($r['status'] >= 500 || $r['status'] === 0) return 'unavailable';
 $j = json_decode($r['body'], true);
 if (!is_array($j)) return 'unavailable';
 if (($j['success'] ?? false) !== true) return 'invalid';
 // Il token deve provenire da questo sito e da questo modulo (le chiavi di prova Cloudflare non riportano hostname/action reali).
 $testKey = str_starts_with((string)$c['site_key'], '1x0000000000');
 if (!$testKey && isset($j['hostname']) && strcasecmp((string)$j['hostname'], $host) !== 0) return 'invalid';
 if (!$testKey && isset($j['action']) && $j['action'] !== '' && $j['action'] !== $action) return 'invalid';
 return 'ok';
}
/** Content-Security-Policy del pannello: Cloudflare ammesso solo dove serve il widget. */
function twcAntispamCsp(bool $widget): string {
 $cf = $widget ? ' '.TWC_TURNSTILE_ORIGIN : '';
 return "default-src 'none'; style-src 'self'; script-src 'self'$cf; img-src 'self'; frame-src".($widget ? $cf : " 'none'")."; connect-src 'self'$cf; base-uri 'none'; form-action 'self'; frame-ancestors 'none'";
}
/** Widget Turnstile da inserire in un modulo (il token arriva nel campo cf-turnstile-response). */
function twcAntispamWidget(array $c, string $action): string {
 if (!twcAntispamReady($c)) return '';
 return '<div class="cf-turnstile" data-sitekey="'.htmlspecialchars((string)$c['site_key'], ENT_QUOTES, 'UTF-8').'" data-action="'.htmlspecialchars($action, ENT_QUOTES, 'UTF-8').'" data-theme="auto" data-size="flexible"></div>'
  .'<script src="'.TWC_TURNSTILE_ORIGIN.'/turnstile/v0/api.js" async defer></script>';
}
