<?php
declare(strict_types=1);
/**
 * TPS Core — pagina dell'editor (Decap CMS) e sua API, dentro il pannello operativo.
 * Chiamate da operational-auth.php dopo il controllo della sessione (utente operativo, TOTP al login, scadenza per
 * inattività): sezioni Post, Pagine, Media → pagina dell'editor; ./?editor_api=1 → API JSON (POST, token CSRF in header).
 */
require_once __DIR__ . '/content-core.php';
require_once __DIR__ . '/content-media.php';
require_once __DIR__ . '/content-editor.php';
require_once __DIR__ . '/content-preview.php';

/** Foto del manifesto del sito (scritte in pubblicazione da scripts/editor-photos.mjs). */
function contentManifestPhotos(): array
{
    $f = contentSchemaDir() . '/photos.json';
    $p = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    return is_array($p['photos'] ?? null) ? array_values($p['photos']) : [];
}

function contentEditorFor(PDO $pdo, string $dir, array $a): TpsContentEditor
{
    $store = contentStore($pdo);
    $user = ['id' => (int)$a['id'], 'username' => (string)$a['username'], 'can' => static fn(string $p): bool => roleAllows((string)$a['role_id'], $p)];
    $pages = contentPagesOrNull($store);
    // cambio di indirizzo con 301: tipi scritti dal Core (.htaccess del Core) e tipi i cui 301 li scrive la build del sito
    TpsContentStore::$renameTypes = array_values(array_unique([...($pages?->types() ?? []), ...(contentConfig()['build_redirects'] ?? [])]));
    return new TpsContentEditor($store, contentConfig(), new TpsContentMedia($store, contentMediaDir()), $user, $dir, contentManifestPhotos(), null, $pages, contentPreviewFor($store));
}

/** Anteprima vera (TpsPreview): indice delle pagine pubblicate (scripts/editor-pages.mjs) e foto del sito e caricate. */
function contentPreviewFor(TpsContentStore $store): ?TpsPreview
{
    // banco di prova del browser (tests/e2e/editor.mjs): sito finto fuori dal repository
    $root = defined('TPS_CONTENT_TEST') && getenv('TPS_E2E_SITE') ? (string)getenv('TPS_E2E_SITE') : contentSiteRoot();
    $f = $root !== contentSiteRoot() ? $root . '/pages-index.json' : contentSchemaDir() . '/pages-index.json';
    $idx = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
    if (!is_array($idx['pages'] ?? null)) return null;
    $photos = [];
    foreach (contentManifestPhotos() as $p) if (is_array($p) && is_string($p['id'] ?? null)) $photos[$p['id']] = ['src' => (string)($p['src'] ?? ''), 'alt' => (string)($p['alt'] ?? '')];
    try { foreach ($store->listMedia() as $m) if ($m['kind'] === 'image') $photos[$m['id']] = ['src' => $m['src'], 'alt' => $m['alt']]; } catch (Throwable) {}
    return new TpsPreview($root, $idx['pages'], $photos, contentConfig()['languages']['source']);
}

/** Mostra un'anteprima dell'utente dentro l'editor (stessa origine, mai indicizzata, mai in cache). */
function contentEditorPreviewPage(string $dir, array $a, string $name): never
{
    $html = TpsContentEditor::previewFile($dir, (int)$a['id'], $name);
    foreach (['Content-Security-Policy', 'X-Frame-Options'] as $hd) header_remove($hd);
    header('Cache-Control: no-store, private');
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Frame-Options: SAMEORIGIN');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: https:; media-src 'self' blob: https:; font-src 'self' data:; frame-src https:; connect-src 'self'; form-action 'none'; base-uri 'none'; frame-ancestors 'self'");
    if ($html === null) { http_response_code(404); header('Content-Type: text/plain; charset=UTF-8'); exit('Anteprima scaduta: modifica un campo per aggiornarla.'); }
    header('Content-Type: text/html; charset=UTF-8');
    echo $html;
    exit;
}

/**
 * Foto appena caricata: il plugin delle varianti (capacità images.variants, servizio images.optimize) le crea subito,
 * così la pagina pubblicata subito dopo le ha già. Senza plugin non succede nulla; un errore non blocca il caricamento.
 */
function contentImageUploaded(PDO $pdo, string $dir, array $out): void
{
    $src = (string)($out['media']['url'] ?? '');
    if (!preg_match('~^/media/[a-z0-9][a-z0-9/_.-]{1,180}\.(jpe?g|png|webp)$~D', $src) || str_contains($src, '..')) return;
    TpsImageVariants::configure($dir);
    if (!TpsImageVariants::active() || !function_exists('twcOperationalRuntime')) return;
    $file = contentMediaDir() . substr($src, strlen('/media'));
    if (is_file($file)) TpsImageVariants::notify(twcOperationalRuntime($pdo, $dir), $file);
}

function contentJson(int $code, array $body): never
{
    header_remove('Content-Security-Policy');
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
    http_response_code($code);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, private');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function contentEditorApi(PDO $pdo, string $dir, array $a): never
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') contentJson(405, ['error' => 'solo POST']);
    $csrf = $_SERVER['HTTP_X_TPS_CSRF'] ?? null;
    if (!is_string($csrf) || !is_string($_SESSION['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $csrf)) contentJson(403, ['error' => 'sessione scaduta o richiesta non valida: ricarica la pagina']);
    $isUpload = str_starts_with((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data');
    if ($isUpload) $req = ['op' => 'upload'] + array_intersect_key($_POST, array_flip(['id', 'alt', 'author', 'license', 'rights']));
    else {
        $raw = (string)file_get_contents('php://input', false, null, 0, 4 * 1024 * 1024 + 1);
        if (strlen($raw) > 4 * 1024 * 1024) contentJson(413, ['error' => 'richiesta troppo grande']);
        $req = json_decode($raw, true, 64);
        if (!is_array($req) || ($req['op'] ?? '') === 'upload') contentJson(400, ['error' => 'richiesta non valida']);
    }
    $op = (string)($req['op'] ?? '');
    try {
        $out = contentEditorFor($pdo, $dir, $a)->handle($req, $isUpload ? $_FILES : []);
        if (in_array($op, ['save', 'upload', 'media_delete', 'delete'], true)) auditEvent($pdo, 'content_' . $op, 'success');
        if ($op === 'upload') contentImageUploaded($pdo, $dir, $out);
        contentJson(200, $out);
    } catch (TpsContentInvalid $e) {
        if (in_array($op, ['save', 'upload'], true)) auditEvent($pdo, 'content_' . $op, 'failure');
        contentJson(422, ['error' => 'Dati non validi: ' . implode('; ', array_slice($e->errors, 0, 6)), 'errors' => array_slice($e->errors, 0, 30)]);
    } catch (TpsContentDenied $e) {
        auditEvent($pdo, 'content_' . ($op ?: 'api'), 'failure');
        contentJson(403, ['error' => $e->getMessage()]);
    } catch (TpsContentNotFound $e) {
        contentJson(404, ['error' => $e->getMessage()]);
    } catch (InvalidArgumentException | RuntimeException $e) {
        error_log('TPS editor ' . $op . ': ' . get_class($e) . ' ' . $e->getMessage());
        contentJson(400, ['error' => mb_substr($e->getMessage(), 0, 300)]);
    } catch (Throwable $e) {
        error_log('TPS editor ' . $op . ': ' . get_class($e) . ' ' . $e->getMessage());
        contentJson(500, ['error' => 'errore interno dell\'editor (' . get_class($e) . ')']);
    }
}

/** CSP della pagina dell'editor: Decap CMS ha bisogno di stili in linea (emotion) e di immagini blob/data per le anteprime. */
const TPS_EDITOR_CSP = "default-src 'none'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: https://i.ytimg.com; media-src 'self' blob:; font-src 'self' data:; connect-src 'self'; frame-src 'self' blob: about: https://www.youtube-nocookie.com https://player.vimeo.com; child-src 'self' blob:; worker-src 'self' blob:; base-uri 'none'; form-action 'self'; frame-ancestors 'none'";

function contentEditorPage(PDO $pdo, string $dir, array $a, string $section): never
{
    $ed = contentEditorFor($pdo, $dir, $a);
    if (!$ed->canUse()) { http_response_code(403); exit('Sezione non autorizzata.'); }
    $types = array_column($ed->config()['collections'], 'name');
    $start = $section === 'media' ? '#/media' : ($section === 'pages' ? (in_array('pages', $types, true) ? '#/collections/pages' : '#/') : '#/collections/' . (array_values(array_diff($types, ['pages']))[0] ?? ''));
    header_remove('Content-Security-Policy');
    header('Content-Security-Policy: ' . TPS_EDITOR_CSP);
    $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $site = function_exists('webCoreProjectName') ? webCoreProjectName() : 'TPS';
    $v = is_file(dirname(__DIR__) . '/editor/vendor/VERSION') ? trim((string)file_get_contents(dirname(__DIR__) . '/editor/vendor/VERSION')) : '0';
    $own = substr(hash('sha256', (string)@filemtime(dirname(__DIR__) . '/editor/tps-editor.js') . (string)@filemtime(dirname(__DIR__) . '/editor/tps-editor.css')), 0, 10);
    echo '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">'
        . '<title>Editor · ' . $h($site) . '</title><link rel="stylesheet" href="./editor/tps-editor.css?v=' . $own . '">'
        . '<script src="./editor/tps-editor-boot.js?v=' . $own . '"></script><script src="./editor/vendor/decap-cms.js?v=' . $h($v) . '"></script>'
        . '<script src="./editor/tps-editor.js?v=' . $own . '" data-csrf="' . $h((string)$_SESSION['csrf']) . '" data-api="./?editor_api=1" data-start="' . $h($start) . '"></script>'
        . '</head><body><a class="tps-editor-home" href="./?section=home">← Pannello</a><noscript>L\'editor richiede JavaScript.</noscript></body></html>';
    exit;
}
