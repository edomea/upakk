<?php
declare(strict_types=1);
/**
 * TPS Core — pannello della migrazione Staging → Live (backend/content/content-promote.php).
 * Lo usano entrambi gli amministratori: l'Amministratore Tecnico nella sezione "Staging" del pannello tecnico,
 * l'Amministratore Operativo nella sezione "Metti in produzione" / "Da staging" del pannello operativo.
 * Sullo staging si prepara il pacchetto; su www si controlla e si conferma con password e codice Authenticator.
 */
require_once __DIR__ . '/content-core.php';

const TPS_PROMOTE_ACTIONS = ['promote_prepare', 'promote_cancel', 'promote_apply'];

function promoteIsProduction(): bool { return defined('WEB_CORE_ENVIRONMENT') && WEB_CORE_ENVIRONMENT === 'production'; }
function promoteLabel(): string { return promoteIsProduction() ? 'Da staging' : 'Metti in produzione'; }
function promoteAuthor(string $username, int $id = 0): string
{
    $n = preg_replace('/[^A-Za-z0-9_.@-]/', '', $username) ?? '';
    return strlen($n) >= 2 ? substr($n, 0, 80) : 'utente-' . $id;
}

/**
 * Esegue un'azione della migrazione e torna l'avviso da mostrare. $verify controlla password e codice Authenticator
 * dell'amministratore (solo per la conferma su www).
 */
function promoteAction(PDO $pdo, string $dir, string $author, string $act, callable $verify): string
{
    try {
        $p = contentPromotion($pdo, $dir);
        $keys = array_values(array_filter((array)($_POST['keys'] ?? []), 'is_string'));
        if (!promoteIsProduction()) {
            if ($act === 'promote_cancel') { $p->cancel(); auditEvent($pdo, 'content_promote_cancel', 'success'); return 'Pacchetto annullato: i contenuti restano da mettere in produzione.'; }
            if ($act !== 'promote_prepare') return 'Operazione non disponibile sullo staging.';
            if (($_POST['all'] ?? '') === '1') $keys = array_column($p->candidates(), 'key');
            $pkg = $p->prepare($keys, $author);
            auditEvent($pdo, 'content_promote_prepare', 'success');
            return 'Pacchetto pronto: ' . count($pkg['items']) . ' contenuti' . ($pkg['media'] ? ' e ' . count($pkg['media']) . ' file' : '') . '. Ora confermalo dal pannello di www, nella sezione "Da staging".';
        }
        if ($act !== 'promote_apply') return 'Operazione non disponibile in produzione.';
        if (!$verify()) { auditEvent($pdo, 'content_promote_apply', 'failure'); $_SESSION['auth_error'] = true; return 'Autenticazione errata: nessun contenuto messo in produzione.'; }
        $store = contentStore($pdo);
        $r = $p->apply($keys, $author, contentPagesOrNull($store));
        auditEvent($pdo, 'content_promote_apply', 'success');
        return 'In produzione: ' . $r['count'] . ' contenuti' . ($r['media'] ? ', ' . $r['media'] . ' file' : '') . '. '
            . ($r['github'] ? 'Il sito si aggiorna entro pochi minuti.' : 'Le pagine sono già aggiornate sul sito.')
            . ($r['skipped'] ? ' ' . $r['skipped'] . ' contenuti non scelti restano da migrare sullo staging.' : '');
    } catch (TpsContentInvalid $e) {
        auditEvent($pdo, 'content_' . $act, 'failure');
        return 'Dati non validi, nessuna modifica: ' . implode('; ', array_slice($e->errors, 0, 4));
    } catch (Throwable $e) {
        error_log('TPS migrazione ' . $act . ': ' . get_class($e) . ' ' . $e->getMessage());
        auditEvent($pdo, 'content_' . $act, 'failure');
        return 'Operazione non riuscita, nessuna modifica in produzione: ' . mb_substr($e->getMessage(), 0, 200);
    }
}

/** HTML della sezione (pannello tecnico e operativo). $section: valore di ?section= per i moduli. */
function promoteSectionHtml(PDO $pdo, string $dir, string $section): string
{
    $h = static fn($s): string => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $csrf = '<input type="hidden" name="csrf" value="' . $h($_SESSION['csrf'] ?? '') . '"><input type="hidden" name="section" value="' . $h($section) . '">';
    $labels = contentConfig()['labels'];
    $type = static fn(string $t): string => $labels[$t] ?? ucfirst($t);
    $time = static function (?string $utc): string {
        if (!$utc) return '—';
        try { return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Europe/Rome'))->format('d/m/Y H:i'); } catch (Throwable) { return $utc; }
    };
    $out = '';
    if (!empty($_SESSION['promote_notice'])) { $out .= '<p role="status" class="promote-notice">' . $h($_SESSION['promote_notice']) . '</p>'; unset($_SESSION['promote_notice']); }
    try { $p = contentPromotion($pdo, $dir); }
    catch (Throwable $e) { return $out . '<section class="panel"><p role="alert">Migrazione non disponibile: ' . $h(mb_substr($e->getMessage(), 0, 200)) . '</p></section>'; }

    if (!promoteIsProduction()) {
        // ---------------------------------------------------------------- staging: proposta e pacchetto
        $out .= '<section class="panel promote"><h2>Metti in produzione</h2><p>Qui trovi solo i contenuti creati o modificati sullo staging e non ancora portati su www (anche una sola traduzione). '
            . 'Quelli copiati da www e mai toccati non compaiono. Lo staging non scrive nel database di produzione: prepara un pacchetto, che confermi dal pannello di www con il codice Authenticator.</p>';
        try { $pending = $p->pending(); $cands = $p->candidates(); $last = $p->lastPromotion(); }
        catch (Throwable $e) { return $out . '<p role="alert">Elenco non disponibile: ' . $h(mb_substr($e->getMessage(), 0, 200)) . '</p></section>'; }
        if ($last) $out .= '<p><small>Ultima messa in produzione: ' . $h($time($last['applied_at'] ?? null)) . ' da ' . $h($last['applied_by'] ?? '') . ' (' . (int)($last['count'] ?? 0) . ' contenuti).</small></p>';
        if ($pending) {
            $out .= '<div class="promote-pending"><p><strong>Pacchetto in attesa di conferma su www</strong>: ' . count($pending['items']) . ' contenuti, preparato da ' . $h($pending['prepared_by']) . ' il ' . $h($time($pending['prepared_at'])) . '.</p>'
                . '<p><a href="' . $h(webCoreBackendBase('production')) . '" target="_blank" rel="noopener">Apri il pannello di www ↗</a> e vai in "Da staging". Un nuovo pacchetto sostituisce questo.</p>'
                . '<form method="post" action="./">' . $csrf . '<button type="submit" name="action" value="promote_cancel">Annulla il pacchetto</button></form></div>';
        }
        if (!$cands) return $out . '<p class="promote-empty">Nessun contenuto da mettere in produzione: lo staging è allineato a www.</p></section>';
        $out .= '<form method="post" action="./">' . $csrf . '<div class="audit-scroll"><table class="promote-table"><thead><tr><th scope="col">Scegli</th><th scope="col">Contenuto</th><th scope="col">Cosa porta</th><th scope="col">Ultima modifica</th></tr></thead><tbody>';
        foreach ($cands as $c) {
            $parts = array_map(fn($x) => $x['lang'] === '' ? 'testo e dati' : 'traduzione ' . strtoupper($x['lang']), $c['parts']);
            $lastP = array_reduce($c['parts'], fn($a, $x) => $a === null || $x['updated_at'] > $a['updated_at'] ? $x : $a);
            $id = 'pk-' . substr(hash('sha256', $c['key']), 0, 12);
            $out .= '<tr><td><input type="checkbox" id="' . $id . '" name="keys[]" value="' . $h($c['key']) . '"></td>'
                . '<td><label for="' . $id . '"><strong>' . $h($c['title']) . '</strong></label><br><small>' . $h($type($c['type'])) . ' · ' . $h($c['slug']) . ($c['status'] === 'draft' ? ' · bozza' : '') . '</small></td>'
                . '<td>' . ($c['new'] ? '<span class="promote-tag promote-new">Nuovo</span> ' : '') . $h(implode(', ', $parts)) . '</td>'
                . '<td>' . $h($time($lastP['updated_at'])) . '<br><small>' . $h($lastP['updated_by']) . '</small></td></tr>';
        }
        return $out . '</tbody></table></div><input type="hidden" name="action" value="promote_prepare"><p class="promote-buttons"><button type="submit" name="all" value="0">Prepara i contenuti scelti</button> '
            . '<button type="submit" name="all" value="1">Prepara tutti (' . count($cands) . ')</button></p></form></section>';
    }

    // -------------------------------------------------------------------- produzione: controllo e conferma
    $out .= '<section class="panel promote"><h2>Da staging</h2><p>Contenuti preparati sullo staging. Si scrive nel database di www solo ciò che scegli qui, dopo la conferma con password e codice Authenticator.</p>';
    try { $rev = $p->review(); }
    catch (Throwable $e) { return $out . '<p role="alert">Pacchetto non leggibile: ' . $h(mb_substr($e->getMessage(), 0, 200)) . '</p></section>'; }
    if (!$rev) return $out . '<p class="promote-empty">Nessun contenuto in attesa dallo staging.</p></section>';
    $states = ['new' => ['Nuovo', 'promote-new'], 'update' => ['Aggiorna quello online', 'promote-update'], 'conflict' => ['Modificato anche su www dopo la copia nello staging: controlla prima di sovrascrivere', 'promote-conflict'],
        'same' => ['Già identico su www', 'promote-same'], 'blocked' => ['Non applicabile', 'promote-blocked']];
    $out .= '<p>Preparato da <strong>' . $h($rev['prepared_by']) . '</strong> sullo staging il ' . $h($time($rev['prepared_at'])) . '.</p>'
        . '<form method="post" action="./" class="profile-forms">' . $csrf . '<div class="audit-scroll"><table class="promote-table"><thead><tr><th scope="col">Scegli</th><th scope="col">Contenuto</th><th scope="col">Cosa cambia</th><th scope="col">Stato su www</th></tr></thead><tbody>';
    foreach ($rev['items'] as $it) {
        [$label, $cls] = $states[$it['state']];
        $id = 'pk-' . substr(hash('sha256', $it['key']), 0, 12);
        $checked = in_array($it['state'], ['new', 'update', 'same'], true) ? ' checked' : '';
        $disabled = $it['state'] === 'blocked' ? ' disabled' : '';
        $out .= '<tr><td><input type="checkbox" id="' . $id . '" name="keys[]" value="' . $h($it['key']) . '"' . $checked . $disabled . '></td>'
            . '<td><label for="' . $id . '"><strong>' . $h($it['title']) . '</strong></label><br><small>' . $h($type($it['type'])) . ' · ' . $h($it['slug']) . (($it['main']['status'] ?? '') === 'draft' ? ' · bozza' : '') . '</small></td>'
            . '<td>' . $h($it['changes'] ? implode(', ', $it['changes']) : '—') . (!empty($it['media']) ? '<br><small>file: ' . $h(implode(', ', $it['media'])) . '</small>' : '') . '</td>'
            . '<td><span class="promote-tag ' . $cls . '">' . $h($label) . '</span>' . ($it['problems'] ? '<br><small>' . $h(implode('; ', $it['problems'])) . '</small>' : '') . '</td></tr>';
    }
    $out .= '</tbody></table></div><p><small>I contenuti non scelti restano sullo staging, da migrare in un secondo momento.</small></p>'
        . '<label>Password<input type="password" name="current_password" autocomplete="current-password" required maxlength="256"></label>'
        . '<label>Codice Authenticator<input name="otp" inputmode="numeric" pattern="[0-9]{6}" autocomplete="one-time-code" required maxlength="6"></label>'
        . '<p class="promote-buttons"><button type="submit" name="action" value="promote_apply">Metti in produzione i contenuti scelti</button></p></form></section>';
    return $out;
}
