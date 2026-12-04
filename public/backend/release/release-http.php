<?php
declare(strict_types=1);
/**
 * TPS Core — sezione "Pubblicazione" del pannello tecnico (release-core.php). Solo Amministratore Tecnico (updates.manage).
 * Sullo staging: token GitHub, controllo preliminare, avvio (password + Authenticator), stato e storico.
 * In produzione: versione installata e rimando al pannello dello staging.
 */
require_once __DIR__ . '/release-core.php';

const TPS_RELEASE_ACTIONS = ['release_token_save', 'release_token_remove', 'release_start', 'release_refresh'];

function releaseIsStaging(): bool { return defined('WEB_CORE_ENVIRONMENT') && WEB_CORE_ENVIRONMENT === 'staging'; }

/** Azione del pannello. $verified: password e codice Authenticator già controllati (solo per release_start). */
function releaseAction(PDO $pdo, TpsRelease $r, string $act, string $by, bool $verified): string
{
    try {
        if (!releaseIsStaging() && $act !== 'release_refresh') return 'La pubblicazione si avvia dal pannello tecnico dello staging.';
        switch ($act) {
            case 'release_token_save':
                $r->saveToken((string)($_POST['github_token'] ?? ''));
                auditEvent($pdo, 'release_token_save', 'success');
                return 'Token GitHub salvato (cifrato). Non verrà più mostrato.';
            case 'release_token_remove':
                $r->removeToken();
                auditEvent($pdo, 'release_token_remove', 'success');
                return 'Token GitHub tolto: la pubblicazione dal pannello è spenta.';
            case 'release_refresh':
                $s = $r->refresh();
                return 'Stato aggiornato: ' . (TpsRelease::STATES[$s['status'] ?? ''] ?? '—') . '.';
            case 'release_start':
                if (!$verified) { auditEvent($pdo, 'release_start', 'failure'); return 'Password o codice Authenticator errati: nessuna pubblicazione avviata.'; }
                if (($_POST['confirm'] ?? '') !== '1') return 'Spunta la conferma prima di avviare.';
                $s = $r->start((string)($_POST['sha'] ?? ''), $by);
                auditEvent($pdo, 'release_start_' . $s['mode'], 'success');
                return ($s['mode'] === 'install' ? 'Prima installazione' : 'Pubblicazione') . ' della versione ' . substr($s['sha'], 0, 7) . ' avviata: segui lo stato qui sotto.';
        }
        return 'Operazione non disponibile.';
    } catch (Throwable $e) {
        auditEvent($pdo, $act, 'failure');
        error_log('TPS pubblicazione ' . $act . ': ' . $e->getMessage());
        return 'Operazione non riuscita: ' . mb_substr($e->getMessage(), 0, 300);
    }
}

function releaseSectionHtml(TpsRelease $r): string
{
    $h = static fn($s): string => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $csrf = '<input type="hidden" name="csrf" value="' . $h($_SESSION['csrf'] ?? '') . '"><input type="hidden" name="section" value="updates">';
    $time = static function (?string $utc): string {
        if (!$utc) return '—';
        try { return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Europe/Rome'))->format('d/m/Y H:i'); } catch (Throwable) { return $utc; }
    };
    $short = static fn(?string $sha) => $sha ? substr($sha, 0, 7) : '—';
    $out = '';
    if (!empty($_SESSION['release_notice'])) { $out .= '<p role="status" class="promote-notice">' . $h($_SESSION['release_notice']) . '</p>'; unset($_SESSION['release_notice']); }
    if (!releaseIsStaging()) {
        $v = null; try { $v = $r->productionVersion(); } catch (Throwable) {}
        return $out . '<section class="panel promote"><h2>Pubblicazione</h2><p>Versione in produzione: <strong>' . $h($short($v)) . '</strong>.</p>'
            . '<p>Gli aggiornamenti del software si avviano dal pannello tecnico dello <strong>staging</strong>, dopo il collaudo: lì si vede la versione candidata e si conferma con password e Authenticator. I contenuti passano invece da "Pubblica su www".</p></section>';
    }
    try { $cfg = $r->config(); } catch (Throwable $e) { return $out . '<section class="panel promote"><h2>Pubblicazione</h2><p role="alert">' . $h($e->getMessage()) . '</p></section>'; }
    $s = $r->state();
    $active = $r->busy();
    if ($active) { try { $s = $r->refresh(); $active = $r->busy(); } catch (Throwable $e) { $out .= '<p role="alert">Stato non aggiornato: ' . $h(mb_substr($e->getMessage(), 0, 200)) . '</p>'; } }

    // stato attuale o ultimo esito
    $label = TpsRelease::STATES[$s['status'] ?? 'ready'] ?? '—';
    $out .= '<section class="panel promote"><h2>Pubblicazione in produzione</h2>';
    if (!empty($s['request'])) {
        $out .= '<p><strong>' . $h(($s['mode'] ?? '') === 'install' ? 'Prima installazione' : 'Aggiornamento') . ' ' . $h($short($s['sha'] ?? null)) . '</strong>: <span class="promote-tag' . (in_array($s['status'], ['error', 'restored'], true) ? ' promote-blocked' : ($s['status'] === 'done' ? ' promote-new' : '')) . '">' . $h($label) . '</span>'
            . (!empty($s['step']) ? ' · ' . $h($s['step']) : '') . '<br><small>avviata il ' . $h($time($s['at'] ?? null)) . ' da ' . $h($s['by'] ?? '') . (!empty($s['finished_at']) ? ' · finita il ' . $h($time($s['finished_at'])) : '') . '</small>'
            . (!empty($s['run_url']) ? '<br><a href="' . $h($s['run_url']) . '" target="_blank" rel="noopener noreferrer">Workflow su GitHub ↗</a>' : '') . '</p>'
            . (!empty($s['error']) ? '<p role="alert">' . $h($s['error']) . '</p>' : '');
        if ($active) $out .= '<form method="post" action="./">' . $csrf . '<button type="submit" name="action" value="release_refresh">Aggiorna lo stato</button></form>';
    }
    $out .= '</section>';

    // controllo preliminare e avvio
    $out .= '<section class="panel promote"><h2>Versione candidata</h2>';
    if (!$r->hasToken()) $out .= '<p>Per avviare la pubblicazione dal pannello serve un token GitHub (vedi sotto).</p>';
    else {
        $p = $r->preflight();
        $out .= '<table class="promote-table"><tbody><tr><th scope="row">Repository</th><td>' . $h($cfg['repository']) . ' · ' . $h($cfg['branch']) . '</td></tr>'
            . '<tr><th scope="row">Staging (collaudato)</th><td>' . $h($short($p['staging'])) . '</td></tr>'
            . '<tr><th scope="row">Produzione</th><td>' . ($p['production'] ? $h($short($p['production'])) : 'non installata') . ' · ' . $h($r->productionUrl()) . '</td></tr>'
            . '<tr><th scope="row">Operazione</th><td>' . ($p['mode'] === 'install' ? 'Prima installazione' : 'Aggiornamento') . '</td></tr></tbody></table>';
        if ($p['changes']) {
            $out .= '<h3>Modifiche</h3><ul class="promote-log">';
            foreach ($p['changes'] as $c) $out .= '<li><code>' . $h($c['sha']) . '</code> ' . $h($c['message']) . '</li>';
            $out .= '</ul>';
        }
        if ($p['problems']) $out .= '<p role="alert">Non si può pubblicare adesso: ' . $h(implode('; ', $p['problems'])) . '.</p>';
        else {
            $out .= '<form method="post" action="./" class="profile-forms">' . $csrf . '<input type="hidden" name="sha" value="' . $h($p['candidate']) . '">'
                . '<p>' . ($p['mode'] === 'install' ? 'La produzione verrà installata con la versione collaudata sullo staging: ambiente, Core, verifica. L\'indicizzazione si accende solo a verifica riuscita. Nessun account dello staging viene copiato.'
                    : 'Prima si fa il backup della produzione, poi build, pubblicazione e verifica. Contenuti, media, account e impostazioni di produzione restano com\'erano.') . '</p>'
                . '<label class="promote-check"><input type="checkbox" name="confirm" value="1" required> Ho collaudato questa versione sullo staging</label>'
                . '<label>Password<input type="password" name="current_password" autocomplete="current-password" required></label>'
                . '<label>Codice Authenticator<input name="otp" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required></label>'
                . '<p class="promote-buttons"><button type="submit" name="action" value="release_start">' . ($p['mode'] === 'install' ? 'Installa sito in produzione' : 'Pubblica aggiornamento in produzione') . '</button></p></form>';
        }
    }
    $out .= '</section>';

    // token
    $out .= '<section class="panel promote"><h2>Collegamento con GitHub</h2><p>Token GitHub <em>fine-grained</em> valido solo per il repository <strong>' . $h($cfg['repository']) . '</strong>, con i permessi "Actions: Read and write" e "Contents: Read-only". Si salva cifrato e non viene più mostrato.</p>'
        . '<p><strong>Stato:</strong> ' . ($r->hasToken() ? 'impostato' : 'non impostato') . '</p>'
        . '<form method="post" action="./" class="profile-forms">' . $csrf . '<label>Token GitHub<input type="password" name="github_token" autocomplete="off" spellcheck="false" required maxlength="300" placeholder="github_pat_…"></label>'
        . '<p class="promote-buttons"><button type="submit" name="action" value="release_token_save">' . ($r->hasToken() ? 'Sostituisci il token' : 'Salva il token') . '</button>'
        . ($r->hasToken() ? ' <button type="submit" name="action" value="release_token_remove" formnovalidate>Togli il token</button>' : '') . '</p></form></section>';

    // storico
    $hist = $r->history();
    if ($hist) {
        $out .= '<section class="panel promote"><h2>Storico</h2><ul class="promote-log">';
        foreach (array_slice($hist, 0, 10) as $x) $out .= '<li>' . $h($time($x['at'] ?? null)) . ' · ' . $h(($x['mode'] ?? '') === 'install' ? 'installazione' : 'aggiornamento') . ' ' . $h($short($x['sha'] ?? null))
            . ' · ' . $h(TpsRelease::STATES[$x['status'] ?? ''] ?? '') . ' · ' . $h($x['by'] ?? '') . (!empty($x['run_url']) ? ' · <a href="' . $h($x['run_url']) . '" target="_blank" rel="noopener noreferrer">workflow</a>' : '') . '</li>';
        $out .= '</ul></section>';
    }
    return $out;
}
