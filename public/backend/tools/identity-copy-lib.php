<?php
declare(strict_types=1);
// Logica della copia dell'archivio utenti tra istanze TPS Core (vedi identity-copy.php). Nessun output.
const TWC_IDENTITY_TABLES = ['twc_admin', 'twc_admin_profile', 'twc_pending_accounts', 'twc_operational_auth', 'twc_staff_state', 'twc_staff_profiles', 'twc_user_nicknames'];
const TWC_IDENTITY_SEALED = ['twc_admin' => ['totp_cipher'], 'twc_operational_auth' => ['totp_cipher']];
const TWC_IDENTITY_SESSIONS = ['twc_security_sessions', 'twc_staff_sessions'];

function idSeal(string $s, string $k): string { $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES); return base64_encode($n.sodium_crypto_secretbox($s, $n, $k)); }
function idUnseal(string $s, string $k): string {
 $v = base64_decode($s, true);
 if ($v === false || strlen($v) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) throw new RuntimeException('cipher format');
 $p = sodium_crypto_secretbox_open(substr($v, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($v, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $k);
 if ($p === false) throw new RuntimeException('cipher key');
 return $p;
}
function idPrivateFile(string $path): string {
 clearstatcache(true, $path);
 if (is_link($path) || !is_file($path) || realpath($path) !== $path || (fileperms($path) & 0777) !== 0600) throw new RuntimeException('private file '.basename($path));
 $v = file_get_contents($path);
 if (!is_string($v)) throw new RuntimeException('read '.basename($path));
 return $v;
}
function idTableExists(PDO $pdo, string $t): bool { $q = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?'); $q->execute([$t]); return $q->fetchColumn() !== false; }
/** Colonne calcolate dal database (GENERATED): non si inseriscono, le ricalcola MySQL. */
function idGenerated(PDO $pdo, string $t): array {
 $q = $pdo->prepare("SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND extra LIKE '%GENERATED%'");
 $q->execute([$t]); return $q->fetchAll(PDO::FETCH_COLUMN);
}
function idCount(PDO $pdo, string $t): int { return idTableExists($pdo, $t) ? (int)$pdo->query('SELECT COUNT(*) FROM `'.$t.'`')->fetchColumn() : 0; }


/**
 * @param array{pdo:PDO,key:string,dir:string} $src
 * @param array{pdo:PDO,key:string,dir:string} $dst
 * @param bool $replace false = solo se la destinazione non ha utenti (prima attivazione); true = sostituisce gli utenti della destinazione
 * @return array<string,int|string> conteggi per tabella e stato SMTP
 */
function twcIdentityCopy(array $src, array $dst, bool $replace): array {
 if ($src['dir'] === $dst['dir']) throw new RuntimeException('stessa istanza');
 if (hash_equals($src['key'], $dst['key'])) throw new RuntimeException('le due istanze hanno la stessa chiave: rigenerare quella di destinazione');
 $report = [];
 $tables = array_values(array_filter(TWC_IDENTITY_TABLES, fn($t) => idTableExists($src['pdo'], $t)));
 if (!in_array('twc_admin', $tables, true) || idCount($src['pdo'], 'twc_admin') < 1) throw new RuntimeException("nessun amministratore attivato nell'origine");
 if (!$replace) {
  foreach ($tables as $t) if (idCount($dst['pdo'], $t) > 0) throw new RuntimeException("la produzione ha già dati in $t: copia annullata, nulla è stato modificato");
 }
 // Struttura: identica all'origine (le tabelle vengono comunque create dal Core al primo uso con lo stesso schema).
 foreach ($tables as $t) {
  $ddl = $src['pdo']->query('SHOW CREATE TABLE `'.$t.'`')->fetch(PDO::FETCH_NUM)[1];
  $dst['pdo']->exec(preg_replace('/^CREATE TABLE /', 'CREATE TABLE IF NOT EXISTS ', $ddl));
 }
 // Righe: prima legge e ricifra tutto in memoria (poche righe), poi scrive in una transazione.
 $data = [];
 foreach ($tables as $t) {
  $rows = $src['pdo']->query('SELECT * FROM `'.$t.'`')->fetchAll(PDO::FETCH_ASSOC);
  foreach ($rows as &$r) foreach (TWC_IDENTITY_SEALED[$t] ?? [] as $c) if (isset($r[$c]) && $r[$c] !== '') $r[$c] = idSeal(idUnseal((string)$r[$c], $src['key']), $dst['key']);
  unset($r);
  $skip = idGenerated($src['pdo'], $t);
  $data[$t] = array_map(fn($r) => array_diff_key($r, array_flip($skip)), $rows);
 }
 $pdo = $dst['pdo'];
 $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
 $pdo->beginTransaction();
 try {
  if ($replace) {
   foreach (array_merge(TWC_IDENTITY_SESSIONS, array_reverse($tables)) as $t) if (idTableExists($pdo, $t)) $pdo->exec('DELETE FROM `'.$t.'`');
  }
  foreach ($data as $t => $rows) {
   foreach ($rows as $r) {
    $cols = array_keys($r);
    $q = $pdo->prepare('INSERT INTO `'.$t.'` (`'.implode('`,`', $cols).'`) VALUES ('.implode(',', array_fill(0, count($cols), '?')).')');
    $q->execute(array_values($r));
   }
  }
  $pdo->commit();
 } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
 finally { $pdo->exec('SET FOREIGN_KEY_CHECKS=1'); }
 // Verifica: ogni TOTP copiato si decifra con la chiave di destinazione e coincide con l'origine.
 foreach (TWC_IDENTITY_SEALED as $t => $cols) {
  if (!isset($data[$t])) continue;
  $srcRows = $src['pdo']->query('SELECT * FROM `'.$t.'` ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
  $dstRows = $pdo->query('SELECT * FROM `'.$t.'` ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);
  if (count($srcRows) !== count($dstRows)) throw new RuntimeException("verifica $t: righe diverse");
  foreach ($srcRows as $i => $r) foreach ($cols as $c) if (!hash_equals(idUnseal((string)$r[$c], $src['key']), idUnseal((string)$dstRows[$i][$c], $dst['key']))) throw new RuntimeException("verifica $t: segreto diverso");
 }
 foreach ($data as $t => $rows) $report[$t] = count($rows);
 // SMTP: stessa casella di invio in entrambi gli ambienti.
 $smtp = $src['dir'].'/smtp.enc';
 if (is_file($smtp)) {
  $plain = idUnseal(idPrivateFile($smtp), $src['key']);
  $tmp = $dst['dir'].'/smtp-'.bin2hex(random_bytes(8)).'.tmp';
  $fp = fopen($tmp, 'xb'); if (!$fp) throw new RuntimeException('smtp tmp');
  chmod($tmp, 0600); fwrite($fp, idSeal($plain, $dst['key'])); fclose($fp);
  if (!rename($tmp, $dst['dir'].'/smtp.enc')) throw new RuntimeException('smtp rename');
  $report['smtp'] = 'copiata';
 } else $report['smtp'] = 'non configurata';
 return $report;
}
