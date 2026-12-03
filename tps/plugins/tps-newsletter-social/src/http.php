<?php
declare(strict_types=1);
/**
 * TPS Newsletter e Social — API pubblica della newsletter (contratto usato dal modulo del tema TPS, NewsletterForm.astro).
 *
 * POST action=subscribe    email, consent=1, lang, source, website (trappola), cf-turnstile-response
 * GET  action=confirm&t=   -> redirect alla pagina newsletter con ?stato=confermata|scaduto
 * GET|POST action=unsubscribe&t= (POST = one-click RFC 8058) -> ?stato=cancellata
 * POST action=send         (header X-Newsletter-Token) JSON {subject, html, text?, offset?, test?, test_to?, test_lang?}
 * GET  action=health|stats (header X-Newsletter-Token)
 * GET  action=antispam     -> {site_key} se il servizio antispam è attivo, altrimenti null
 *
 * Funzione pura: riceve la richiesta e restituisce la risposta, così è verificabile dai test senza server web.
 */

if (!class_exists('TpsNewsletter', false)) require_once __DIR__ . '/Newsletter.php';

/**
 * @param array{method:string,get:array,post:array,token:?string,body:string,ip:string} $req
 * @param array{site_key?:callable():?string, verify?:callable(string,string):bool} $antispam
 * @return array{code:int,json?:array,location?:string,cache?:string}
 */
function tpsNewsletterHandle(TpsNewsletter $nl, array $req, array $antispam = []): array
{
    $action = $req['post']['action'] ?? $req['get']['action'] ?? '';
    $method = $req['method'];
    try {
        if ($action === 'antispam') {
            return ['code' => 200, 'json' => ['site_key' => isset($antispam['site_key']) ? ($antispam['site_key'])() : null], 'cache' => 'public, max-age=300'];
        }
        if ($action === 'subscribe' && $method === 'POST') {
            $nl->db();
            if (!empty($req['post']['website'])) return ['code' => 200, 'json' => ['state' => 'inviata']];
            if (isset($antispam['verify']) && !($antispam['verify'])((string)($req['post']['cf-turnstile-response'] ?? ''), $req['ip'])) return ['code' => 422, 'json' => ['state' => 'antispam']];
            [$code, $state] = $nl->subscribe($req['post'], $req['ip']);
            return ['code' => $code, 'json' => ['state' => $state]];
        }
        if ($action === 'confirm') {
            [$lang, $state] = $nl->confirm((string)($req['get']['t'] ?? ''));
            return ['code' => 303, 'location' => $nl->pageUrl($lang, $state)];
        }
        if ($action === 'unsubscribe') {
            $lang = $nl->unsubscribe((string)($req['post']['t'] ?? $req['get']['t'] ?? ''));
            if ($method === 'POST') return ['code' => 200, 'json' => ['state' => 'cancellata']];
            return ['code' => 303, 'location' => $nl->pageUrl($lang, 'cancellata')];
        }
        if ($action === 'health' || $action === 'stats') {
            if (!$nl->authorized($req['token'])) return ['code' => 403, 'json' => ['error' => 'non autorizzato']];
            return ['code' => 200, 'json' => ['ok' => true, 'env' => $nl->cfg['env'], 'php' => PHP_VERSION, 'sqlite' => true, 'mail' => function_exists('mail'), 'plugin' => 'tps-newsletter-social'] + $nl->stats()];
        }
        if ($action === 'send' && $method === 'POST') {
            if (!$nl->authorized($req['token'])) return ['code' => 403, 'json' => ['error' => 'non autorizzato']];
            $in = json_decode($req['body'], true);
            if (!is_array($in)) return ['code' => 422, 'json' => ['error' => 'JSON non valido']];
            $r = $nl->send($in);
            return ['code' => $r['code'], 'json' => $r['body']];
        }
    } catch (Throwable $e) {
        error_log('newsletter: ' . get_class($e) . ' ' . mb_substr($e->getMessage(), 0, 120));
        return ['code' => 500, 'json' => ['state' => 'errore']];
    }
    return ['code' => 400, 'json' => ['state' => 'errore']];
}

/** Invia la risposta al client (usata dall'adattatore pubblico del Template). */
function tpsNewsletterEmit(array $r): never
{
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: ' . ($r['cache'] ?? 'no-store'));
    http_response_code($r['code']);
    if (isset($r['location'])) { header('Location: ' . $r['location'], true, 303); exit; }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($r['json'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
