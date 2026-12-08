<?php
declare(strict_types=1);
// TPS Social & Ads — sezione "Social e Ads" della dashboard operativa: panoramica (canali, fasi, prerequisiti, CRM),
// collegamenti agli account (password + Authenticator), regole di spesa, registro.

function tpsSocE(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function tpsSocTime(?string $utc): string
{
    if (!$utc) return '—';
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Europe/Rome'))->format('d/m/Y H:i');
}

function tpsSocMoney(int $cents, string $cur = 'EUR'): string { return number_format($cents / 100, 2, ',', '.') . ' ' . ($cur === 'EUR' ? '€' : $cur); }

function tpsSocForm(array $user, string $action, string $inner, string $button, bool $reauth = false): string
{
    $auth = $reauth ? '<label>Password attuale <input type="password" name="current_password" autocomplete="current-password" required maxlength="256"></label>'
        . '<label>Codice Authenticator <input name="otp" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" required maxlength="6"></label>' : '';
    return '<form method="post" action="./" class="profile-forms"><input type="hidden" name="csrf" value="' . tpsSocE($user['csrf'] ?? '') . '"><input type="hidden" name="section" value="social">'
        . $inner . $auth . '<button name="action" value="' . tpsSocE($action) . '">' . tpsSocE($button) . '</button></form>';
}

function tpsSocTabs(string $tab, array $user): string
{
    $tabs = ['panoramica' => 'Panoramica'];
    if (($user['can'])('social.connect')) $tabs += ['connessioni' => 'Collegamenti', 'spesa' => 'Regole di spesa', 'registro' => 'Registro'];
    elseif (($user['can'])('ads.spend.approve')) $tabs += ['spesa' => 'Regole di spesa'];
    $out = '<nav class="panel" aria-label="Social e Ads" style="display:flex;gap:16px;flex-wrap:wrap">';
    foreach ($tabs as $id => $label) $out .= '<a href="?section=social&amp;tab=' . $id . '"' . ($tab === $id ? ' aria-current="page" style="font-weight:bold"' : '') . '>' . tpsSocE($label) . '</a>';
    return $out . '</nav>';
}

/** @param ?callable():array $crmStats servizio crm.stats del plugin TPS CRM, se acceso */
function tpsSocOpRender(TpsSocialStore $s, array $q, array $user, ?callable $crmStats): string
{
    $tab = (string)($q['tab'] ?? 'panoramica');
    $allowed = ['panoramica' => true, 'connessioni' => ($user['can'])('social.connect'), 'registro' => ($user['can'])('social.connect'), 'spesa' => ($user['can'])('social.connect') || ($user['can'])('ads.spend.approve')];
    if (empty($allowed[$tab])) $tab = 'panoramica';
    $body = match ($tab) {
        'connessioni' => tpsSocConnections($s, $user),
        'spesa' => tpsSocSpend($s, $user),
        'registro' => tpsSocAudit($s, $user),
        default => tpsSocOverview($s, $crmStats),
    };
    return '<section class="panel"><h2>Social e Ads · Trasys Radar</h2><p>Dal prodotto o dalla pagina al cliente: pubblicazione sui social, sponsorizzazioni con spesa approvata, lead nel CRM, risultati. '
        . 'Fase attuale: <strong>S0 + C1</strong> (collegamenti sicuri e CRM). Pubblicazione e sponsorizzazioni arrivano con le fasi S1–S4.</p></section>'
        . tpsSocTabs($tab, $user) . $body;
}

function tpsSocOverview(TpsSocialStore $s, ?callable $crmStats): string
{
    $rows = '';
    foreach ($s->channels() as $id => $c) {
        $state = $c['connected'] ? 'Collegato' . ($c['last_error'] !== '' ? ' · errore: ' . $c['last_error'] : ($c['checked_at'] ? '' : ' · da verificare alla fase ' . $c['phase'])) : 'Da collegare';
        $rows .= '<tr><td>' . tpsSocE($c['label']) . '</td><td>' . tpsSocE(TpsSocialChannels::ALL[$id]['does']) . '</td><td>' . tpsSocE($c['phase']) . '</td><td>' . ($c['connected'] ? '<strong>' . tpsSocE($state) . '</strong>' : tpsSocE($state)) . '</td></tr>';
    }
    $out = '<section class="panel"><h2>Canali</h2><div class="audit-scroll"><table><thead><tr><th>Canale</th><th>Cosa fa</th><th>Fase</th><th>Stato</th></tr></thead><tbody>' . $rows . '</tbody></table></div></section>';
    $crm = '<section class="panel"><h2>Lead</h2>';
    try { $st = $crmStats !== null ? $crmStats() : null; } catch (Throwable) { $st = null; }
    if (is_array($st)) {
        $crm .= '<dl class="health"><div><dt>Lead aperti</dt><dd>' . (int)$st['open'] . '</dd></div><div><dt>Nuovi in ' . (int)$st['days'] . ' giorni</dt><dd>' . (int)$st['new_last_days'] . '</dd></div>'
            . '<div><dt>Clienti in ' . (int)$st['days'] . ' giorni</dt><dd>' . (int)$st['customers_last_days'] . '</dd></div></dl>';
        $src = [];
        foreach ((array)$st['sources_last_days'] as $k => $n) $src[] = tpsSocE((class_exists('TpsCrm', false) ? (TpsCrm::SOURCES[$k] ?? $k) : $k) . ' ' . (int)$n);
        $crm .= '<p>Per fonte: ' . ($src ? implode(' · ', $src) : '—') . ' · <a href="?section=crm">Apri il CRM</a></p>';
    } else {
        $crm .= '<p>Il plugin <strong>TPS CRM</strong> è spento: i lead dei social non vengono raccolti. Attivalo dal pannello tecnico → Plugin.</p>';
    }
    $crm .= '</section>';
    $ph = '';
    foreach (TpsSocialChannels::PHASES as $id => $label) $ph .= '<li><strong>' . tpsSocE($id) . '</strong> — ' . tpsSocE($label) . (in_array($id, ['S0', 'C1'], true) ? ' <em>(in corso)</em>' : '') . '</li>';
    $pre = '';
    foreach (TpsSocialChannels::PREREQUISITES as $p) $pre .= '<li>' . tpsSocE($p) . '</li>';
    return $out . $crm . '<section class="panel"><h2>Fasi</h2><ol>' . $ph . '</ol></section><section class="panel"><h2>Da preparare fuori dal sito (hanno tempi di attesa)</h2><ul>' . $pre . '</ul></section>';
}

function tpsSocConnections(TpsSocialStore $s, array $user): string
{
    $out = '<section class="panel"><h2>Collegamenti</h2><p>Si incollano gli ID degli account e il token di un <strong>utente di sistema</strong> del Business Manager di Trasys (non scade come i token personali). '
        . 'Il token viene cifrato subito e non si rivede più: per cambiarlo si ricollega il canale. Serve password + codice Authenticator. '
        . 'La verifica con le API di ciascun canale arriva con la sua fase.</p></section>';
    foreach ($s->channels() as $id => $c) {
        $def = TpsSocialChannels::ALL[$id];
        $fields = '';
        foreach ($def['fields'] as $fid => $f) $fields .= '<label>' . tpsSocE($f['label']) . ' <input name="f_' . tpsSocE($fid) . '" maxlength="128" value="' . tpsSocE($c['fields'][$fid] ?? '') . '"><small>' . tpsSocE($f['hint']) . '</small></label>';
        $fields .= '<label>' . tpsSocE($def['token']) . ' <input type="password" name="token" autocomplete="off" required maxlength="4096"></label>';
        $out .= '<section class="panel"><h3>' . tpsSocE($c['label']) . ' <small>· fase ' . tpsSocE($c['phase']) . '</small></h3>'
            . '<p>' . ($c['connected'] ? 'Collegato il ' . tpsSocE(tpsSocTime($c['connected_at'])) . ' · token ' . tpsSocE($c['token_hint']) : 'Non collegato') . '</p>'
            . '<p><small>Permessi da concedere: ' . tpsSocE(implode(', ', $def['scopes'])) . ($def['notes'] !== '' ? '. ' . tpsSocE($def['notes']) : '') . '</small></p>'
            . tpsSocForm($user, 'p_soc_connect', '<input type="hidden" name="channel" value="' . tpsSocE($id) . '">' . $fields, $c['connected'] ? 'Ricollega' : 'Collega', true)
            . ($c['connected'] ? tpsSocForm($user, 'p_soc_disconnect', '<input type="hidden" name="channel" value="' . tpsSocE($id) . '">', 'Scollega', true) : '') . '</section>';
    }
    return $out;
}

function tpsSocSpend(TpsSocialStore $s, array $user): string
{
    $p = $s->policy();
    $out = '<section class="panel"><h2>Regole di spesa</h2><ul>'
        . '<li>Le campagne nascono <strong>in pausa</strong> su Meta e TikTok e partono solo dopo l\'approvazione della spesa con password e Authenticator.</li>'
        . '<li>Il profilo <strong>Marketing</strong> approva da solo fino a <strong>' . tpsSocE(tpsSocMoney($p['marketing_month_cents'])) . ' al mese</strong> e <strong>' . tpsSocE(tpsSocMoney($p['campaign_cents'])) . ' per campagna</strong>; oltre serve l\'Amministratore operativo.</li>'
        . '<li>Stop automatico per costo del lead: ' . ($p['cpl_stop_cents'] > 0 ? 'oltre <strong>' . tpsSocE(tpsSocMoney($p['cpl_stop_cents'])) . '</strong> per lead' : 'non impostato') . ' (attivo dalla fase S4).</li></ul></section>';
    if (($user['can'])('social.connect')) {
        $eur = static fn(int $c): string => number_format($c / 100, 2, '.', '');
        $out .= '<section class="panel"><h2>Modifica i tetti</h2>' . tpsSocForm($user, 'p_soc_policy',
            '<label>Tetto mensile del Marketing (€) <input type="number" name="month" min="0" step="0.01" required value="' . $eur($p['marketing_month_cents']) . '"></label>'
            . '<label>Tetto per campagna senza Amministratore (€) <input type="number" name="campaign" min="0" step="0.01" required value="' . $eur($p['campaign_cents']) . '"></label>'
            . '<label>Stop se il costo per lead supera (€, 0 = mai) <input type="number" name="cpl" min="0" step="0.01" required value="' . $eur($p['cpl_stop_cents']) . '"></label>', 'Salva i tetti', true) . '</section>';
    }
    return $out;
}

function tpsSocAudit(TpsSocialStore $s, array $user): string
{
    $rows = '';
    foreach ($s->auditLog(100) as $r) $rows .= '<tr><td>' . tpsSocE(tpsSocTime($r['at'])) . '</td><td>' . ($r['user_id'] === null ? 'sistema' : ((int)$r['user_id'] === (int)$user['id'] ? 'tu' : 'utente #' . (int)$r['user_id'])) . '</td><td>' . tpsSocE($r['action']) . '</td><td>' . tpsSocE($r['detail']) . '</td></tr>';
    if ($rows === '') $rows = '<tr><td colspan="4">Nessuna operazione registrata.</td></tr>';
    return '<section class="panel"><h2>Registro</h2><div class="audit-scroll"><table><thead><tr><th>Quando</th><th>Chi</th><th>Operazione</th><th>Dettaglio</th></tr></thead><tbody>' . $rows . '</tbody></table></div></section>';
}

/** @return array{notice:string, query?:string} */
function tpsSocOpAction(TpsSocialStore $s, string $act, array $post, array $user): array
{
    $uid = (int)$user['id'];
    switch ($act) {
        case 'p_soc_connect':
            $ch = (string)($post['channel'] ?? '');
            $def = TpsSocialChannels::ALL[$ch] ?? throw new InvalidArgumentException('canale sconosciuto');
            $fields = [];
            foreach (array_keys($def['fields']) as $fid) $fields[$fid] = (string)($post['f_' . $fid] ?? '');
            $s->connect($ch, $fields, (string)($post['token'] ?? ''), $uid);
            return ['notice' => $def['label'] . ': collegato. Il token è cifrato.', 'query' => 'tab=connessioni'];
        case 'p_soc_disconnect':
            $ch = (string)($post['channel'] ?? '');
            $s->disconnect($ch, $uid);
            return ['notice' => (TpsSocialChannels::ALL[$ch]['label'] ?? $ch) . ': scollegato, token eliminato.', 'query' => 'tab=connessioni'];
        case 'p_soc_policy':
            $c = static function (mixed $v): int {
                $v = str_replace(',', '.', trim((string)$v));
                if (!preg_match('/^[0-9]{1,9}(\.[0-9]{1,2})?$/D', $v)) throw new InvalidArgumentException('importo non valido');
                return (int)round((float)$v * 100);
            };
            $s->setPolicy($c($post['month'] ?? ''), $c($post['campaign'] ?? ''), $c($post['cpl'] ?? ''), $uid);
            return ['notice' => 'Regole di spesa salvate.', 'query' => 'tab=spesa'];
    }
    throw new InvalidArgumentException('azione sconosciuta');
}
