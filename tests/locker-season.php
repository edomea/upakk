<?php
// Blocco estivo dei locker (Logistica, 30/11/2026): date, forzature, mezzanotte ora di Roma, filtro, salvataggio.
require __DIR__.'/../backend/site-config.php';
$tmp = sys_get_temp_dir().'/upakk-season-'.bin2hex(random_bytes(4));
mkdir($tmp, 0700, true);
putenv('TWC_PRIVATE_DIR='.$tmp);
require __DIR__.'/../backend/pudo/pudo-core.php';
$ok = fn(bool $c, string $m) => $c ?: throw new RuntimeException($m);
$at = fn(string $s) => new DateTimeImmutable($s, new DateTimeZone('Europe/Rome'));
$cfg = pudoSeasonConfig(null);
$ok($cfg['IT'] === ['start' => '05-01', 'end' => '10-01', 'mode' => 'auto'], 'default IT 01/05–01/10, segui le date');
$ok(!pudoLockersBlocked($cfg, 'IT', $at('2027-04-30 23:59:59')), '30/04 locker visibili');
$ok(pudoLockersBlocked($cfg, 'IT', $at('2027-05-01 00:00:00')), '01/05 mezzanotte: blocco attivo');
$ok(pudoLockersBlocked($cfg, 'IT', $at('2027-09-30 23:59:59')), '30/09 ancora bloccati');
$ok(!pudoLockersBlocked($cfg, 'IT', $at('2027-10-01 00:00:00')), '01/10 mezzanotte: locker di nuovo visibili');
// Ora di Roma, non UTC: 30/04 22:30 UTC = 01/05 00:30 a Roma (ora legale)
$ok(pudoLockersBlocked($cfg, 'IT', new DateTimeImmutable('2027-04-30 22:30:00', new DateTimeZone('UTC'))), 'fuso Europe/Rome');
$ok(!pudoLockersBlocked($cfg, 'PL', $at('2027-07-15')), 'paese senza configurazione: mai bloccato');
// Prossimo cambio
$ok(pudoSeasonNextChange($cfg, 'IT', $at('2027-07-15'))->format('Y-m-d H:i') === '2027-10-01 00:00', 'prossimo cambio in estate');
$ok(pudoSeasonNextChange($cfg, 'IT', $at('2027-11-15'))->format('Y-m-d') === '2028-05-01', 'prossimo cambio in inverno');
// Forzature
$on = pudoSeasonConfig(['IT' => ['mode' => 'on']]); $off = pudoSeasonConfig(['IT' => ['mode' => 'off']]);
$ok(pudoLockersBlocked($on, 'IT', $at('2027-01-10')) && !pudoLockersBlocked($off, 'IT', $at('2027-07-10')), 'forzature sempre attivo / sempre spento');
$ok(pudoSeasonNextChange($on, 'IT') === null, 'con la forzatura nessun cambio automatico');
// Periodo a cavallo d'anno e valori non validi ignorati
$wrap = pudoSeasonConfig(['IT' => ['start' => '11-01', 'end' => '03-01']]);
$ok(pudoLockersBlocked($wrap, 'IT', $at('2027-12-25')) && pudoLockersBlocked($wrap, 'IT', $at('2028-02-10')) && !pudoLockersBlocked($wrap, 'IT', $at('2028-03-01')), 'periodo a cavallo d\'anno');
$bad = pudoSeasonConfig(['IT' => ['start' => '13-40', 'mode' => 'maybe'], 'XX' => ['mode' => 'on']]);
$ok($bad['IT']['start'] === '05-01' && $bad['IT']['mode'] === 'auto' && !isset($bad['XX']), 'valori non validi ignorati');
// Filtro delle righe compatte (indice 9: P/L)
$rows = [['A', 'negozio', 0, 0, '', '', '', '', [], 'P', 0], ['B', 'locker', 0, 0, '', '', '', '', [], 'L', 1]];
$ok(count(pudoSeasonFilter($rows, true)) === 1 && pudoSeasonFilter($rows, true)[0][0] === 'A' && count(pudoSeasonFilter($rows, false)) === 2, 'filtro locker');
// Salvataggio dalla dashboard
pudoSeasonSave('staging', 'IT', '06-01', '09-15', 'on', 'logistica');
$v = pudoSeasonView('staging', $at('2027-01-10'));
$ok($v['IT']['start'] === '06-01' && $v['IT']['end'] === '09-15' && $v['IT']['mode'] === 'on' && $v['IT']['blocked'] && $v['IT']['changed_by'] === 'logistica', 'salvataggio e vista');
$ok((fileperms(pudoSeasonFile('staging')) & 0777) === 0600, 'file 0600');
foreach ([['FR', '05-01', '10-01', 'auto'], ['IT', '02-30', '10-01', 'auto'], ['IT', '05-01', '05-01', 'auto'], ['IT', '05-01', '10-01', 'x']] as $b) {
 $t = false; try { pudoSeasonSave('staging', ...array_merge($b, ['x'])); } catch (InvalidArgumentException) { $t = true; }
 $ok($t, 'rifiuta '.json_encode($b));
}
array_map('unlink', glob($tmp.'/*/pudo/*') ?: []);
echo "Locker season OK\n";
