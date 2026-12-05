<?php
declare(strict_types=1);
// TPS Newsletter e Social — funzioni di supporto delle sezioni del pannello.

/**
 * Cartella dei dati della newsletter vista dal pannello. Regola TPS: <privato>/newsletter.sqlite; se il Core gira
 * nell'ambiente "production", il sito pubblico usa la cartella sorella "www" (layout uPakk: ~/upakk-private/www).
 */
function tpsNewsletterPanelDir(string $pluginDataDir): string
{
    $priv = dirname($pluginDataDir, 2);
    if (is_file($priv . '/newsletter.sqlite')) return $priv;
    if (basename($priv) === 'production' && is_dir(dirname($priv) . '/www')) return dirname($priv) . '/www';
    return $priv;
}

/**
 * Configurazione del sito (mittente, testi, pagine, invio automatico) letta dall'adattatore del Template in modalità
 * "solo configurazione": così pannello e cron usano esattamente gli stessi dati dell'API pubblica.
 * Adattatore: costante TPS_NEWSLETTER_SHIM (test) oppure <docroot>/api/newsletter.php. null = adattatore assente.
 */
function tpsNlSiteConfig(): ?array
{
    static $cache = false;
    if ($cache !== false) return $cache;
    $cache = null;
    $root = dirname(__DIR__, 4); // backend/plugins/<id>/src → docroot (repository: tps/plugins/<id>/src → radice)
    $shim = defined('TPS_NEWSLETTER_SHIM') ? (string)TPS_NEWSLETTER_SHIM : null;
    foreach ($shim !== null ? [$shim] : [$root . '/api/newsletter.php', $root . '/public/api/newsletter.php'] as $f) {
        if (!is_file($f)) continue;
        $env = defined('WEB_CORE_ENVIRONMENT') && WEB_CORE_ENVIRONMENT === 'staging' ? 'staging' : 'www';
        if (!defined('TPS_NEWSLETTER_CONFIG')) define('TPS_NEWSLETTER_CONFIG', $env);
        $cfg = (static fn(string $f) => include $f)($f);
        if (is_array($cfg)) { $cfg['auto']['docroot'] ??= dirname($f, 2); $cache = $cfg; }
        break;
    }
    return $cache;
}

function tpsNlPanel(TwcPluginApi $tps): TpsNewsletter
{
    static $nl = null;
    if ($nl instanceof TpsNewsletter) return $nl;
    $site = tpsNlSiteConfig();
    if ($site !== null) return $nl = new TpsNewsletter($site);
    $host = (string)preg_replace('/:\d+$/', '', strtolower((string)($_SERVER['HTTP_HOST'] ?? 'localhost')));
    return new TpsNewsletter([
        'dir' => tpsNewsletterPanelDir($tps->dataDir()),
        'base' => 'https://' . ($host !== '' ? $host : 'localhost'),
        'from' => 'panel@localhost', 'consent_version' => '-', 'langs' => ['it'], 'pages' => ['it' => '/'],
        'texts' => ['it' => ['subject' => '', 'hello' => '', 'body' => '', 'button' => '', 'ignore' => '', 'footer' => '', 'unsub' => '']],
    ], static fn() => false);
}

function tpsNlEsc(mixed $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function tpsNlForm(string $action, string $inner, string $button, bool $reauth): string
{
    $csrf = tpsNlEsc($_SESSION['csrf'] ?? '');
    $auth = $reauth ? '<label>Password attuale <input type="password" name="current_password" autocomplete="current-password" required></label>'
        . '<label>Codice Authenticator attuale <input type="text" name="otp" inputmode="numeric" autocomplete="one-time-code" required></label>' : '';
    return '<form method="post"><input type="hidden" name="csrf" value="' . $csrf . '">' . $inner . $auth
        . '<button name="action" value="' . tpsNlEsc($action) . '">' . tpsNlEsc($button) . '</button></form>';
}

/** Invio automatico dei nuovi contenuti (null se il Template non lo configura). */
function tpsNlAuto(TwcPluginApi $tps): ?TpsNewsletterAuto
{
    $site = tpsNlSiteConfig();
    if ($site === null || empty($site['auto']['prefixes'])) return null;
    return new TpsNewsletterAuto(tpsNlPanel($tps), $site['auto']);
}

/** Un giro automatico: nuovi contenuti + coda di invio. Usato dal cron orario e dal pulsante del pannello. */
function tpsNlTick(TwcPluginApi $tps, ?int $limit = null): array
{
    $nl = tpsNlPanel($tps);
    $auto = tpsNlAuto($tps);
    $a = $auto ? $auto->run() : ['seeded' => 0, 'new' => [], 'stopped' => [], 'skipped' => 'non configurato'];
    $q = $nl->processQueue($limit);
    $nl->setMeta('queue_last_run', $nl->now());
    return ['auto' => $a, 'queue' => $q];
}
