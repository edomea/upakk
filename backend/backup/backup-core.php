<?php
declare(strict_types=1);
// TPS Backup — backup cifrati su Google Drive (modulo del Core; diventerà plugin quando il Core eseguirà i plugin).
// Contenuto: database del Core (tabelle twc_*), configurazione e chiavi della cartella privata, newsletter.
// Cifratura: motore del Core (backup-engine.php) con chiave pubblica; la chiave di ripristino resta solo al titolare.
// Google Drive: OAuth dell'account del titolare, permesso drive.file (il modulo vede solo i file che crea).
// Rotazione: ultimi 7 per tipo (quotidiano, manuale, pre-aggiornamento) su Drive; ultimi 2 in locale.
if (PHP_SAPI !== 'cli' && realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) { http_response_code(404); exit; }
require_once __DIR__.'/../backup-engine.php';
require_once __DIR__.'/../backup-mysql.php';
require_once __DIR__.'/../backup-snapshot.php';
require_once __DIR__.'/../backup-bundle.php';

const BKP_KINDS = ['daily' => 'Quotidiano', 'manual' => 'Manuale', 'preupdate' => 'Prima di un aggiornamento'];
const BKP_KEEP = 7;
const BKP_KEEP_LOCAL = 2;
const BKP_MAX_BYTES = 268435456; // 256 MB: oltre serve l'upload a blocchi
const BKP_SCOPE = 'https://www.googleapis.com/auth/drive.file';
const BKP_PRIVATE_FILES = ['config.php', 'app.key', 'smtp.enc', 'backup.enc', 'plugins-signing-public.key'];

// ---------- cartella privata, chiave d'istanza, impostazioni cifrate ----------
function bkpPrivate(string $path, int $mode = 0600): string {
 clearstatcache(true, $path);
 if (is_link($path) || !is_file($path) || realpath($path) !== $path || (fileperms($path) & 0777) !== $mode) throw new RuntimeException('private file '.basename($path));
 $v = file_get_contents($path); if (!is_string($v)) throw new RuntimeException('read '.basename($path));
 return $v;
}
function bkpKey(string $dir): string { return webCoreDecodeKey(bkpPrivate($dir.'/app.key')); }
function bkpSeal(string $s, string $k): string { $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES); return base64_encode($n.sodium_crypto_secretbox($s, $n, $k)); }
function bkpUnseal(string $s, string $k): string {
 $v = base64_decode($s, true);
 if ($v === false || strlen($v) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) throw new RuntimeException('cipher');
 $p = sodium_crypto_secretbox_open(substr($v, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($v, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $k);
 if ($p === false) throw new RuntimeException('cipher'); return $p;
}
function bkpWriteAtomic(string $path, string $content): void {
 $tmp = dirname($path).'/.'.basename($path).'-'.bin2hex(random_bytes(8)).'.tmp';
 $fp = fopen($tmp, 'xb'); if (!$fp) throw new RuntimeException('write');
 try { chmod($tmp, 0600); if (fwrite($fp, $content) !== strlen($content) || !fflush($fp)) throw new RuntimeException('write'); } finally { fclose($fp); }
 if (!rename($tmp, $path)) { @unlink($tmp); throw new RuntimeException('write'); }
}
/** @return array{public_key?:string,client_id?:string,oauth_secret?:string,refresh_token?:string,folder_id?:string,account?:string,alert_email?:string} */
function bkpSettings(string $dir): array {
 $s = [];
 $p = $dir.'/backup.enc';
 if (file_exists($p)) { $s = json_decode(bkpUnseal(bkpPrivate($p), bkpKey($dir)), true, 8, JSON_THROW_ON_ERROR); $s = is_array($s) ? $s : []; }
 // Credenziali dell'app Google "TPS Backup" scritte dal workflow del portale (segreti GitHub), se il pannello non ne ha di proprie.
 $g = $dir.'/tps-gdrive-client.json';
 if ((($s['client_id'] ?? '') === '' || ($s['oauth_secret'] ?? '') === '') && file_exists($g)) {
  $c = json_decode(bkpPrivate($g), true, 4, JSON_THROW_ON_ERROR);
  if (is_array($c) && is_string($c['client_id'] ?? null) && is_string($c['client_secret'] ?? null) && $c['client_id'] !== '' && $c['client_secret'] !== '') {
   $s['client_id'] = $c['client_id']; $s['oauth_secret'] = $c['client_secret']; $s['client_from'] = 'github';
  }
 }
 return $s;
}
function bkpSettingsSave(string $dir, array $s): void {
 $allowed = ['public_key', 'client_id', 'oauth_secret', 'refresh_token', 'folder_id', 'account', 'alert_email'];
 if (($s['client_from'] ?? '') === 'github') unset($s['client_id'], $s['oauth_secret']);
 $s = array_intersect_key($s, array_flip($allowed));
 foreach ($s as $k => $v) if (!is_string($v) || strlen($v) > 4096) throw new InvalidArgumentException('setting '.$k);
 bkpWriteAtomic($dir.'/backup.enc', bkpSeal(json_encode($s, JSON_THROW_ON_ERROR), bkpKey($dir)));
}
function bkpWorkDir(string $dir): string {
 $w = $dir.'/backups';
 if (is_link($w)) throw new RuntimeException('backup dir');
 if (!is_dir($w) && !mkdir($w, 0700)) throw new RuntimeException('backup dir');
 if ((fileperms($w) & 0777) !== 0700) throw new RuntimeException('backup dir permissions');
 $real = realpath($w); if ($real === false) throw new RuntimeException('backup dir');
 return $real;
}

// ---------- registro esecuzioni ----------
function bkpSchema(PDO $pdo): void {
 $pdo->exec("CREATE TABLE IF NOT EXISTS twc_backup_runs (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,kind VARCHAR(16) NOT NULL,reason VARCHAR(200) NOT NULL DEFAULT '',actor VARCHAR(64) NOT NULL DEFAULT '',started_at DATETIME NOT NULL,finished_at DATETIME NULL,status VARCHAR(16) NOT NULL,bytes BIGINT UNSIGNED NULL,cipher_sha256 CHAR(64) NULL,drive_file_id VARCHAR(128) NULL,error VARCHAR(255) NULL,KEY kind_started (kind,started_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function bkpRuns(PDO $pdo, int $limit = 30): array {
 bkpSchema($pdo);
 return $pdo->query('SELECT id,kind,reason,actor,started_at,finished_at,status,bytes,error FROM twc_backup_runs ORDER BY id DESC LIMIT '.max(1, min(200, $limit)))->fetchAll(PDO::FETCH_ASSOC);
}

// ---------- HTTP ----------
/** @return array{status:int,body:string,headers:array<string,string>} */
function bkpHttp(string $method, string $url, array $headers = [], ?string $body = null): array {
 if (!str_starts_with($url, 'https://')) throw new InvalidArgumentException('https only');
 $h = curl_init($url); $resp = [];
 curl_setopt_array($h, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 300, CURLOPT_CONNECTTIMEOUT => 15,
  CURLOPT_HTTPHEADER => $headers, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false,
  CURLOPT_HEADERFUNCTION => function ($c, $line) use (&$resp) { $p = explode(':', $line, 2); if (count($p) === 2) $resp[strtolower(trim($p[0]))] = trim($p[1]); return strlen($line); }]);
 if ($body !== null) curl_setopt($h, CURLOPT_POSTFIELDS, $body);
 $out = curl_exec($h); $status = (int)curl_getinfo($h, CURLINFO_RESPONSE_CODE); $err = curl_errno($h); curl_close($h);
 if ($out === false || $err) throw new RuntimeException('rete non raggiungibile');
 return ['status' => $status, 'body' => (string)$out, 'headers' => $resp];
}
function bkpJson(array $r, string $what): array {
 if ($r['status'] < 200 || $r['status'] >= 300) {
  $j = json_decode($r['body'], true); $msg = is_array($j) ? (string)($j['error_description'] ?? $j['error']['message'] ?? $j['error'] ?? '') : '';
  throw new RuntimeException($what.' HTTP '.$r['status'].($msg !== '' ? ': '.substr(preg_replace('/[^\pL\pN .,:;_-]/u', '', $msg), 0, 120) : ''));
 }
 $j = json_decode($r['body'] === '' ? '{}' : $r['body'], true, 32, JSON_THROW_ON_ERROR); return is_array($j) ? $j : [];
}

// ---------- Google OAuth e Drive ----------
function bkpRedirectUri(string $host): string { return 'https://'.$host.'/backend/backup/oauth-callback.php'; }
function bkpOauthStart(string $dir, string $clientId, string $host): string {
 $state = bin2hex(random_bytes(32));
 bkpWriteAtomic($dir.'/backup-oauth.state', json_encode(['state' => hash('sha256', $state), 'expires' => time() + 600], JSON_THROW_ON_ERROR));
 return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query(['client_id' => $clientId, 'redirect_uri' => bkpRedirectUri($host), 'response_type' => 'code',
  'scope' => BKP_SCOPE, 'access_type' => 'offline', 'prompt' => 'consent', 'include_granted_scopes' => 'false', 'state' => $state], '', '&', PHP_QUERY_RFC3986);
}
/** Valida lo stato monouso (10 minuti), scambia il codice e salva il refresh token. */
function bkpOauthFinish(string $dir, string $state, string $code, string $host, callable $http): void {
 $p = $dir.'/backup-oauth.state';
 $saved = json_decode(bkpPrivate($p), true, 4, JSON_THROW_ON_ERROR); @unlink($p);
 if (!is_array($saved) || !is_string($saved['state'] ?? null) || (int)($saved['expires'] ?? 0) < time() || !hash_equals($saved['state'], hash('sha256', $state))) throw new RuntimeException('stato OAuth non valido o scaduto');
 $s = bkpSettings($dir);
 if (($s['client_id'] ?? '') === '' || ($s['oauth_secret'] ?? '') === '') throw new RuntimeException('credenziali Google mancanti');
 $j = bkpJson($http('POST', 'https://oauth2.googleapis.com/token', ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
  'code' => $code, 'client_id' => $s['client_id'], 'client_secret' => $s['oauth_secret'], 'redirect_uri' => bkpRedirectUri($host), 'grant_type' => 'authorization_code'])), 'token');
 if (!is_string($j['refresh_token'] ?? null)) throw new RuntimeException('Google non ha rilasciato un refresh token');
 if (!str_contains(' '.($j['scope'] ?? '').' ', ' '.BKP_SCOPE.' ')) throw new RuntimeException('permesso Drive non concesso');
 $s['refresh_token'] = $j['refresh_token']; unset($s['folder_id']);
 bkpSettingsSave($dir, $s);
}
function bkpAccessToken(array $s, callable $http): string {
 foreach (['client_id', 'oauth_secret', 'refresh_token'] as $k) if (($s[$k] ?? '') === '') throw new RuntimeException('Google Drive non collegato');
 $j = bkpJson($http('POST', 'https://oauth2.googleapis.com/token', ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
  'client_id' => $s['client_id'], 'client_secret' => $s['oauth_secret'], 'refresh_token' => $s['refresh_token'], 'grant_type' => 'refresh_token'])), 'token');
 if (!is_string($j['access_token'] ?? null)) throw new RuntimeException('token Drive non valido');
 return $j['access_token'];
}
function bkpFolder(string $dir, array &$s, string $token, string $label, callable $http): string {
 $auth = ['Authorization: Bearer '.$token];
 if (($s['folder_id'] ?? '') !== '') {
  $r = $http('GET', 'https://www.googleapis.com/drive/v3/files/'.rawurlencode($s['folder_id']).'?fields=id,trashed', $auth);
  if ($r['status'] === 200 && !(json_decode($r['body'], true)['trashed'] ?? true)) return $s['folder_id'];
 }
 $j = bkpJson($http('POST', 'https://www.googleapis.com/drive/v3/files?fields=id', array_merge($auth, ['Content-Type: application/json']),
  json_encode(['name' => $label, 'mimeType' => 'application/vnd.google-apps.folder'], JSON_THROW_ON_ERROR)), 'cartella Drive');
 $s['folder_id'] = (string)$j['id']; bkpSettingsSave($dir, $s);
 return $s['folder_id'];
}
/** @return array{id:string,md5Checksum:string,size:string} */
function bkpUpload(string $token, string $folder, string $path, string $kind, callable $http): array {
 $size = filesize($path); if ($size === false || $size > BKP_MAX_BYTES) throw new RuntimeException('archivio troppo grande per l\'invio');
 $boundary = 'tps'.bin2hex(random_bytes(12));
 $meta = json_encode(['name' => basename($path), 'parents' => [$folder], 'appProperties' => ['tps_backup' => '1', 'kind' => $kind]], JSON_THROW_ON_ERROR);
 $body = "--$boundary\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n$meta\r\n--$boundary\r\nContent-Type: application/octet-stream\r\n\r\n".file_get_contents($path)."\r\n--$boundary--";
 $j = bkpJson($http('POST', 'https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&fields=id,md5Checksum,size',
  ['Authorization: Bearer '.$token, 'Content-Type: multipart/related; boundary='.$boundary], $body), 'invio a Drive');
 return ['id' => (string)($j['id'] ?? ''), 'md5Checksum' => (string)($j['md5Checksum'] ?? ''), 'size' => (string)($j['size'] ?? '')];
}
/** File di backup del modulo nella cartella, più recenti prima. */
function bkpDriveList(string $token, string $folder, callable $http): array {
 $q = "'".str_replace("'", "\\'", $folder)."' in parents and trashed = false and appProperties has { key='tps_backup' and value='1' }";
 $j = bkpJson($http('GET', 'https://www.googleapis.com/drive/v3/files?'.http_build_query(['q' => $q, 'orderBy' => 'createdTime desc', 'pageSize' => 200,
  'fields' => 'files(id,name,size,md5Checksum,createdTime,appProperties)']), ['Authorization: Bearer '.$token]), 'elenco Drive');
 return $j['files'] ?? [];
}
function bkpRotate(string $token, string $folder, string $kind, callable $http): int {
 $files = array_values(array_filter(bkpDriveList($token, $folder, $http), fn($f) => ($f['appProperties']['kind'] ?? '') === $kind));
 $deleted = 0;
 foreach (array_slice($files, BKP_KEEP) as $f) {
  $r = $http('DELETE', 'https://www.googleapis.com/drive/v3/files/'.rawurlencode((string)$f['id']), ['Authorization: Bearer '.$token]);
  if ($r['status'] === 204 || $r['status'] === 200 || $r['status'] === 404) $deleted++;
 }
 return $deleted;
}

// ---------- raccolta, archivio, esecuzione ----------
/** Copia coerente dei file privati da salvare in una cartella temporanea (0700). */
function bkpStage(string $dir, string $work, ?string $newsletterDb): string {
 $stage = $work.'/.stage-'.bin2hex(random_bytes(8));
 if (!mkdir($stage, 0700)) throw new RuntimeException('stage');
 mkdir($stage.'/private', 0700);
 foreach (BKP_PRIVATE_FILES as $f) if (is_file($dir.'/'.$f) && !is_link($dir.'/'.$f)) { if (!copy($dir.'/'.$f, $stage.'/private/'.$f)) throw new RuntimeException('copy'); chmod($stage.'/private/'.$f, 0600); }
 if ($newsletterDb !== null && is_file($newsletterDb) && !is_link($newsletterDb)) {
  mkdir($stage.'/newsletter', 0700);
  $target = $stage.'/newsletter/'.basename($newsletterDb);
  bkpSqliteCopy($newsletterDb, $target);
  chmod($target, 0600);
  $nk = dirname($newsletterDb).'/newsletter.key';
  if (is_file($nk) && !is_link($nk)) { copy($nk, $stage.'/newsletter/newsletter.key'); chmod($stage.'/newsletter/newsletter.key', 0600); }
 }
 return $stage;
}
/** Copia coerente di un database SQLite anche durante una scrittura (WAL incluso). VACUUM INTO richiede SQLite 3.27+: altrimenti blocca le scritture, consolida il WAL e copia il file. */
function bkpSqliteCopy(string $source, string $target, bool $legacy = false): void {
 $sq = new PDO('sqlite:'.$source, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 10]);
 if (!$legacy && version_compare((string)$sq->query('SELECT sqlite_version()')->fetchColumn(), '3.27.0', '>=')) { $sq->exec('VACUUM INTO '.$sq->quote($target)); return; }
 $sq->exec('PRAGMA wal_checkpoint(TRUNCATE)');
 $sq->exec('BEGIN IMMEDIATE');
 try {
  if (!copy($source, $target)) throw new RuntimeException('copia newsletter');
  foreach (['-wal', '-journal'] as $suffix) if (is_file($source.$suffix) && filesize($source.$suffix) > 0) { if (!copy($source.$suffix, $target.$suffix)) throw new RuntimeException('copia newsletter'); chmod($target.$suffix, 0600); }
 } finally { $sq->exec('ROLLBACK'); }
 $check = new PDO('sqlite:'.$target, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
 if ($check->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') throw new RuntimeException('copia newsletter non integra');
}
function bkpRemoveTree(string $p): void {
 if (is_link($p) || is_file($p)) { unlink($p); return; }
 if (!is_dir($p)) return;
 foreach (new DirectoryIterator($p) as $i) if (!$i->isDot()) bkpRemoveTree($i->getPathname());
 rmdir($p);
}
/** @return array{file:string,path:string,cipher_sha256:string,plaintext_bytes:int,md5:string} */
function bkpCreate(PDO $pdo, string $dir, string $public, ?string $newsletterDb): array {
 $work = bkpWorkDir($dir);
 $stage = bkpStage($dir, $work, $newsletterDb);
 try {
  $roots = []; foreach (['private', 'newsletter'] as $ns) if (is_dir($stage.'/'.$ns)) $roots[$ns] = realpath($stage.'/'.$ns);
  // Foto e video caricati nel TPS Content Editor (<sito>/media): letti sul posto, senza copia (possono essere grandi).
  $media = dirname(__DIR__, 2).'/media'; if (is_dir($media) && !is_link($media)) $roots['media'] = realpath($media);
  $parts = twcBundleParts(twcDbSnapshotParts($pdo, 'twc_'), twcSnapshotParts(twcSnapshotInventory($roots)));
  $r = twcBackupCreateLocal($parts, $work, $public);
 } finally { bkpRemoveTree($stage); }
 $path = $work.'/'.$r['file'];
 $md5 = md5_file($path); if ($md5 === false) throw new RuntimeException('checksum');
 return $r + ['path' => $path, 'md5' => $md5];
}
function bkpPruneLocal(string $dir, string $keep): void {
 $files = array_values(array_filter(glob(bkpWorkDir($dir).'/backup-*.twcb') ?: [], fn($f) => $f !== $keep));
 usort($files, fn($a, $b) => filemtime($b) <=> filemtime($a) ?: strcmp($b, $a));
 foreach (array_slice($files, BKP_KEEP_LOCAL - 1) as $f) @unlink($f);
}
/**
 * Esegue un backup completo: archivio cifrato, invio a Drive, verifica dell'impronta, rotazione.
 * @param callable|null $alert fn(string $subject, string $text): void — chiamata in caso di errore
 */
function bkpRun(PDO $pdo, string $dir, string $kind, string $reason, string $actor, string $label, ?string $newsletterDb, callable $http, ?callable $alert = null): array {
 if (!isset(BKP_KINDS[$kind])) throw new InvalidArgumentException('kind');
 // Un solo backup alla volta: un secondo avvio contemporaneo si ferma senza toccare il primo.
 $lock = fopen(bkpWorkDir($dir).'/.run.lock', 'c'); if (!$lock) throw new RuntimeException('lock');
 if (!flock($lock, LOCK_EX | LOCK_NB)) { fclose($lock); throw new RuntimeException('un altro backup è già in corso'); }
 try { return bkpRunLocked($pdo, $dir, $kind, $reason, $actor, $label, $newsletterDb, $http, $alert); }
 finally { flock($lock, LOCK_UN); fclose($lock); }
}
function bkpRunLocked(PDO $pdo, string $dir, string $kind, string $reason, string $actor, string $label, ?string $newsletterDb, callable $http, ?callable $alert): array {
 bkpSchema($pdo);
 $reason = mb_substr(trim(preg_replace('/[\x00-\x1f\x7f]/u', ' ', $reason)), 0, 200);
 $q = $pdo->prepare("INSERT INTO twc_backup_runs (kind,reason,actor,started_at,status) VALUES (?,?,?,UTC_TIMESTAMP(),'running')");
 $q->execute([$kind, $reason, mb_substr($actor, 0, 64)]); $id = (int)$pdo->lastInsertId();
 try {
  $s = bkpSettings($dir);
  if (($s['public_key'] ?? '') === '') throw new RuntimeException('chiave di ripristino non ancora generata');
  $token = bkpAccessToken($s, $http);
  $folder = bkpFolder($dir, $s, $token, $label, $http);
  $b = bkpCreate($pdo, $dir, $s['public_key'], $newsletterDb);
  $up = bkpUpload($token, $folder, $b['path'], $kind, $http);
  if ($up['id'] === '' || !hash_equals($b['md5'], strtolower($up['md5Checksum'])) || (int)$up['size'] !== filesize($b['path'])) throw new RuntimeException('verifica non superata: il file su Drive non coincide con l\'originale');
  $bytes = (int)filesize($b['path']);
  $deleted = bkpRotate($token, $folder, $kind, $http);
  bkpPruneLocal($dir, $b['path']);
  $q = $pdo->prepare("UPDATE twc_backup_runs SET finished_at=UTC_TIMESTAMP(),status='ok',bytes=?,cipher_sha256=?,drive_file_id=? WHERE id=?");
  $q->execute([$bytes, $b['cipher_sha256'], $up['id'], $id]);
  return ['id' => $id, 'file' => $b['file'], 'bytes' => $bytes, 'rotated' => $deleted];
 } catch (Throwable $e) {
  $msg = mb_substr($e->getMessage(), 0, 250);
  $q = $pdo->prepare("UPDATE twc_backup_runs SET finished_at=UTC_TIMESTAMP(),status='error',error=? WHERE id=?"); $q->execute([$msg, $id]);
  if ($alert) { try { $alert('Backup non riuscito ('.BKP_KINDS[$kind].')', "Il backup del ".gmdate('d/m/Y H:i')." UTC non è riuscito.\nMotivo: $msg\n\nControlla il pannello: Backup & Recovery."); } catch (Throwable) {} }
  throw $e;
 }
}
/** Stato sintetico per il pannello e per i controlli prima di un aggiornamento. */
function bkpConfigured(array $s): bool { return ($s['public_key'] ?? '') !== '' && ($s['refresh_token'] ?? '') !== '' && ($s['client_id'] ?? '') !== ''; }
