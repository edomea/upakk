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

function tpsNlPanel(TwcPluginApi $tps): TpsNewsletter
{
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
