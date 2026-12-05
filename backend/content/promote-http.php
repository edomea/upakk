<?php
declare(strict_types=1);
/**
 * TPS Core — pannello della migrazione Staging → Live (content-promote.php, content-promote-api.php).
 * Lo usano entrambi gli amministratori: l'Amministratore Tecnico nella sezione "Staging" del pannello tecnico,
 * l'Amministratore Operativo nella sezione "Pubblica su www" / "Da staging" del pannello operativo.
 * Sullo staging si scelgono i contenuti e si pubblicano su www con un clic (API firmata, nessuna conferma su www).
 * Il collegamento (indirizzo di www e chiave) lo imposta solo l'Amministratore Tecnico.
 */
require_once __DIR__ . '/content-core.php';
require_once __DIR__ . '/content-promote-api.php';

const TPS_PROMOTE_ACTIONS = ['promote_push', 'promote_link_save', 'promote_link_test', 'promote_link_remove'];
/** Azioni del solo Amministratore Tecnico (collegamento). */
const TPS_PROMOTE_LINK_ACTIONS = ['promote_link_save', 'promote_link_test', 'promote_link_remove'];

function promoteIsProduction(): bool { return defined('WEB_CORE_ENVIRONMENT') && WEB_CORE_ENVIRONMENT === 'production'; }
function promoteLabel(): string { return promoteIsProduction() ? 'Da staging' : 'Pubblica su www'; }
function promoteAuthor(string $username, int $id = 0): string
{
    $n = preg_replace('/[^A-Za-z0-9_.@-]/', '', $username) ?? '';
    return strlen($n) >= 2 ? substr($n, 0, 72) : 'utente-' . $id;
}

/** Client verso www dal collegamento salvato sullo staging. $transport: solo per le prove. */
function promoteClient(string $dir, ?Closure $transport = null): TpsPromoteClient
{
    $link = TpsPromoteLink::load($dir);
    if (!$link || empty($link['url'])) throw new RuntimeException('collegamento con www non impostato: l\'Amministratore Tecnico deve indicare l\'indirizzo di produzione e generare la chiave (Staging > Opzioni)');
    return new TpsPromoteClient((string)$link['url'], (string)$link['key'], $transport);
}

/** Se www rimandava a un altro indirizzo, il collegamento salva quello vero (la chiave resta). @return ?string nuovo indirizzo */
function promoteRemember(string $dir, TpsPromoteClient $client): ?string
{
    $link = TpsPromoteLink::load($dir);
    if (!$client->movedTo || !$link || $link['url'] === $client->movedTo) return null;
    TpsPromoteLink::save($dir, ['url' => $client->movedTo] + $link);
    return $client->movedTo;
}

/** Esegue un'azione e torna l'avviso da mostrare. $tech: Amministratore Tecnico (collegamento). */
function promoteAction(PDO $pdo, string $dir, string $author, string $act, bool $tech, ?Closure $transport = null): string
{
    try {
        if (in_array($act, TPS_PROMOTE_LINK_ACTIONS, true) && !$tech) return 'Solo l\'Amministratore Tecnico imposta il collegamento con www.';
        if ($act === 'promote_link_remove') { TpsPromoteLink::remove($dir); auditEvent($pdo, 'content_promote_link_remove', 'success'); return 'Collegamento tolto: ' . (promoteIsProduction() ? 'www non riceve più dallo staging.' : 'lo staging non pubblica più su www.'); }
        if (promoteIsProduction()) {
            if ($act !== 'promote_link_save') return 'Operazione non disponibile in produzione: si pubblica dallo staging.';
            $key = trim((string)($_POST['promote_key'] ?? ''));
            if (!TpsPromoteLink::valid($key)) return 'Chiave non valida: copia la chiave intera generata sullo staging (inizia con "tpsk1_").';
            TpsPromoteLink::save($dir, ['key' => $key, 'created_at' => gmdate('Y-m-d H:i:s')]);
            auditEvent($pdo, 'content_promote_link_save', 'success');
            return 'Collegamento attivo: lo staging può pubblicare su questo sito.';
        }
        if ($act === 'promote_link_save') {
            $url = TpsPromoteLink::normalizeUrl((string)($_POST['promote_url'] ?? ''));
            $old = TpsPromoteLink::load($dir);
            $new = ($_POST['promote_newkey'] ?? '') === '1' || !$old;
            $key = $new ? TpsPromoteLink::generate() : $old['key'];
            TpsPromoteLink::save($dir, ['url' => $url, 'key' => $key, 'created_at' => $new ? gmdate('Y-m-d H:i:s') : (string)$old['created_at']]
                + (!$new && isset($old['pairing']) ? ['pairing' => $old['pairing']] : []));
            auditEvent($pdo, 'content_promote_link_save', 'success');
            if ($new) { $_SESSION['promote_key_once'] = $key; return "Indirizzo di produzione: $url. Nuova chiave generata: copiala ora e incollala su www (pannello tecnico di www, Staging > Opzioni). Non verrà più mostrata."; }
            return "Indirizzo di produzione aggiornato: $url (chiave invariata).";
        }
        if ($act === 'promote_link_test') {
            $client = promoteClient($dir, $transport);
            $r = $client->call('ping');
            $moved = promoteRemember($dir, $client);
            return ($moved ? "Indirizzo di produzione corretto in $moved (quello scritto rimandava lì). " : '') . 'Collegamento riuscito: www risponde (' . (string)($r['site'] ?? '') . ', ' . (($r['environment'] ?? '') === 'production' ? 'produzione' : (string)($r['environment'] ?? '')) . ').';
        }
        if ($act !== 'promote_push') return 'Operazione non disponibile.';
        $p = contentPromotion($pdo, $dir);
        $keys = array_values(array_filter((array)($_POST['keys'] ?? []), 'is_string'));
        if (($_POST['all'] ?? '') === '1') $keys = array_column($p->candidates(), 'key');
        $client = promoteClient($dir, $transport);
        $r = $client->push($p, $keys, $author, ($_POST['force'] ?? '') === '1');
        promoteRemember($dir, $client);
        auditEvent($pdo, 'content_promote_push', 'success');
        $msg = 'Su www: ' . count((array)$r['applied']) . ' contenuti' . (!empty($r['media']) ? ', ' . (int)$r['media'] . ' file' : '') . '. '
            . (count((array)$r['applied']) ? (!empty($r['github']) ? 'Il sito si aggiorna entro pochi minuti.' : 'Le pagine sono già aggiornate.') : '');
        $conf = array_filter((array)$r['skipped'], fn($s) => ($s['state'] ?? '') === 'conflict');
        $block = array_filter((array)$r['skipped'], fn($s) => ($s['state'] ?? '') !== 'conflict');
        if ($conf) $msg .= ' Non sovrascritti perché modificati anche su www dopo la copia nello staging: ' . implode(', ', array_map(fn($s) => (string)$s['title'], $conf)) . ' (spunta "sovrascrivi" per pubblicarli comunque).';
        if ($block) $msg .= ' Non applicabili: ' . implode('; ', array_map(fn($s) => $s['title'] . ' (' . implode(', ', (array)$s['problems']) . ')', $block)) . '.';
        return trim($msg);
    } catch (TpsContentInvalid $e) {
        auditEvent($pdo, 'content_' . $act, 'failure');
        return 'Dati non validi, nessuna modifica: ' . implode('; ', array_slice($e->errors, 0, 4));
    } catch (Throwable $e) {
        error_log('TPS migrazione ' . $act . ': ' . get_class($e) . ' ' . $e->getMessage());
        auditEvent($pdo, 'content_' . $act, 'failure');
        return 'Operazione non riuscita: ' . mb_substr($e->getMessage(), 0, 300);
    }
}

/** HTML della sezione (pannello tecnico e operativo). $section: valore di ?section= per i moduli. $tech: Amministratore Tecnico. */
/** $view: "operations" (arrivi o Pubblica su www), "options" (collegamento con l'altro ambiente, in Staging > Opzioni) o "all". */
function promoteSectionHtml(PDO $pdo, string $dir, string $section, bool $tech = false, string $view = 'all'): string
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
    try { $link = TpsPromoteLink::load($dir); } catch (Throwable $e) { $link = null; $out .= '<p role="alert">Collegamento non leggibile: ' . $h(mb_substr($e->getMessage(), 0, 160)) . '</p>'; }

    if (promoteIsProduction()) {
        // ---------------------------------------------------------------- produzione: riceve dallo staging
        if ($view === 'options') {
            if (!$tech) return $out;
            $out .= '<section class="panel promote"><h2>Collegamento con lo staging</h2><p><strong>Collegamento:</strong> ' . ($link ? 'attivo dal ' . $h($time($link['created_at'] ?? null)) . (($link['paired'] ?? '') === 'install' ? ' (attivato dalla prima installazione)' : '') : 'non attivo') . '.</p>';
        } else {
            $out .= '<section class="panel promote"><h2>Da staging</h2><p>I contenuti arrivano dallo staging quando lì si preme "Pubblica su www": non serve nessuna conferma qui. '
                . 'Un contenuto modificato anche su www dopo l\'ultima copia nello staging non viene sovrascritto, salvo scelta esplicita sullo staging.</p>';
            $out .= '<p><strong>Collegamento:</strong> ' . ($link ? 'attivo dal ' . $h($time($link['created_at'] ?? null)) : 'non attivo' . ($tech ? ': chiave in <a href="./?section=staging&amp;tab=opzioni">Staging &gt; Opzioni</a>' : '')) . '.</p>';
        }
        if ($tech && $view !== 'operations') {
            $out .= '<form method="post" action="./" class="profile-forms promote-link">' . $csrf
                . '<label>Chiave generata sullo staging<input name="promote_key" autocomplete="off" spellcheck="false" required maxlength="60" pattern="tpsk1_[A-Za-z0-9_\\-]{43}" placeholder="tpsk1_…"></label>'
                . '<p class="promote-buttons"><button type="submit" name="action" value="promote_link_save">' . ($link ? 'Sostituisci la chiave' : 'Attiva il collegamento') . '</button>'
                . ($link ? ' <button type="submit" name="action" value="promote_link_remove" formnovalidate>Togli il collegamento</button>' : '') . '</p></form>';
        }
        if ($view === 'options') return $out . '</section>';
        $log = TpsPromoteReceiver::readLog($dir);
        if ($log) {
            $out .= '<h3>Ultimi arrivi dallo staging</h3><ul class="promote-log">';
            foreach (array_slice($log, 0, 10) as $l) $out .= '<li>' . $h($time($l['at'] ?? null)) . ' · ' . $h($l['by'] ?? '') . ' · ' . (int)($l['applied'] ?? 0) . ' contenuti'
                . (!empty($l['skipped']) ? ', ' . (int)$l['skipped'] . ' non scritti' : '') . (!empty($l['titles']) ? '<br><small>' . $h(implode(', ', array_slice((array)$l['titles'], 0, 8))) . '</small>' : '') . '</li>';
            $out .= '</ul>';
        } else $out .= '<p class="promote-empty">Ancora nessun contenuto arrivato dallo staging.</p>';
        return $out . '</section>';
    }

    // -------------------------------------------------------------------- staging: collegamento e pubblicazione
    if ($tech && $view !== 'operations') {
        $key = $_SESSION['promote_key_once'] ?? null;
        unset($_SESSION['promote_key_once']);
        $out .= '<section class="panel promote"><h2>Collegamento con la produzione</h2>';
        if (is_string($key)) $out .= '<div class="promote-key"><p><strong>Chiave da incollare su www</strong> (pannello tecnico di www, Staging &gt; Opzioni). Copiala adesso: non verrà più mostrata.</p><code>' . $h($key) . '</code></div>';
        $out .= '<form method="post" action="./" class="profile-forms promote-link">' . $csrf
            . '<label>Indirizzo del sito di produzione<input name="promote_url" type="url" required maxlength="200" value="' . $h($link['url'] ?? '') . '" placeholder="https://www.miosito.it"></label>'
            . ($link ? '<label class="promote-check"><input type="checkbox" name="promote_newkey" value="1"> Genera una nuova chiave (quella attuale smette di funzionare)</label>' : '')
            . '<p class="promote-buttons"><button type="submit" name="action" value="promote_link_save">' . ($link ? 'Salva' : 'Salva e genera la chiave') . '</button>'
            . ($link ? ' <button type="submit" name="action" value="promote_link_test" formnovalidate>Prova il collegamento</button> <button type="submit" name="action" value="promote_link_remove" formnovalidate>Togli il collegamento</button>' : '')
            . '</p></form>' . ($link ? '<p><small>Chiave generata il ' . $h($time($link['created_at'] ?? null)) . '.'
                . (($link['pairing'] ?? '') === 'pending' ? ' Chiave della prima installazione: www la riceve da sola a installazione finita (vedi "Pubblicazione in produzione" in Staging &gt; Operazioni), non serve incollarla.' : '') . '</small></p>' : '') . '</section>';
    }
    if ($view === 'options') return $out;
    $out .= '<section class="panel promote"><h2>Pubblica su www</h2><p>Qui trovi solo i contenuti creati, modificati o eliminati sullo staging e non ancora portati su www (anche una sola traduzione). '
        . 'Quelli copiati da www e mai toccati non compaiono. Scegli e pubblica: www riceve subito, senza conferme. Lo staging non scrive mai nel database di produzione.</p>';
    if ($link && ($link['pairing'] ?? '') === 'pending') $out .= '<p role="alert">Collegamento con www in attesa della prima installazione: si attiva da solo quando finisce.</p>';
    elseif (!$link || empty($link['url'])) $out .= '<p role="alert">Collegamento con www non impostato: ' . ($tech ? 'indica l\'indirizzo di produzione e genera la chiave in <a href="./?section=staging&amp;tab=opzioni">Staging &gt; Opzioni</a>.' : 'chiedi all\'Amministratore Tecnico di attivarlo.') . '</p>';
    try { $p = contentPromotion($pdo, $dir); $cands = $p->candidates(); $last = $p->lastPromotion(); }
    catch (Throwable $e) { return $out . '<p role="alert">Elenco non disponibile: ' . $h(mb_substr($e->getMessage(), 0, 200)) . '</p></section>'; }
    if ($last) $out .= '<p><small>Ultima pubblicazione su www: ' . $h($time($last['applied_at'] ?? null)) . ' da ' . $h($last['applied_by'] ?? '') . ' (' . (int)($last['count'] ?? 0) . ' contenuti).</small></p>';
    if (!$cands) return $out . '<p class="promote-empty">Nessun contenuto da pubblicare: lo staging è allineato a www.</p></section>';
    $out .= '<form method="post" action="./">' . $csrf . '<div class="audit-scroll"><table class="promote-table"><thead><tr><th scope="col">Scegli</th><th scope="col">Contenuto</th><th scope="col">Cosa porta</th><th scope="col">Ultima modifica</th></tr></thead><tbody>';
    foreach ($cands as $c) {
        $parts = $c['delete'] ? ['eliminazione'] : array_map(fn($x) => $x['lang'] === '' ? 'testo e dati' : 'traduzione ' . strtoupper($x['lang']), $c['parts']);
        $lastP = array_reduce($c['parts'], fn($a, $x) => $a === null || $x['updated_at'] > $a['updated_at'] ? $x : $a);
        $id = 'pk-' . substr(hash('sha256', $c['key']), 0, 12);
        $out .= '<tr><td><input type="checkbox" id="' . $id . '" name="keys[]" value="' . $h($c['key']) . '"></td>'
            . '<td><label for="' . $id . '"><strong>' . $h($c['title']) . '</strong></label><br><small>' . $h($type($c['type'])) . ' · ' . $h($c['slug']) . ($c['status'] === 'draft' ? ' · bozza' : '') . '</small></td>'
            . '<td>' . ($c['new'] ? '<span class="promote-tag promote-new">Nuovo</span> ' : '') . ($c['delete'] ? '<span class="promote-tag promote-blocked">Elimina</span> ' : '') . $h(implode(', ', $parts)) . '</td>'
            . '<td>' . $h($time($lastP['updated_at'])) . '<br><small>' . $h($lastP['updated_by']) . '</small></td></tr>';
    }
    return $out . '</tbody></table></div><input type="hidden" name="action" value="promote_push">'
        . '<label class="promote-check"><input type="checkbox" name="force" value="1"> Sovrascrivi anche i contenuti modificati su www dopo l\'ultima copia nello staging</label>'
        . '<p class="promote-buttons"><button type="submit" name="all" value="0">Pubblica su www i contenuti scelti</button> '
        . '<button type="submit" name="all" value="1">Pubblica tutti su www (' . count($cands) . ')</button></p></form></section>';
}
