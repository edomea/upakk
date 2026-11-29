<?php
declare(strict_types=1);
// Lead Hunter: configurazione curata, radar, filtri, link UTM, permessi e rendering della sezione.
require __DIR__ . '/../backend/rbac-core.php';
require __DIR__ . '/../backend/plugin-manager.php';
require __DIR__ . '/../backend/leadhunter/src/leadhunter-core.php';
function check(bool $v, string $why): void { if (!$v) throw new RuntimeException($why); }
$module = __DIR__ . '/../backend/leadhunter';

// Manifest compatibile con l'API plugin del Core.
$manifest = twcPluginManifest(json_decode(file_get_contents($module . '/manifest.json'), true, 20, JSON_THROW_ON_ERROR));
check($manifest['id'] === 'upakk-lead-hunter' && is_file($module . '/' . $manifest['entrypoint']), 'manifest');
check(trim(file_get_contents($module . '/.htaccess')) === 'Require all denied', 'cartella modulo non protetta');

// Configurazione reale del repository.
$config = lhConfig($module);
check(array_keys($config['markets']) === ['PL', 'IT'], 'mercati: Polonia e Italia');
check(count(array_filter($config['communities'], fn($c) => $c['country'] === 'IT')) > 0 && count(array_filter($config['communities'], fn($c) => $c['country'] === 'PL')) > 0, 'community per entrambi i mercati');
check(count($config['topics']) >= 10 && count($config['communities']) > 0, 'temi o community vuoti');
foreach ($config['communities'] as $c) {
    // Solo gruppi, pagine ed enti: niente campi che descrivono persone.
    check(!array_intersect(array_keys($c), ['email', 'phone', 'person', 'members', 'profile']), 'campi personali in community');
    if ($c['kind'] === 'ricerca') check($c['url'] === null && $c['size'] === null, 'una ricerca non può avere url o iscritti');
}
$catalog = json_decode(file_get_contents(__DIR__ . '/../backend/commerce/catalog.json'), true, 32, JSON_THROW_ON_ERROR);
$packIds = array_column($catalog['packs'], 'id');
foreach ($config['topics'] as $t) foreach ($t['packs'] as $p) check(in_array($p, $packIds, true), "pacco inesistente in topics: $p");

// Community non valide rifiutate.
$seen = [];
foreach ([
    ['id' => 'Bad Id'],
    ['id' => 'x-1', 'name' => 'X', 'kind' => 'gruppo', 'platform' => 'facebook_group', 'country' => 'PL', 'audience' => 'italiani_estero', 'promo_policy' => 'consentita', 'status' => 'attiva', 'url' => 'http://example.com/'],
    ['id' => 'x-2', 'name' => 'X', 'kind' => 'gruppo', 'platform' => 'facebook_group', 'country' => 'FR', 'audience' => 'italiani_estero', 'promo_policy' => 'consentita', 'status' => 'attiva', 'url' => 'https://example.com/'],
    ['id' => 'x-3', 'name' => 'X', 'kind' => 'gruppo', 'platform' => 'facebook_group', 'country' => 'PL', 'audience' => 'italiani_estero', 'promo_policy' => 'consentita', 'status' => 'attiva', 'url' => null],
] as $i => $bad) {
    try { lhValidateCommunity($bad, $config['markets'], $seen); throw new LogicException("community $i accettata"); }
    catch (RuntimeException|InvalidArgumentException) {}
}

// Logica del radar su dati di prova stabili (quattro mercati storici), indipendenti dai mercati attivi.
$realModule = $module;
$module = sys_get_temp_dir() . '/lh-module-' . bin2hex(random_bytes(4));
mkdir($module);
foreach (['markets.json', 'communities.json', 'topics.json', 'manual-signals.json'] as $f) copy(__DIR__ . '/fixtures/leadhunter-module/' . $f, $module . '/' . $f);

// Nessuna rilevazione: radar vuoto, nessun errore.
$empty = sys_get_temp_dir() . '/lh-empty-' . bin2hex(random_bytes(4));
mkdir($empty);
$d = lhDashboardData($module, $empty, [], 'https://upakk.com');
check($d['errors'] === [] && $d['snapshot'] === null && $d['radar']['BE']['topics'] === [], 'stato vuoto');

// Rilevazione di prova.
$priv = sys_get_temp_dir() . '/lh-' . bin2hex(random_bytes(4));
mkdir($priv);
copy(__DIR__ . '/fixtures/leadhunter-radar.json', $priv . '/radar.json');
file_put_contents($priv . '/results.json', json_encode(['schema' => 'upakk.leadhunter.results/1', 'period' => '2026-11', 'communities' => ['ass-comites-bruxelles' => ['visits' => 12, 'orders' => 1], 'Bad Id' => ['visits' => 5]]]));
$d = lhDashboardData($module, $priv, ['country' => 'BE', 'platform' => 'evil', 'utm' => 'domenica-calabrese'], 'https://upakk.com');
check($d['errors'] === [], 'errori: ' . implode('; ', $d['errors']));
$be = $d['radar']['BE'];
check($be['topics'][0]['topic'] === 'nduja' && $be['topics'][0]['trend'] === 'sale', 'BE: nduja in testa');
check(abs($be['topics'][0]['momentum'] - 0.5) < 0.001, 'BE: momentum 50% (wikipedia fr + youtube BE)');
check(str_starts_with((string)$be['headline'], "Sale 'Nduja (+50%)"), 'headline BE');
check($d['radar']['LU']['topics'][0]['topic'] === 'nduja', 'il francese vale anche per LU');
check($d['radar']['PL']['topics'][0]['topic'] === 'pasta-fatta-in-casa', 'PL');
$es = array_column($d['radar']['ES']['topics'], null, 'topic');
check($es['aperitivo']['trend'] === 'scende', 'ES aperitivo scende');
check($es['caciocavallo']['trend'] === 'stabile', 'numeri piccoli non fanno tendenza (pavimento)');
check(count($d['radar']['ES']['mentions']) === 2, 'menzioni ES');
check($d['filters']['country'] === 'BE' && $d['filters']['platform'] === '' && $d['filters']['utm'] === 'domenica-calabrese', 'filtri');
check($d['communities'] !== [] && !array_filter($d['communities'], fn($c) => $c['country'] !== 'BE'), 'filtro paese');
check(isset($d['results']['ass-comites-bruxelles']) && !isset($d['results']['Bad Id']), 'esiti');
file_put_contents($priv . '/results.json', json_encode(['schema' => 'upakk.leadhunter.results/1', 'period' => 'x', 'communities' => ['c-1' => ['visits' => 3]]]));
check(lhLoadResults($priv)['c-1']['orders'] === null, 'ordini assenti restano null');
file_put_contents($priv . '/results.json', json_encode(['schema' => 'upakk.leadhunter.results/1', 'period' => '2026-11', 'communities' => ['ass-comites-bruxelles' => ['visits' => 12, 'orders' => 1]]]));
check(lhFilters(['utm' => 'Bad UTM!', 'country' => 'XX'], $config)['utm'] === '', 'utm non valido');
check(lhUtmLink('https://upakk.com', 'facebook_group', 'domenica-calabrese', 'fb-1') === 'https://upakk.com/?utm_source=facebook&utm_medium=community&utm_campaign=domenica-calabrese&utm_term=fb-1&utm_content=fb-1', 'link utm');

// Rilevazione corrotta: messaggio, non pagina bianca.
file_put_contents($priv . '/radar.json', '{"schema":"altro"}');
$bad = lhDashboardData($module, $priv, [], 'https://upakk.com');
check($bad['errors'] !== [] && $bad['snapshot'] === null && $bad['config'] !== null, 'rilevazione corrotta');
copy(__DIR__ . '/fixtures/leadhunter-radar.json', $priv . '/radar.json');

// Permessi: chi vede la sezione.
check(backendSectionPermission('leads') === 'leads.view', 'permesso sezione');
foreach (['technical_admin', 'operational_admin', 'marketing'] as $r) check(roleAllows($r, 'leads.view'), "$r deve vedere Lead Hunter");
foreach (['cashier', 'editor', 'warehouse_worker', 'customer_support'] as $r) check(!roleAllows($r, 'leads.view'), "$r non deve vedere Lead Hunter");

// Rendering nella dashboard.
require __DIR__ . '/../backend/i18n.php';
function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function formStart(): void { echo '<form method="post">'; }
function field(string $name, string $label, string $type = 'text', string $auto = 'off'): void { echo '<input name="' . e($name) . '">'; }
function action(string $name, string $label): void { echo '<button name="action" value="' . e($name) . '">' . e($label) . '</button></form>'; }
session_start();
$_SESSION = ['auth' => true, 'csrf' => 'fixture'];
$view = 'dashboard';
$admin = ['id' => 1, 'username' => 'admin-fixture', 'email' => 'admin@example.test'];
$backendRole = legacyBackendRole($admin);
$_GET = ['section' => 'leads', 'country' => 'BE', 'utm' => 'domenica-calabrese'];
$leadHunter = lhDashboardData($module, $priv, $_GET, 'https://upakk.com');
ob_start();
require __DIR__ . '/../backend/dashboard-view.php';
$html = ob_get_clean();
foreach (['<h1>Lead Hunter</h1>', 'leadhunter-v1.css', 'id="radar"', 'id="community"', 'Belgio', '▲ sale', 'utm_content=ass-comites-bruxelles', '12 visite · 1 ordini', 'Prima registra il gruppo reale', 'aria-current="page"', '</html>'] as $text)
    check(str_contains($html, $text), 'la pagina non contiene ' . $text);
check(!str_contains($html, '<script>alert(1)</script>'), 'testo non escapato');
echo "Lead Hunter: configurazione, radar, community, permessi e pagina passati\n";
