<?php
declare(strict_types=1);
/**
 * Blocco stagionale dei locker (decisione Logistica approvata dal titolare, 30/11/2026).
 *
 * Per paese: con il blocco attivo il checkout e la mappa mostrano solo i negozi (i locker spariscono),
 * per non lasciare i pacchi al caldo nei locker d'estate. Gli ordini già confermati non vengono toccati.
 *  - mode "auto": blocco attivo dal giorno `start` (incluso) al giorno `end` (escluso), ogni anno, ora di Roma;
 *  - mode "on":   blocco sempre attivo;  mode "off": blocco sempre spento (le forzature restano finché non si torna su "auto").
 * Impostazioni modificabili dalla dashboard, salvate in <privata>/pudo/locker-season.json; default qui sotto.
 */

const PUDO_SEASON_TZ = 'Europe/Rome';
const PUDO_SEASON_MODES = ['auto', 'on', 'off'];
/** Default per paese: per ora solo l'Italia. Per estendere ad altri mercati basta aggiungere una riga. */
const PUDO_SEASON_DEFAULTS = ['IT' => ['start' => '05-01', 'end' => '10-01', 'mode' => 'auto']];

function pudoSeasonFile(string $env): string { return pudoDataDir($env).'/locker-season.json'; }

/** "MM-DD" valido (anche 02-29). */
function pudoSeasonValidDay(mixed $d): bool {
 if (!is_string($d) || !preg_match('/^(\d{2})-(\d{2})$/D', $d, $m)) return false;
 return checkdate((int)$m[1], (int)$m[2], 2024);
}

/** Configurazione effettiva: default + valori salvati validi. */
function pudoSeasonConfig(?array $saved): array {
 $out = PUDO_SEASON_DEFAULTS;
 foreach ((array)$saved as $cc => $c) {
  if (!is_string($cc) || !isset($out[$cc]) || !is_array($c)) continue;
  if (pudoSeasonValidDay($c['start'] ?? null)) $out[$cc]['start'] = $c['start'];
  if (pudoSeasonValidDay($c['end'] ?? null)) $out[$cc]['end'] = $c['end'];
  if (in_array($c['mode'] ?? null, PUDO_SEASON_MODES, true)) $out[$cc]['mode'] = $c['mode'];
  foreach (['changed_at', 'changed_by'] as $k) if (is_string($c[$k] ?? null)) $out[$cc][$k] = mb_substr($c[$k], 0, 80);
 }
 return $out;
}

function pudoSeasonLoad(string $env): array {
 $f = pudoSeasonFile($env);
 $saved = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
 return pudoSeasonConfig(is_array($saved) ? $saved : null);
}

/** Salva le impostazioni di un paese (scrittura atomica, file 0600). */
function pudoSeasonSave(string $env, string $cc, string $start, string $end, string $mode, string $by): array {
 if (!isset(PUDO_SEASON_DEFAULTS[$cc])) throw new InvalidArgumentException('country');
 if (!pudoSeasonValidDay($start) || !pudoSeasonValidDay($end) || $start === $end) throw new InvalidArgumentException('dates');
 if (!in_array($mode, PUDO_SEASON_MODES, true)) throw new InvalidArgumentException('mode');
 $all = pudoSeasonLoad($env);
 $all[$cc] = ['start' => $start, 'end' => $end, 'mode' => $mode, 'changed_at' => gmdate('c'), 'changed_by' => mb_substr($by, 0, 80)];
 $f = pudoSeasonFile($env); $tmp = $f.'.tmp';
 if (file_put_contents($tmp, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) === false) throw new RuntimeException('write');
 @chmod($tmp, 0600);
 if (!rename($tmp, $f)) throw new RuntimeException('rename');
 return $all;
}

function pudoSeasonNow(?DateTimeImmutable $now = null): DateTimeImmutable {
 return ($now ?? new DateTimeImmutable('now'))->setTimezone(new DateTimeZone(PUDO_SEASON_TZ));
}

/** Vero se il giorno "MM-DD" cade nel periodo [start, end), anche a cavallo d'anno (es. 11-01 → 03-01). */
function pudoSeasonInWindow(string $day, string $start, string $end): bool {
 return $start < $end ? ($day >= $start && $day < $end) : ($day >= $start || $day < $end);
}

/** Locker nascosti in questo momento per il paese? */
function pudoLockersBlocked(array $config, string $cc, ?DateTimeImmutable $now = null): bool {
 $c = $config[$cc] ?? null;
 if (!is_array($c)) return false;
 if ($c['mode'] === 'on') return true;
 if ($c['mode'] === 'off') return false;
 return pudoSeasonInWindow(pudoSeasonNow($now)->format('m-d'), $c['start'], $c['end']);
}

/** Prossimo cambio di stato automatico (mezzanotte, ora di Roma), null se c'è una forzatura. */
function pudoSeasonNextChange(array $config, string $cc, ?DateTimeImmutable $now = null): ?DateTimeImmutable {
 $c = $config[$cc] ?? null;
 if (!is_array($c) || $c['mode'] !== 'auto') return null;
 $n = pudoSeasonNow($now);
 $target = pudoLockersBlocked($config, $cc, $n) ? $c['end'] : $c['start'];
 [$m, $d] = array_map('intval', explode('-', $target));
 for ($y = (int)$n->format('Y'); $y <= (int)$n->format('Y') + 8; $y++) {
  if (!checkdate($m, $d, $y)) continue; // 29 febbraio negli anni non bisestili
  $t = new DateTimeImmutable(sprintf('%04d-%02d-%02d 00:00:00', $y, $m, $d), new DateTimeZone(PUDO_SEASON_TZ));
  if ($t > $n) return $t;
 }
 return null;
}

/** Toglie i locker ("L", indice 9 delle righe compatte) se il blocco è attivo. */
function pudoSeasonFilter(array $rows, bool $blocked): array {
 if (!$blocked) return $rows;
 return array_values(array_filter($rows, fn($r) => !is_array($r) || ($r[9] ?? 'P') !== 'L'));
}

/** Righe per la dashboard: stato attuale e prossimo cambio, per ogni paese configurato. */
function pudoSeasonView(string $env, ?DateTimeImmutable $now = null): array {
 $cfg = pudoSeasonLoad($env);
 $out = [];
 foreach ($cfg as $cc => $c) {
  $next = pudoSeasonNextChange($cfg, $cc, $now);
  $out[$cc] = $c + ['blocked' => pudoLockersBlocked($cfg, $cc, $now), 'next' => $next?->format('d/m/Y')];
 }
 return $out;
}
