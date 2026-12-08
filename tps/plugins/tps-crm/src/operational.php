<?php
declare(strict_types=1);
// TPS CRM — sezione "CRM" della dashboard operativa (Runtime 1.1/1.3): lead, scheda del lead, nuovo lead, compiti, impostazioni.
// Azioni POST con CSRF del Core; le operazioni delicate (cancellazione dei dati, impostazioni) chiedono password + Authenticator.

const TPS_CRM_TZ = 'Europe/Rome';

function tpsCrmE(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function tpsCrmTime(?string $utc): string
{
    if (!$utc) return '—';
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone(TPS_CRM_TZ))->format('d/m/Y H:i');
}

/** Utenti dello staff che possono lavorare i lead (lettura sola della directory del Core; vuoto se non disponibile). */
function tpsCrmStaff(PDO $pdo): array
{
    static $cache = null;
    if ($cache !== null) return $cache;
    $cache = [];
    try {
        foreach ($pdo->query("SELECT p.id, p.username, p.role_id FROM twc_pending_accounts p LEFT JOIN twc_staff_state s ON s.account_id = p.id WHERE COALESCE(s.status, 'active') = 'active' ORDER BY p.username")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $role = (string)$r['role_id'];
            $ok = !function_exists('roleAllows') || roleAllows($role, 'crm.leads') || roleAllows($role, 'crm.manage');
            if ($ok) $cache[(int)$r['id']] = (string)$r['username'];
        }
    } catch (Throwable) { $cache = []; }
    return $cache;
}

function tpsCrmOwnerName(PDO $pdo, ?int $id, array $user): string
{
    if ($id === null) return 'nessuno';
    if ($id === (int)$user['id']) return 'tu (' . tpsCrmE($user['username']) . ')';
    return tpsCrmE(tpsCrmStaff($pdo)[$id] ?? ('utente #' . $id));
}

function tpsCrmForm(array $user, string $action, string $inner, string $button, bool $reauth = false, string $style = ''): string
{
    $auth = $reauth ? '<label>Password attuale <input type="password" name="current_password" autocomplete="current-password" required maxlength="256"></label>'
        . '<label>Codice Authenticator <input name="otp" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" required maxlength="6"></label>' : '';
    return '<form method="post" action="./" class="profile-forms"' . ($style !== '' ? ' style="' . tpsCrmE($style) . '"' : '') . '><input type="hidden" name="csrf" value="' . tpsCrmE($user['csrf'] ?? '') . '">'
        . '<input type="hidden" name="section" value="crm">' . $inner . $auth . '<button name="action" value="' . tpsCrmE($action) . '">' . tpsCrmE($button) . '</button></form>';
}

function tpsCrmTabs(string $tab, array $user): string
{
    $tabs = ['lead' => 'Lead', 'nuovo' => '+ Nuovo lead', 'compiti' => 'Compiti'];
    if (($user['can'])('crm.manage')) $tabs['impostazioni'] = 'Privacy e impostazioni';
    $out = '<nav class="panel" aria-label="CRM" style="display:flex;gap:16px;flex-wrap:wrap">';
    foreach ($tabs as $id => $label) $out .= '<a href="?section=crm&amp;tab=' . $id . '"' . ($tab === $id ? ' aria-current="page" style="font-weight:bold"' : '') . '>' . tpsCrmE($label) . '</a>';
    return $out . '</nav>';
}

function tpsCrmLimitedUser(array $user): bool { return !($user['can'])('crm.view') && !($user['can'])('crm.manage'); }

function tpsCrmOpRender(TpsCrm $crm, array $q, array $user): string
{
    $tab = in_array($q['tab'] ?? '', ['lead', 'nuovo', 'compiti', 'impostazioni'], true) ? $q['tab'] : 'lead';
    if ($tab === 'impostazioni' && !($user['can'])('crm.manage')) $tab = 'lead';
    $st = $crm->stats();
    $head = '<section class="panel"><h2>CRM · Trasys CRM System</h2><dl class="health">';
    foreach (TpsCrm::STAGES as $id => $label) $head .= '<div><dt>' . tpsCrmE($label) . '</dt><dd>' . (int)$st['stages'][$id] . '</dd></div>';
    $head .= '<div><dt>Compiti aperti</dt><dd>' . (int)$st['open_tasks'] . '</dd></div></dl>'
        . '<p>Nuovi lead negli ultimi ' . (int)$st['days'] . ' giorni: <strong>' . (int)$st['new_last_days'] . '</strong> · diventati clienti: <strong>' . (int)$st['customers_last_days'] . '</strong>.'
        . (tpsCrmLimitedUser($user) ? ' Vedi solo i lead assegnati a te.' : '') . '</p></section>';
    $body = match ($tab) {
        'nuovo' => tpsCrmNewForm($user),
        'compiti' => tpsCrmTasksView($crm, $user),
        'impostazioni' => tpsCrmSettingsView($crm, $user),
        default => isset($q['id']) ? tpsCrmLeadView($crm, (int)$q['id'], $user) : tpsCrmLeadList($crm, $q, $user),
    };
    return $head . tpsCrmTabs($tab, $user) . $body;
}

function tpsCrmLeadList(TpsCrm $crm, array $q, array $user): string
{
    $f = ['stage' => (string)($q['stage'] ?? 'open'), 'source' => (string)($q['source'] ?? ''), 'q' => (string)($q['q'] ?? '')];
    if (tpsCrmLimitedUser($user)) $f['owner'] = (int)$user['id'];
    if (($q['mine'] ?? '') === '1') $f['owner'] = (int)$user['id'];
    $rows = $crm->leads($f, 300);
    $opt = static function (array $items, string $cur, string $all): string {
        $o = '<option value="">' . tpsCrmE($all) . '</option>';
        foreach ($items as $id => $label) $o .= '<option value="' . tpsCrmE($id) . '"' . ($cur === $id ? ' selected' : '') . '>' . tpsCrmE($label) . '</option>';
        return $o;
    };
    $filters = '<form method="get" action="./" style="display:flex;gap:12px;flex-wrap:wrap;align-items:end"><input type="hidden" name="section" value="crm"><input type="hidden" name="tab" value="lead">'
        . '<label>Fase <select name="stage">' . $opt(['open' => 'Aperti'] + TpsCrm::STAGES, $f['stage'], 'Tutte') . '</select></label>'
        . '<label>Fonte <select name="source">' . $opt(TpsCrm::SOURCES, $f['source'], 'Tutte') . '</select></label>'
        . '<label>Email o telefono esatto <input name="q" maxlength="254" value="' . tpsCrmE($f['q']) . '"></label>'
        . (tpsCrmLimitedUser($user) ? '' : '<label><input type="checkbox" name="mine" value="1"' . (($q['mine'] ?? '') === '1' ? ' checked' : '') . '> Solo i miei</label>')
        . '<button>Filtra</button></form>';
    $tr = '';
    foreach ($rows as $r) {
        $tr .= '<tr><td><a href="?section=crm&amp;tab=lead&amp;id=' . $r['id'] . '">' . tpsCrmE($r['name']) . '</a><br><small>' . tpsCrmE(trim($r['email'] . ' ' . $r['phone'])) . '</small></td>'
            . '<td>' . tpsCrmE(TpsCrm::STAGES[$r['stage']] ?? $r['stage']) . '</td><td>' . tpsCrmE(TpsCrm::SOURCES[$r['source']] ?? $r['source']) . ($r['campaign'] !== '' ? '<br><small>' . tpsCrmE($r['campaign']) . '</small>' : '') . '</td>'
            . '<td>' . tpsCrmE($r['country'] ?: '—') . '</td><td>' . tpsCrmOwnerName($crm->pdo, $r['owner_id'], $user) . '</td><td>' . tpsCrmE(tpsCrmTime($r['last_activity_at'])) . '</td></tr>';
    }
    if ($tr === '') $tr = '<tr><td colspan="6">Nessun lead con questi filtri. I lead arrivano dai moduli del sito, dagli annunci e dai messaggi quando i canali saranno collegati (sezione Social e Ads), oppure da "+ Nuovo lead".</td></tr>';
    return '<section class="panel"><h2>Lead</h2>' . $filters . '<div class="audit-scroll"><table><thead><tr><th>Contatto</th><th>Fase</th><th>Fonte</th><th>Paese</th><th>Assegnato a</th><th>Ultima attività</th></tr></thead><tbody>' . $tr . '</tbody></table></div>'
        . '<p><small>Nome e recapiti sono cifrati nel database; negli elenchi email e telefono sono mascherati.</small></p></section>';
}

function tpsCrmLeadView(TpsCrm $crm, int $id, array $user): string
{
    try { $l = $crm->lead($id); } catch (InvalidArgumentException) { return '<section class="panel"><p role="alert">Lead non trovato.</p></section>'; }
    if (!TpsCrm::canSee($l, $user)) return '<section class="panel"><p role="alert">Questo lead non è assegnato a te.</p></section>';
    $crm->logAccess((int)$user['id'], 'view', 'lead:' . $l['uuid']);
    $c = $l['contact'];
    $manage = ($user['can'])('crm.manage');
    $hid = '<input type="hidden" name="lead" value="' . (int)$l['id'] . '">';
    $out = '<section class="panel"><p><a href="?section=crm&amp;tab=lead">← Tutti i lead</a></p><h2>' . tpsCrmE($c['anonymized_at'] ? 'Contatto anonimo' : ($c['name'] ?: 'Contatto senza nome')) . '</h2><dl class="health">'
        . '<div><dt>Fase</dt><dd>' . tpsCrmE(TpsCrm::STAGES[$l['stage']] ?? $l['stage']) . '</dd></div>'
        . '<div><dt>Email</dt><dd>' . tpsCrmE($c['email'] ?: '—') . '</dd></div><div><dt>Telefono</dt><dd>' . tpsCrmE($c['phone'] ?: '—') . '</dd></div>'
        . '<div><dt>Lingua / paese</dt><dd>' . tpsCrmE(strtoupper($c['lang'] ?: '—') . ' / ' . ($c['country'] ?: '—')) . '</dd></div>'
        . '<div><dt>Fonte</dt><dd>' . tpsCrmE(TpsCrm::SOURCES[$l['source']] ?? $l['source']) . '</dd></div>'
        . '<div><dt>Campagna</dt><dd>' . tpsCrmE($l['campaign'] ?: ($l['utm_campaign'] ?: '—')) . '</dd></div>'
        . '<div><dt>Assegnato a</dt><dd>' . tpsCrmOwnerName($crm->pdo, $l['owner_id'] === null ? null : (int)$l['owner_id'], $user) . '</dd></div>'
        . '<div><dt>Creato</dt><dd>' . tpsCrmE(tpsCrmTime($l['created_at'])) . '</dd></div></dl>';
    $cons = '';
    foreach (TpsCrm::PURPOSES as $p => $label) {
        $s = $l['consents'][$p] ?? null;
        $cons .= '<li>' . tpsCrmE($label) . ': <strong>' . ($s === null ? 'mai chiesto' : ($s['granted'] ? 'sì' : 'no / revocato')) . '</strong>'
            . ($s ? ' <small>(' . tpsCrmE(tpsCrmTime($s['at'])) . ', ' . tpsCrmE(TpsCrm::SOURCES[$s['source']] ?? $s['source']) . ($s['version'] !== '' ? ', testo ' . tpsCrmE($s['version']) : '') . ')</small>' : '') . '</li>';
    }
    $out .= '<h3>Consensi</h3><ul>' . $cons . '</ul>';
    if ($manage && !$c['anonymized_at']) {
        $sel = '<select name="purpose">'; foreach (TpsCrm::PURPOSES as $p => $label) $sel .= '<option value="' . $p . '">' . tpsCrmE($label) . '</option>'; $sel .= '</select>';
        $out .= tpsCrmForm($user, 'p_crm_consent', $hid . '<label>Finalità ' . $sel . '</label><label>Stato <select name="granted"><option value="0">Revoca</option><option value="1">Concesso (raccolto per iscritto o a voce, annotato)</option></select></label>'
            . '<label>Versione del testo <input name="version" maxlength="40" placeholder="es. 2026-12-08"></label>', 'Registra consenso');
    }
    $out .= '</section>';

    // azioni
    $acts = '<section class="panel"><h2>Lavora il lead</h2>';
    if (!$c['anonymized_at']) {
        $stages = '<select name="stage">'; foreach (TpsCrm::STAGES as $s => $label) $stages .= '<option value="' . $s . '"' . ($s === $l['stage'] ? ' selected' : '') . '>' . tpsCrmE($label) . '</option>'; $stages .= '</select>';
        $acts .= tpsCrmForm($user, 'p_crm_stage', $hid . '<label>Fase ' . $stages . '</label><label>Motivo (se perso) <input name="reason" maxlength="120"></label>', 'Cambia fase');
        $acts .= tpsCrmForm($user, 'p_crm_note', $hid . '<label>Tipo <select name="kind"><option value="note">Nota</option><option value="call">Chiamata</option><option value="message">Messaggio</option><option value="email">Email</option></select></label>'
            . '<label>Testo <textarea name="text" rows="3" maxlength="2000" required></textarea></label><p><small>Non scrivere dati sanitari, religiosi o altre categorie particolari, né dati di pagamento.</small></p>', 'Aggiungi alla cronologia');
        $acts .= tpsCrmForm($user, 'p_crm_task', $hid . '<label>Compito <input name="title" maxlength="160" required placeholder="es. Richiamare per il pacco XL"></label><label>Scadenza <input type="datetime-local" name="due"></label>', 'Aggiungi compito');
        if ($manage) {
            $own = '<select name="owner"><option value="">Nessuno</option>';
            foreach (tpsCrmStaff($crm->pdo) + [(int)$user['id'] => (string)$user['username']] as $uid => $name) $own .= '<option value="' . (int)$uid . '"' . ((int)($l['owner_id'] ?? 0) === (int)$uid ? ' selected' : '') . '>' . tpsCrmE($name) . '</option>';
            $acts .= tpsCrmForm($user, 'p_crm_assign', $hid . '<label>Assegna a ' . $own . '</select></label>', 'Assegna');
        }
    }
    $tasks = '';
    foreach ($crm->tasksOf((int)$l['id']) as $t) {
        $tasks .= '<li>' . ($t['done_at'] ? '<s>' . tpsCrmE($t['title']) . '</s>' : tpsCrmE($t['title'])) . ' <small>' . ($t['due_at'] ? 'entro ' . tpsCrmE(tpsCrmTime($t['due_at'])) : 'senza scadenza') . '</small>'
            . ($t['done_at'] ? '' : ' ' . tpsCrmForm($user, 'p_crm_task_done', '<input type="hidden" name="task" value="' . (int)$t['id'] . '">', 'Fatto', false, 'display:inline-block')) . '</li>';
    }
    $acts .= '<h3>Compiti</h3>' . ($tasks !== '' ? '<ul>' . $tasks . '</ul>' : '<p>Nessun compito.</p>') . '</section>';

    $tl = '';
    foreach ($crm->timeline((int)$l['id']) as $a) {
        $txt = $a['body'];
        if ($a['kind'] === 'stage') $txt = (TpsCrm::STAGES[$a['meta']['from'] ?? ''] ?? '?') . ' → ' . (TpsCrm::STAGES[$a['meta']['to'] ?? ''] ?? '?') . (($a['meta']['reason'] ?? '') !== '' ? ' (' . $a['meta']['reason'] . ')' : '');
        if ($a['kind'] === 'consent') $txt = (TpsCrm::PURPOSES[$a['meta']['purpose'] ?? ''] ?? '?') . ': ' . (!empty($a['meta']['granted']) ? 'concesso' : 'revocato');
        $tl .= '<tr><td>' . tpsCrmE(tpsCrmTime($a['at'])) . '</td><td>' . tpsCrmE(TpsCrm::ACTIVITY[$a['kind']] ?? $a['kind']) . '</td><td style="white-space:pre-wrap">' . tpsCrmE($txt) . '</td><td>' . ($a['by_user'] === null ? 'sistema' : tpsCrmOwnerName($crm->pdo, $a['by_user'], $user)) . '</td></tr>';
    }
    $hist = '<section class="panel"><h2>Cronologia</h2><div class="audit-scroll"><table><thead><tr><th>Quando</th><th>Tipo</th><th>Dettaglio</th><th>Chi</th></tr></thead><tbody>' . $tl . '</tbody></table></div></section>';

    $erase = '';
    if ($manage && !$c['anonymized_at']) {
        $erase = '<section class="panel"><h2>Cancellazione su richiesta (GDPR)</h2><p>Per chi chiede di essere cancellato: nome, recapiti e testi vengono eliminati, il lead aperto diventa "Perso". Restano solo i conteggi. Non si può annullare.</p>'
            . tpsCrmForm($user, 'p_crm_erase', $hid . '<label class="staff-check"><input type="checkbox" name="confirm" value="yes" required> Confermo la cancellazione dei dati di questo contatto.</label>', 'Cancella i dati del contatto', true) . '</section>';
    }
    return $out . $acts . $hist . $erase;
}

function tpsCrmNewForm(array $user): string
{
    $src = '<select name="source">';
    foreach (['manual', 'store', 'whatsapp', 'instagram_dm', 'messenger', 'site_form'] as $s) $src .= '<option value="' . $s . '">' . tpsCrmE(TpsCrm::SOURCES[$s]) . '</option>';
    $src .= '</select>';
    $cons = '';
    foreach (TpsCrm::PURPOSES as $p => $label) $cons .= '<label class="staff-check"><input type="checkbox" name="consent_' . $p . '" value="1"> ' . tpsCrmE($label) . '</label>';
    return '<section class="panel"><h2>Nuovo lead</h2><p>Per le richieste arrivate in negozio, al telefono o in chat. Serve almeno email o telefono; se il contatto esiste già, la richiesta si aggiunge al suo lead aperto.</p>'
        . tpsCrmForm($user, 'p_crm_new', '<label>Nome <input name="name" maxlength="120"></label><label>Email <input type="email" name="email" maxlength="254"></label>'
            . '<label>Telefono (con prefisso, es. +48…) <input name="phone" maxlength="20"></label><label>Lingua <select name="lang"><option value="it">Italiano</option><option value="pl">Polacco</option><option value="en">Inglese</option></select></label>'
            . '<label>Paese (2 lettere) <input name="country" maxlength="2" pattern="[A-Za-z]{2}" placeholder="IT"></label><label>Fonte ' . $src . '</label>'
            . '<label>Richiesta <textarea name="note" rows="3" maxlength="2000"></textarea></label>'
            . '<fieldset><legend>Consensi raccolti (solo quelli dati davvero dal cliente)</legend>' . $cons . '<label>Versione del testo informativo <input name="consent_version" maxlength="40" placeholder="es. 2026-12-08"></label></fieldset>'
            . '<label class="staff-check"><input type="checkbox" name="assign_me" value="1" checked> Assegna a me</label>', 'Crea lead') . '</section>';
}

function tpsCrmTasksView(TpsCrm $crm, array $user): string
{
    $mine = tpsCrmLimitedUser($user) ? (int)$user['id'] : null;
    $rows = '';
    foreach ($crm->openTasks($mine) as $t) {
        $late = $t['due_at'] !== null && strtotime($t['due_at'] . ' UTC') < time();
        $rows .= '<tr><td>' . ($late ? '<strong>' : '') . tpsCrmE(tpsCrmTime($t['due_at'])) . ($late ? ' · in ritardo</strong>' : '') . '</td><td><a href="?section=crm&amp;tab=lead&amp;id=' . (int)$t['lead_id'] . '">' . tpsCrmE($t['title']) . '</a></td>'
            . '<td>' . tpsCrmOwnerName($crm->pdo, $t['owner_id'] === null ? null : (int)$t['owner_id'], $user) . '</td><td>' . tpsCrmForm($user, 'p_crm_task_done', '<input type="hidden" name="task" value="' . (int)$t['id'] . '"><input type="hidden" name="back" value="compiti">', 'Fatto', false, 'display:inline-block') . '</td></tr>';
    }
    if ($rows === '') $rows = '<tr><td colspan="4">Nessun compito aperto.</td></tr>';
    return '<section class="panel"><h2>Compiti aperti</h2><div class="audit-scroll"><table><thead><tr><th>Scadenza</th><th>Compito</th><th>Assegnato a</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table></div></section>';
}

function tpsCrmSettingsView(TpsCrm $crm, array $user): string
{
    $log = '';
    foreach ($crm->accessLog(50) as $r) $log .= '<tr><td>' . tpsCrmE(tpsCrmTime($r['at'])) . '</td><td>' . tpsCrmOwnerName($crm->pdo, (int)$r['user_id'], $user) . '</td><td>' . tpsCrmE($r['action']) . '</td><td><code>' . tpsCrmE($r['target']) . '</code></td><td>' . tpsCrmE($r['reason']) . '</td></tr>';
    if ($log === '') $log = '<tr><td colspan="5">Nessuna consultazione registrata.</td></tr>';
    return '<section class="panel"><h2>Conservazione dei dati</h2><p>I contatti che non sono diventati clienti e restano senza attività oltre questo periodo vengono resi anonimi ogni notte. '
        . 'Valore da confermare con il consulente privacy (proposta: 365 giorni).</p>'
        . tpsCrmForm($user, 'p_crm_settings', '<label>Giorni di conservazione dei lead non convertiti <input type="number" name="retention_days" min="30" max="3650" required value="' . $crm->retentionDays() . '"></label>', 'Salva', true) . '</section>'
        . '<section class="panel"><h2>Registro delle consultazioni</h2><p>Ogni apertura di una scheda con dati in chiaro e ogni cancellazione restano qui.</p><div class="audit-scroll"><table><thead><tr><th>Quando</th><th>Chi</th><th>Azione</th><th>Lead</th><th>Motivo</th></tr></thead><tbody>' . $log . '</tbody></table></div></section>';
}

/** Azioni operative del CRM. @return array{notice:string, query?:string} */
function tpsCrmOpAction(TpsCrm $crm, string $act, array $post, array $user): array
{
    $uid = (int)$user['id'];
    $leadId = (int)($post['lead'] ?? 0);
    $back = static fn(int $id): string => 'tab=lead&id=' . $id;
    $guard = static function (int $id) use ($crm, $user): void {
        $l = $crm->lead($id);
        if (!TpsCrm::canSee($l, $user)) throw new RuntimeException('lead non assegnato a te');
        if ($l['contact']['anonymized_at']) throw new RuntimeException('contatto anonimizzato');
    };
    switch ($act) {
        case 'p_crm_new':
            $consents = [];
            foreach (array_keys(TpsCrm::PURPOSES) as $p) if (($post['consent_' . $p] ?? '') === '1') $consents[$p] = true;
            $r = $crm->upsertLead(['source' => in_array($post['source'] ?? '', ['manual', 'store', 'whatsapp', 'instagram_dm', 'messenger', 'site_form'], true) ? $post['source'] : 'manual',
                'name' => $post['name'] ?? '', 'email' => $post['email'] ?? '', 'phone' => $post['phone'] ?? '', 'lang' => $post['lang'] ?? '', 'country' => $post['country'] ?? '',
                'note' => $post['note'] ?? '', 'consents' => $consents, 'consent_version' => $post['consent_version'] ?? ''], $uid);
            if (($post['assign_me'] ?? '') === '1' || tpsCrmLimitedUser($user)) {
                $l = $crm->lead($r['lead_id']);
                if ($l['owner_id'] === null || (int)$l['owner_id'] === $uid || ($user['can'])('crm.manage')) $crm->assign($r['lead_id'], $uid, $uid);
            }
            return ['notice' => $r['created'] ? 'Lead creato.' : 'Il contatto esisteva già: richiesta aggiunta al suo lead.', 'query' => $back($r['lead_id'])];
        case 'p_crm_stage':
            $guard($leadId);
            $crm->setStage($leadId, (string)($post['stage'] ?? ''), $uid, (string)($post['reason'] ?? ''));
            return ['notice' => 'Fase aggiornata.', 'query' => $back($leadId)];
        case 'p_crm_note':
            $guard($leadId);
            $crm->addNote($leadId, (string)($post['text'] ?? ''), $uid, (string)($post['kind'] ?? 'note'));
            return ['notice' => 'Aggiunto alla cronologia.', 'query' => $back($leadId)];
        case 'p_crm_task':
            $guard($leadId);
            $l = $crm->lead($leadId);
            $crm->addTask($leadId, (string)($post['title'] ?? ''), (string)($post['due'] ?? ''), $l['owner_id'] === null ? $uid : (int)$l['owner_id'], $uid);
            return ['notice' => 'Compito aggiunto.', 'query' => $back($leadId)];
        case 'p_crm_task_done':
            $taskId = (int)($post['task'] ?? 0);
            $lid = $crm->taskLead($taskId);
            if ($lid === null) throw new InvalidArgumentException('compito non trovato');
            $guard($lid);
            $lid = $crm->completeTask($taskId, $uid);
            return ['notice' => 'Compito completato.', 'query' => ($post['back'] ?? '') === 'compiti' ? 'tab=compiti' : $back($lid)];
        case 'p_crm_assign':
            $guard($leadId);
            $owner = ($post['owner'] ?? '') === '' ? null : (int)$post['owner'];
            if ($owner !== null && $owner !== $uid && !isset(tpsCrmStaff($crm->pdo)[$owner])) throw new InvalidArgumentException('utente non valido');
            $crm->assign($leadId, $owner, $uid);
            return ['notice' => 'Assegnazione salvata.', 'query' => $back($leadId)];
        case 'p_crm_consent':
            $guard($leadId);
            $crm->setConsent($crm->contactIdOfLead($leadId), (string)($post['purpose'] ?? ''), ($post['granted'] ?? '') === '1', 'manual', (string)($post['version'] ?? ''), $uid);
            return ['notice' => 'Consenso registrato.', 'query' => $back($leadId)];
        case 'p_crm_erase':
            if (($post['confirm'] ?? '') !== 'yes') throw new InvalidArgumentException('conferma mancante');
            $l = $crm->lead($leadId);
            $crm->anonymizeContact((int)$l['contact']['id'], $uid, 'richiesta');
            $crm->logAccess($uid, 'erase', 'lead:' . $l['uuid'], 'richiesta dell\'interessato');
            return ['notice' => 'Dati del contatto cancellati.', 'query' => $back($leadId)];
        case 'p_crm_settings':
            $d = (int)($post['retention_days'] ?? 0);
            if ($d < 30 || $d > 3650) throw new InvalidArgumentException('periodo non valido (30–3650 giorni)');
            $crm->setSetting('retention_days', (string)$d);
            return ['notice' => 'Impostazioni salvate.', 'query' => 'tab=impostazioni'];
    }
    throw new InvalidArgumentException('azione sconosciuta');
}
