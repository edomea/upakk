<?php
/**
 * Newsletter uPakk con doppio consenso (double opt-in), senza servizi esterni.
 *
 * POST action=subscribe   email, consent=1, lang, source  -> salva "in attesa" e invia l'email di conferma
 * GET  action=confirm&t=  -> conferma l'iscrizione         -> /newsletter/?stato=confermata
 * GET  action=unsubscribe&t= (anche POST one-click RFC 8058) -> /newsletter/?stato=cancellata
 * POST action=send        (header X-Newsletter-Token)      -> invia un messaggio agli iscritti confermati, a blocchi
 * GET  action=health|stats (header X-Newsletter-Token)     -> stato del modulo e conteggi
 * GET  action=antispam                                    -> site key Turnstile se la protezione è attiva (TPS Security — AntiSpam)
 *
 * Dati: ~/upakk-private/<www|staging>/newsletter.sqlite (fuori dalla cartella pubblica).
 * Chiave per invio/statistiche: ~/upakk-private/<www|staging>/newsletter.key (scritta dal workflow di pubblicazione).
 */
declare(strict_types=1);

const NL_FROM = 'info@upakk.com';
const NL_FROM_NAME = 'uPakk';
const NL_CONSENT_VERSION = '2026-12-02';
const NL_LANGS = ['it', 'en', 'pl', 'es', 'fr'];
const NL_PAGE = ['it' => '/newsletter/', 'en' => '/en/newsletter/', 'pl' => '/pl/newsletter/', 'es' => '/es/boletin/', 'fr' => '/fr/lettre/'];
const NL_BATCH = 40;

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

$host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
$envName = str_starts_with($host, 'staging.') ? 'staging' : 'www';
$home = dirname(__DIR__, 2);
$dir = $home . '/upakk-private/' . $envName;
$base = 'https://' . ($envName === 'staging' ? 'staging.upakk.com' : 'www.upakk.com');

function out(int $code, array $data): never {
  http_response_code($code);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}
function back(string $lang, string $state): never {
  global $base;
  header('Location: ' . $base . (NL_PAGE[$lang] ?? NL_PAGE['it']) . '?stato=' . rawurlencode($state), true, 303);
  exit;
}
/** Configurazione Turnstile scritta dal pannello TPS (Sicurezza → AntiSpam). */
function antispam(): array {
  global $dir;
  $f = $dir . '/turnstile.json';
  if (!is_file($f) || is_link($f)) return [];
  $c = json_decode((string) file_get_contents($f), true);
  return is_array($c) && ($c['newsletter'] ?? false) === true && is_string($c['site_key'] ?? null) && is_string($c['secret'] ?? null) ? $c : [];
}
/** 'ok' | 'invalid' | 'unavailable' (Cloudflare non raggiungibile: l'iscrizione resta protetta da doppio consenso e limite di tentativi). */
function antispamVerify(array $c, string $token, string $host): string {
  if ($token === '' || strlen($token) > 2048) return 'invalid';
  $h = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
  curl_setopt_array($h, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
    CURLOPT_POSTFIELDS => http_build_query(['secret' => $c['secret'], 'response' => $token, 'remoteip' => $_SERVER['REMOTE_ADDR'] ?? ''])]);
  $body = curl_exec($h); $code = (int) curl_getinfo($h, CURLINFO_RESPONSE_CODE); curl_close($h);
  if ($body === false || $code >= 500 || $code === 0) return 'unavailable';
  $j = json_decode((string) $body, true);
  if (!is_array($j)) return 'unavailable';
  if (($j['success'] ?? false) !== true) return 'invalid';
  $test = str_starts_with($c['site_key'], '1x0000000000');
  if (!$test && isset($j['hostname']) && strcasecmp((string) $j['hostname'], $host) !== 0) return 'invalid';
  if (!$test && !empty($j['action']) && $j['action'] !== 'newsletter') return 'invalid';
  return 'ok';
}
function db(): PDO {
  global $dir;
  if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) out(500, ['state' => 'errore', 'error' => 'sqlite non disponibile']);
  if (!is_dir($dir) && !mkdir($dir, 0700, true)) out(500, ['state' => 'errore', 'error' => 'cartella privata']);
  $pdo = new PDO('sqlite:' . $dir . '/newsletter.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
  $pdo->exec('PRAGMA journal_mode=WAL');
  $pdo->exec('CREATE TABLE IF NOT EXISTS subscribers (
    id INTEGER PRIMARY KEY, email TEXT UNIQUE NOT NULL, lang TEXT NOT NULL DEFAULT \'it\', status TEXT NOT NULL,
    token TEXT UNIQUE NOT NULL, source TEXT, consent_version TEXT, consent_at TEXT, consent_ip_hash TEXT,
    confirmed_at TEXT, unsubscribed_at TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
  $pdo->exec('CREATE TABLE IF NOT EXISTS attempts (ip_hash TEXT NOT NULL, at INTEGER NOT NULL)');
  $pdo->exec('CREATE TABLE IF NOT EXISTS sends (id INTEGER PRIMARY KEY, subject TEXT, recipients INTEGER, test INTEGER, at TEXT)');
  return $pdo;
}
function now(): string { return gmdate('Y-m-d\TH:i:s\Z'); }
function ipHash(): string {
  // Solo un'impronta dell'IP (con sale locale), per il limite di tentativi e come prova del consenso.
  global $dir;
  $saltFile = $dir . '/newsletter.salt';
  if (!is_file($saltFile)) { @file_put_contents($saltFile, bin2hex(random_bytes(16))); @chmod($saltFile, 0600); }
  return hash('sha256', (string) @file_get_contents($saltFile) . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
}
function authorized(): bool {
  global $dir;
  $key = is_file($dir . '/newsletter.key') ? trim((string) file_get_contents($dir . '/newsletter.key')) : '';
  $given = $_SERVER['HTTP_X_NEWSLETTER_TOKEN'] ?? '';
  return strlen($key) >= 32 && is_string($given) && hash_equals($key, $given);
}
function mime(string $s): string { return '=?UTF-8?B?' . base64_encode($s) . '?='; }
function sendMail(string $to, string $subject, string $html, string $text, ?string $unsubUrl = null): bool {
  $boundary = 'upk' . bin2hex(random_bytes(8));
  $headers = [
    'From: ' . mime(NL_FROM_NAME) . ' <' . NL_FROM . '>',
    'Reply-To: ' . NL_FROM,
    'MIME-Version: 1.0',
    'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
  ];
  if ($unsubUrl) {
    $headers[] = 'List-Unsubscribe: <' . $unsubUrl . '>, <mailto:' . NL_FROM . '?subject=unsubscribe>';
    $headers[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
  }
  $body = "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text))
    . "--$boundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html))
    . "--$boundary--\r\n";
  return mail($to, mime($subject), $body, implode("\r\n", $headers), '-f' . NL_FROM);
}
function layout(string $lang, string $inner, string $footer): string {
  return '<!doctype html><html lang="' . $lang . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
    . '<body style="margin:0;background:#f5efe4;font-family:Arial,Helvetica,sans-serif;color:#1d1a17">'
    . '<div style="max-width:600px;margin:0 auto;padding:24px">'
    . '<p style="font-size:22px;font-weight:bold;color:#b3261e;margin:0 0 16px">uPakk</p>'
    . '<div style="background:#fff;border-radius:12px;padding:24px;line-height:1.55">' . $inner . '</div>'
    . '<p style="font-size:12px;color:#6b625a;margin-top:16px">' . $footer . '</p></div></body></html>';
}
const NL_TEXT = [
  'it' => ['subject' => 'Conferma la tua iscrizione a uPakk', 'hello' => 'Ciao,', 'body' => 'grazie per esserti iscritto alla newsletter di uPakk: ricette, tradizioni e storie dalla Calabria. Per completare l\'iscrizione conferma il tuo indirizzo:', 'button' => 'Confermo l\'iscrizione', 'ignore' => 'Se non sei stato tu, ignora questa email: senza conferma non riceverai nulla.', 'footer' => 'uPakk – Aloisio sas, Via Togliatti 19, 88811 Cirò Marina (KR), Italia', 'unsub' => 'Cancellati dalla newsletter'],
  'en' => ['subject' => 'Confirm your uPakk subscription', 'hello' => 'Hi,', 'body' => 'thank you for subscribing to the uPakk newsletter: recipes, traditions and stories from Calabria. To complete your subscription, please confirm your address:', 'button' => 'Confirm my subscription', 'ignore' => 'If this wasn\'t you, just ignore this email: without confirmation you won\'t receive anything.', 'footer' => 'uPakk – Aloisio sas, Via Togliatti 19, 88811 Cirò Marina (KR), Italy', 'unsub' => 'Unsubscribe from the newsletter'],
  'pl' => ['subject' => 'Potwierdź zapis do newslettera uPakk', 'hello' => 'Cześć,', 'body' => 'dziękujemy za zapis do newslettera uPakk: przepisy, tradycje i historie z Kalabrii. Aby dokończyć zapis, potwierdź swój adres:', 'button' => 'Potwierdzam zapis', 'ignore' => 'Jeśli to nie Ty, zignoruj tę wiadomość: bez potwierdzenia nic nie otrzymasz.', 'footer' => 'uPakk – Aloisio sas, Via Togliatti 19, 88811 Cirò Marina (KR), Włochy', 'unsub' => 'Wypisz się z newslettera'],
];
function txt(string $lang): array { return NL_TEXT[$lang] ?? NL_TEXT['it']; }

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($action === 'antispam') {
  $c = antispam();
  header('Cache-Control: public, max-age=300');
  out(200, ['site_key' => $c['site_key'] ?? null]);
}

if ($action === 'subscribe' && $method === 'POST') {
  $pdo = db();
  if (!empty($_POST['website'])) out(200, ['state' => 'inviata']); // honeypot: i robot ricevono la stessa risposta
  $as = antispam();
  if ($as) {
    $v = antispamVerify($as, (string) ($_POST['cf-turnstile-response'] ?? ''), parse_url($base, PHP_URL_HOST));
    if ($v === 'invalid') out(422, ['state' => 'antispam']);
  }
  $email = strtolower(trim((string) ($_POST['email'] ?? '')));
  $lang = in_array($_POST['lang'] ?? '', NL_LANGS, true) ? $_POST['lang'] : 'it';
  $source = substr(preg_replace('/[^a-z0-9:_-]/i', '', (string) ($_POST['source'] ?? 'sito')), 0, 60);
  if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) out(422, ['state' => 'email']);
  if (($_POST['consent'] ?? '') !== '1') out(422, ['state' => 'consenso']);
  $ip = ipHash();
  $pdo->prepare('DELETE FROM attempts WHERE at < ?')->execute([time() - 3600]);
  $n = $pdo->prepare('SELECT COUNT(*) FROM attempts WHERE ip_hash = ?'); $n->execute([$ip]);
  if ((int) $n->fetchColumn() >= 5) out(429, ['state' => 'troppe']);
  $pdo->prepare('INSERT INTO attempts (ip_hash, at) VALUES (?, ?)')->execute([$ip, time()]);

  $row = $pdo->prepare('SELECT * FROM subscribers WHERE email = ?'); $row->execute([$email]); $s = $row->fetch();
  if ($s && $s['status'] === 'confirmed') out(200, ['state' => 'inviata']); // nessuna rivelazione di chi è già iscritto
  $token = bin2hex(random_bytes(24));
  if ($s) {
    $pdo->prepare('UPDATE subscribers SET lang=?, status=\'pending\', token=?, source=?, consent_version=?, consent_at=?, consent_ip_hash=?, unsubscribed_at=NULL, updated_at=? WHERE id=?')
      ->execute([$lang, $token, $source, NL_CONSENT_VERSION, now(), $ip, now(), $s['id']]);
  } else {
    $pdo->prepare('INSERT INTO subscribers (email, lang, status, token, source, consent_version, consent_at, consent_ip_hash, created_at, updated_at) VALUES (?, ?, \'pending\', ?, ?, ?, ?, ?, ?, ?)')
      ->execute([$email, $lang, $token, $source, NL_CONSENT_VERSION, now(), $ip, now(), now()]);
  }
  $t = txt($lang);
  $url = $base . '/api/newsletter.php?action=confirm&t=' . $token;
  $inner = '<p>' . $t['hello'] . '</p><p>' . htmlspecialchars($t['body']) . '</p>'
    . '<p style="margin:24px 0"><a href="' . $url . '" style="background:#b3261e;color:#fff;text-decoration:none;padding:12px 20px;border-radius:8px;font-weight:bold;display:inline-block">' . htmlspecialchars($t['button']) . '</a></p>'
    . '<p style="font-size:13px;color:#6b625a">' . htmlspecialchars($t['ignore']) . '</p>';
  $ok = sendMail($email, $t['subject'], layout($lang, $inner, htmlspecialchars($t['footer'])), $t['hello'] . "\n\n" . $t['body'] . "\n\n" . $url . "\n\n" . $t['ignore'] . "\n\n" . $t['footer']);
  out($ok ? 200 : 500, ['state' => $ok ? 'inviata' : 'errore']);
}

if ($action === 'confirm') {
  $pdo = db();
  $q = $pdo->prepare('SELECT * FROM subscribers WHERE token = ?'); $q->execute([(string) ($_GET['t'] ?? '')]); $s = $q->fetch();
  if (!$s) back('it', 'scaduto');
  if ($s['status'] === 'pending' && strtotime($s['updated_at']) < time() - 7 * 86400) back($s['lang'], 'scaduto');
  if ($s['status'] !== 'confirmed') $pdo->prepare('UPDATE subscribers SET status=\'confirmed\', confirmed_at=?, updated_at=? WHERE id=?')->execute([now(), now(), $s['id']]);
  back($s['lang'], 'confermata');
}

if ($action === 'unsubscribe') {
  $pdo = db();
  $q = $pdo->prepare('SELECT * FROM subscribers WHERE token = ?'); $q->execute([(string) ($_POST['t'] ?? $_GET['t'] ?? '')]); $s = $q->fetch();
  if ($s && $s['status'] !== 'unsubscribed') $pdo->prepare('UPDATE subscribers SET status=\'unsubscribed\', unsubscribed_at=?, updated_at=? WHERE id=?')->execute([now(), now(), $s['id']]);
  if ($method === 'POST') out(200, ['state' => 'cancellata']);
  back($s['lang'] ?? 'it', 'cancellata');
}

if ($action === 'health' || $action === 'stats') {
  if (!authorized()) out(403, ['error' => 'non autorizzato']);
  $pdo = db();
  $counts = $pdo->query('SELECT status, COUNT(*) n FROM subscribers GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
  $byLang = $pdo->query('SELECT lang, COUNT(*) n FROM subscribers WHERE status=\'confirmed\' GROUP BY lang')->fetchAll(PDO::FETCH_KEY_PAIR);
  $last = $pdo->query('SELECT subject, recipients, at FROM sends WHERE test=0 ORDER BY id DESC LIMIT 1')->fetch() ?: null;
  out(200, ['ok' => true, 'env' => $envName, 'php' => PHP_VERSION, 'sqlite' => true, 'mail' => function_exists('mail'), 'counts' => $counts, 'confirmed_by_lang' => $byLang, 'last_send' => $last]);
}

if ($action === 'send' && $method === 'POST') {
  if (!authorized()) out(403, ['error' => 'non autorizzato']);
  $pdo = db();
  $in = json_decode((string) file_get_contents('php://input'), true);
  if (!is_array($in) || empty($in['subject']['it']) || empty($in['html']['it'])) out(422, ['error' => 'servono subject.it e html.it']);
  $offset = max(0, (int) ($in['offset'] ?? 0));
  $test = !empty($in['test']);
  $list = $test
    ? [['email' => (string) ($in['test_to'] ?? NL_FROM), 'lang' => (string) ($in['test_lang'] ?? 'it'), 'token' => 'test']]
    : $pdo->query('SELECT email, lang, token FROM subscribers WHERE status=\'confirmed\' ORDER BY id LIMIT ' . NL_BATCH . ' OFFSET ' . $offset)->fetchAll();
  $sent = 0; $failed = 0;
  foreach ($list as $r) {
    $l = isset($in['subject'][$r['lang']], $in['html'][$r['lang']]) ? $r['lang'] : 'it';
    $t = txt($l);
    $unsub = $base . '/api/newsletter.php?action=unsubscribe&t=' . $r['token'];
    $footer = htmlspecialchars($t['footer']) . '<br><a href="' . $unsub . '" style="color:#6b625a">' . htmlspecialchars($t['unsub']) . '</a>';
    $text = ($in['text'][$l] ?? strip_tags((string) $in['html'][$l])) . "\n\n" . $t['footer'] . "\n" . $t['unsub'] . ': ' . $unsub;
    sendMail($r['email'], (string) $in['subject'][$l], layout($l, (string) $in['html'][$l], $footer), $text, $unsub) ? $sent++ : $failed++;
  }
  $total = (int) $pdo->query('SELECT COUNT(*) FROM subscribers WHERE status=\'confirmed\'')->fetchColumn();
  $next = $test ? null : ($offset + count($list) < $total ? $offset + count($list) : null);
  if ($test || $next === null) $pdo->prepare('INSERT INTO sends (subject, recipients, test, at) VALUES (?, ?, ?, ?)')->execute([(string) $in['subject']['it'], $test ? $sent : $total, $test ? 1 : 0, now()]);
  out(200, ['sent' => $sent, 'failed' => $failed, 'total' => $total, 'next_offset' => $next]);
}

out(400, ['state' => 'errore']);
