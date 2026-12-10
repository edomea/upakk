<?php
declare(strict_types=1);
/**
 * TPS Core — pubblicazione del software nella sezione "Staging" del pannello tecnico (release-core.php). Solo Amministratore
 * Tecnico (updates.manage). Sullo staging: token GitHub, controllo preliminare, avvio (password + Authenticator), stato e storico.
 * In produzione: versione installata e rimando al pannello dello staging.
 *
 * Prima installazione: lo staging genera il token di attivazione dell'Amministratore Tecnico di produzione e una nuova chiave del
 * collegamento Staging → Live. Al workflow vanno solo le impronte; il token resta cifrato sullo staging (mostrato all'Amministratore
 * Tecnico per 24 ore), la chiave nel collegamento "in attesa": a installazione riuscita lo staging la presenta a www (op "pair").
 */
require_once __DIR__ . '/release-core.php';
require_once __DIR__ . '/../content/content-core.php';
require_once __DIR__ . '/../content/content-promote-api.php';

const TPS_RELEASE_ACTIONS = ['release_token_save', 'release_token_remove', 'release_start', 'release_refresh', 'release_pair'];
const TPS_RELEASE_TOKEN_TTL = 86400;

/** Token di attivazione della produzione appena installata (cifrato sullo staging). */
function releaseActivationSave(string $dir, string $token, int $now): void
{
    $d = rtrim($dir, '/') . '/release';
    if (!is_dir($d) && !@mkdir($d, 0700, true) && !is_dir($d)) throw new RuntimeException('cartella privata della pubblicazione non disponibile');
    $f = "$d/activation.enc";
    file_put_contents($f, bkpSeal(json_encode(['token' => $token, 'at' => $now], JSON_THROW_ON_ERROR), bkpKey($dir)), LOCK_EX);
    chmod($f, 0600);
}

/** @return ?array{token:string,at:int} null se assente o scaduto (24 ore, come sul server di produzione) */
function releaseActivation(string $dir, ?int $now = null): ?array
{
    $f = rtrim($dir, '/') . '/release/activation.enc';
    if (!is_file($f)) return null;
    try { $a = json_decode(bkpUnseal(bkpPrivate($f), bkpKey($dir)), true); } catch (Throwable) { return null; }
    if (!is_array($a) || (int)($a['at'] ?? 0) < ($now ?? time()) - TPS_RELEASE_TOKEN_TTL) { @unlink($f); return null; }
    return ['token' => (string)$a['token'], 'at' => (int)$a['at']];
}

/**
 * Dopo la prima installazione riuscita: presenta a www la chiave del collegamento (solo se è ancora "in attesa").
 * @return ?string avviso (null = niente da fare)
 */
function releasePair(string $dir, ?Closure $transport = null): ?string
{
    $link = TpsPromoteLink::load($dir);
    if (!$link || ($link['pairing'] ?? '') !== 'pending' || empty($link['url'])) return null;
    $client = new TpsPromoteClient((string)$link['url'], (string)$link['key'], $transport);
    $client->call('pair', ['key' => (string)$link['key']]);
    unset($link['pairing']);
    if ($client->movedTo) $link['url'] = $client->movedTo;
    TpsPromoteLink::save($dir, $link);
    return 'Collegamento Staging → Live attivato da solo: "Pubblica su www" è pronto, senza incollare la chiave.';
}

function releaseIsStaging(): bool { return defined('WEB_CORE_ENVIRONMENT') && WEB_CORE_ENVIRONMENT === 'staging'; }

/** Azione del pannello. $verified: password e codice Authenticator già controllati (solo per release_start). */
function releaseAction(PDO $pdo, TpsRelease $r, string $dir, string $act, string $by, bool $verified, ?Closure $transport = null): string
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
                $msg = 'Stato aggiornato: ' . (TpsRelease::STATES[$s['status'] ?? ''] ?? '—') . '.';
                if (($s['mode'] ?? '') === 'install' && ($s['status'] ?? '') === 'done') { try { $msg .= ' ' . (releasePair($dir, $transport) ?? ''); } catch (Throwable $e) { $msg .= ' Collegamento con www non ancora attivo: ' . mb_substr($e->getMessage(), 0, 200); } }
                return trim($msg);
            case 'release_pair':
                $m = releasePair($dir, $transport);
                auditEvent($pdo, 'release_pair', 'success');
                return $m ?? 'Il collegamento con www è già attivo.';
            case 'release_start':
                if (!$verified) { auditEvent($pdo, 'release_start', 'failure'); return 'Password o codice Authenticator errati: nessuna pubblicazione avviata.'; }
                if (($_POST['confirm'] ?? '') !== '1') return 'Spunta la conferma prima di avviare.';
                $sha = (string)($_POST['sha'] ?? '');
                $install = [];
                if ($r->preflight()['mode'] === 'install') {
                    // segreti della nuova produzione: restano qui, al workflow solo le impronte
                    $token = bin2hex(random_bytes(32));
                    $key = TpsPromoteLink::generate();
                    TpsPromoteLink::save($dir, ['url' => TpsPromoteLink::normalizeUrl($r->productionUrl()), 'key' => $key, 'created_at' => gmdate('Y-m-d H:i:s'), 'pairing' => 'pending']);
                    releaseActivationSave($dir, $token, time());
                    $install = ['attivazione' => hash('sha256', $token), 'collegamento' => TpsPromoteLink::pairingDigest($key)];
                }
                $s = $r->start($sha, $by, $install);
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

/** $view: "operations" (stato, avvio, storico), "options" (collegamento con GitHub, in Staging > Opzioni) o "all". */
function releaseSectionHtml(TpsRelease $r, string $dir, string $view = 'all'): string
{
    $h = static fn($s): string => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $csrf = '<input type="hidden" name="csrf" value="' . $h($_SESSION['csrf'] ?? '') . '"><input type="hidden" name="section" value="staging">';
    $time = static function (?string $utc): string {
        if (!$utc) return '—';
        try { return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Europe/Rome'))->format('d/m/Y H:i'); } catch (Throwable) { return $utc; }
    };
    $short = static fn(?string $sha) => $sha ? substr($sha, 0, 7) : '—';
    $out = '';
    if (!empty($_SESSION['release_notice'])) { $out .= '<p role="status" class="promote-notice">' . $h($_SESSION['release_notice']) . '</p>'; unset($_SESSION['release_notice']); }
    if (!releaseIsStaging()) {
        if ($view === 'options') return $out;
        $v = null; try { $v = $r->productionVersion(); } catch (Throwable) {}
        return $out . '<section class="panel promote"><h2>Pubblicazione del software</h2><p>Versione in produzione: <strong>' . $h($short($v)) . '</strong>.</p>'
            . '<p>Le evoluzioni tecniche (Core, tema, plugin) arrivano dallo <strong>staging</strong> con il tasto "Sync in produzione" del pannello tecnico, dopo il collaudo, con password e Authenticator. I contenuti si scrivono direttamente qui su www.</p></section>';
    }
    try { $cfg = $r->config(); } catch (Throwable $e) { return $out . '<section class="panel promote"><h2>Pubblicazione</h2><p role="alert">' . $h($e->getMessage()) . '</p></section>'; }
    // collegamento con GitHub (Staging > Opzioni)
    [$ghOwner] = explode('/', $cfg['repository']);
    $ghUrl = 'https://github.com/settings/personal-access-tokens/new?' . http_build_query(['name' => 'TPS Sync ' . $cfg['repository'], 'description' => 'Sync in produzione dal pannello tecnico dello staging (TPS)', 'target_name' => $ghOwner, 'expires_in' => 366, 'actions' => 'write', 'contents' => 'read']);
    $tokenHtml = '<section class="panel promote"><h2>Collegamento con GitHub</h2>'
        . '<p><strong>A cosa serve.</strong> Il pannello non tocca mai direttamente il server di produzione: il tasto "Sync in produzione" chiede a GitHub di avviare il workflow <code>' . $h($cfg['workflow']) . '</code> (backup, compilazione, pubblicazione, verifica). Per avviarlo serve questo token, valido solo per il repository <strong>' . $h($cfg['repository']) . '</strong>.</p>'
        . '<h3>Come creare il token (5 minuti)</h3><ol>'
        . '<li>Accedi a GitHub con l\'account proprietario del repository (<strong>' . $h($ghOwner) . '</strong>) e apri <a href="' . $h($ghUrl) . '" target="_blank" rel="noopener noreferrer">GitHub → nuovo token fine-grained ↗</a>: nome, descrizione, proprietario, scadenza e permessi sono già compilati.</li>'
        . '<li><strong>Resource owner</strong>: <code>' . $h($ghOwner) . '</code>. <strong>Expiration</strong>: al massimo 1 anno (segnati la data: alla scadenza il Sync si ferma finché non metti un token nuovo).</li>'
        . '<li><strong>Repository access</strong>: scegli <em>Only select repositories</em> e seleziona solo <code>' . $h($cfg['repository']) . '</code>.</li>'
        . '<li><strong>Permissions → Repository permissions</strong>: <em>Actions</em> = <strong>Read and write</strong>, <em>Contents</em> = <strong>Read-only</strong> (Metadata = Read-only si aggiunge da solo). Nient\'altro.</li>'
        . '<li>Premi <strong>Generate token</strong> e copia il codice che inizia con <code>github_pat_</code>: GitHub lo mostra una volta sola.</li>'
        . '<li>Incollalo qui sotto e premi <strong>Salva il token</strong>. Viene cifrato con la chiave del sito e non si rivede più; puoi sempre sostituirlo o toglierlo.</li></ol>'
        . '<p><small>Se il link non precompila i campi (GitHub cambia ogni tanto la pagina): GitHub → foto profilo → Settings → Developer settings → Personal access tokens → Fine-grained tokens → Generate new token, e imposta i valori sopra. Non usare i token "classic": danno accesso a tutti i repository.</small></p>'
        . '<p><strong>Stato:</strong> ' . ($r->hasToken() ? 'impostato' : 'non impostato') . '</p>'
        . '<form method="post" action="./" class="profile-forms">' . $csrf . '<label>Token GitHub<input type="password" name="github_token" autocomplete="off" spellcheck="false" required maxlength="300" placeholder="github_pat_…"></label>'
        . '<p class="promote-buttons"><button type="submit" name="action" value="release_token_save">' . ($r->hasToken() ? 'Sostituisci il token' : 'Salva il token') . '</button>'
        . ($r->hasToken() ? ' <button type="submit" name="action" value="release_token_remove" formnovalidate>Togli il token</button>' : '') . '</p></form></section>';

    if ($view === 'options') return $out . $tokenHtml;
    $s = $r->state();
    $active = $r->busy();
    if ($active) { try { $s = $r->refresh(); $active = $r->busy(); } catch (Throwable $e) { $out .= '<p role="alert">Stato non aggiornato: ' . $h(mb_substr($e->getMessage(), 0, 200)) . '</p>'; } }
    // prima installazione riuscita: collegamento con www attivato da solo
    $pairError = null;
    if (($s['mode'] ?? '') === 'install' && ($s['status'] ?? '') === 'done') {
        try { $m = releasePair($dir); if ($m) $out .= '<p role="status" class="promote-notice">' . $h($m) . '</p>'; } catch (Throwable $e) { $pairError = $e->getMessage(); }
    }

    // stato attuale o ultimo esito
    $label = TpsRelease::STATES[$s['status'] ?? 'ready'] ?? '—';
    $out .= '<section class="panel promote"><h2>Pubblicazione in produzione</h2>';
    if (!empty($s['request'])) {
        $out .= '<p><strong>' . $h(($s['mode'] ?? '') === 'install' ? 'Prima installazione' : 'Aggiornamento') . ' ' . $h($short($s['sha'] ?? null)) . '</strong>: <span class="promote-tag' . (in_array($s['status'], ['error', 'restored'], true) ? ' promote-blocked' : ($s['status'] === 'done' ? ' promote-new' : '')) . '">' . $h($label) . '</span>'
            . (!empty($s['step']) ? ' · ' . $h($s['step']) : '') . '<br><small>avviata il ' . $h($time($s['at'] ?? null)) . ' da ' . $h($s['by'] ?? '') . (!empty($s['finished_at']) ? ' · finita il ' . $h($time($s['finished_at'])) : '') . '</small>'
            . (!empty($s['run_url']) ? '<br><a href="' . $h($s['run_url']) . '" target="_blank" rel="noopener noreferrer">Workflow su GitHub ↗</a>' : '') . '</p>'
            . (!empty($s['error']) ? '<p role="alert">' . $h($s['error']) . '</p>' : '');
        if ($active) $out .= '<form method="post" action="./">' . $csrf . '<button type="submit" name="action" value="release_refresh">Aggiorna lo stato</button></form>';
        if (($s['mode'] ?? '') === 'install' && !in_array($s['status'] ?? '', ['error', 'restored'], true) && ($a = releaseActivation($dir))) {
            $url = $r->productionUrl() . '/backend/';
            $out .= '<div class="promote-key"><p><strong>Token di attivazione della produzione</strong>' . ($s['status'] === 'done' ? '' : ' (utilizzabile a installazione finita)') . ': apri <a href="' . $h($url) . '" target="_blank" rel="noopener noreferrer">' . $h($url) . '</a>, incolla il token e crea l\'Amministratore Tecnico di produzione con un nuovo Authenticator. Vale 24 ore e una sola volta; nessun account dello staging viene copiato.</p><code>' . $h($a['token']) . '</code></div>';
        }
        try { $link = TpsPromoteLink::load($dir); } catch (Throwable) { $link = null; }
        if (($s['mode'] ?? '') === 'install' && ($link['pairing'] ?? '') === 'pending') {
            $out .= '<p>Collegamento Staging → Live: ' . ($s['status'] === 'done' ? 'non ancora attivo' . ($pairError ? ' (' . $h(mb_substr($pairError, 0, 200)) . ')' : '') : 'si attiva da solo a installazione finita') . '.</p>';
            if ($s['status'] === 'done') $out .= '<form method="post" action="./">' . $csrf . '<button type="submit" name="action" value="release_pair">Attiva il collegamento con www</button></form>';
        }
    }
    $out .= '</section>';

    // controllo preliminare e avvio
    $out .= '<section class="panel promote"><h2>Sync in produzione</h2><p>Trasferisce in produzione le evoluzioni tecniche collaudate sullo staging (Core, tema, plugin): i contenuti di www non vengono toccati.</p>';
    if (!$r->hasToken()) $out .= '<p>Per avviare la pubblicazione dal pannello serve un token GitHub: impostalo in <a href="./?section=staging&amp;tab=opzioni">Staging &gt; Opzioni</a>.</p>';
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
        $aligned = $p['production'] !== null && $p['production'] === $p['staging'];
        if ($aligned && count($p['problems']) === 1) $out .= '<p role="status" class="promote-notice"><strong>Produzione allineata</strong>: nessuna variazione tecnica da trasferire. Il tasto Sync compare quando lo staging ha una versione nuova.</p>';
        elseif ($p['problems']) $out .= '<p role="alert">Sync non disponibile adesso: ' . $h(implode('; ', $p['problems'])) . '.</p>';
        else {
            $out .= '<form method="post" action="./" class="profile-forms">' . $csrf . '<input type="hidden" name="sha" value="' . $h($p['candidate']) . '">'
                . '<p>' . ($p['mode'] === 'install' ? 'La produzione verrà installata con la versione collaudata sullo staging: ambiente, database, Core, verifica. L\'indicizzazione si accende solo a verifica riuscita. Nessun account dello staging viene copiato: riceverai qui il token per attivare l\'Amministratore Tecnico di produzione. Il collegamento "Pubblica su www" si attiva da solo con una nuova chiave.'
                    : 'Prima si fa il backup della produzione, poi build, pubblicazione e verifica. Contenuti, media, account e impostazioni di produzione restano com\'erano.') . '</p>'
                . '<label class="promote-check"><input type="checkbox" name="confirm" value="1" required> Ho collaudato questa versione sullo staging</label>'
                . '<label>Password<input type="password" name="current_password" autocomplete="current-password" required></label>'
                . '<label>Codice Authenticator<input name="otp" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required></label>'
                . '<p class="promote-buttons"><button type="submit" name="action" value="release_start">' . ($p['mode'] === 'install' ? 'Installa sito in produzione' : 'Sync in produzione') . '</button></p></form>';
        }
    }
    $out .= '</section>';

    if ($view === 'all') $out .= $tokenHtml;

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
