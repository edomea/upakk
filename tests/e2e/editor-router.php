<?php
declare(strict_types=1);
// Banco di prova dell'editor del Core (CI): stessa pagina, stessa CSP e stessa API del pannello, senza login.
//   TPS_E2E_DIR=/tmp/x php -S 127.0.0.1:8099 -t . tests/e2e/editor-router.php
// Utente amministratore operativo; ?role=editor per i permessi dell'Editor. Database SQLite in $TPS_E2E_DIR/db.sqlite.
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path !== '/backend/' && $path !== '/backend/index.php') return false;
$dir = getenv('TPS_E2E_DIR') ?: sys_get_temp_dir() . '/tps-e2e';
session_save_path($dir);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(16));
define('TPS_CONTENT_TEST', true);
require dirname(__DIR__, 2) . '/backend/content/editor-http.php';
function roleAllows(string $r, string $p): bool { return in_array($p, $r === 'editor' ? ['posts.draft', 'media.upload'] : ['posts.manage', 'posts.publish', 'pages.manage', 'media.manage'], true); }
function auditEvent(...$a): void {}
function webCoreProjectName(): string { return 'Prova editor'; }
$pdo = new PDO('sqlite:' . $dir . '/db.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$a = ['id' => 1, 'username' => 'e2e', 'role_id' => $_SESSION['role'] = ($_GET['role'] ?? $_SESSION['role'] ?? 'admin')];
if (isset($_GET['editor_api'])) contentEditorApi($pdo, $dir . '/private', $a);
if (isset($_GET['editor_preview'])) contentEditorPreviewPage($dir . '/private', $a, (string)$_GET['editor_preview']);
contentEditorPage($pdo, $dir . '/private', $a, $_GET['section'] ?? 'posts');
