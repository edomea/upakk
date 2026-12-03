<?php
/**
 * Newsletter uPakk — adattatore del Template verso il plugin comune TPS Newsletter e Social (tps-newsletter-social).
 * Qui c'è solo la configurazione di uPakk (mittente, testi delle email, pagine, versione del consenso, cartella dei dati):
 * la logica (doppio consenso, conferma, cancellazione, invio a blocchi, statistiche) è nel plugin, src/http.php.
 * Contratto invariato per il modulo del tema (NewsletterForm.astro) e per il workflow "Newsletter - invia le novità":
 * action=subscribe|confirm|unsubscribe|send|health|stats|antispam, stati inviata/email/consenso/troppe/antispam/errore.
 *
 * Dati: ~/upakk-private/<www|staging>/newsletter.sqlite (fuori dalla cartella pubblica), come prima del 03/12/2026.
 * Se la cartella del plugin viene rimossa (FTP / cPanel) l'API risponde {"state":"errore"}: il sito resta online.
 *
 * Interruttore (decisione del titolare, 03/12/2026): con il plugin spento nel pannello del Core il servizio è SILENTE.
 * action=status → {"enabled":false}: il modulo del tema non compare su nessuna pagina; iscrizioni, conferme e invii
 * rispondono {"state":"disattivo"}. La cancellazione resta sempre possibile (diritto dell'iscritto).
 */
declare(strict_types=1);

const NL_CONSENT_VERSION = '2026-12-03'; // storico dei testi in newsletter/registro-consensi.md; cambia solo se cambia il contenuto del consenso (conservare il testo precedente)

$host = strtolower((string) preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
$envName = str_starts_with($host, 'staging.') ? 'staging' : 'www';
$home = dirname(__DIR__, 2);

/** Il plugin è acceso nel pannello del Core di questo ambiente? (stato del TPS Plugin Runtime; Core assente = spento) */
function newsletterEnabled(): bool {
  $core = dirname(__DIR__) . '/backend';
  try {
    if (!is_file($core . '/site-config.php') || !is_file($core . '/plugin-runtime.php')) return false;
    require_once $core . '/site-config.php';
    require_once $core . '/plugin-runtime.php';
    $env = webCoreEnvironmentFor($_SERVER);
    return $env !== null && TwcRuntime::isEnabled(webCorePrivateDir($env), 'tps-newsletter-social');
  } catch (Throwable $e) { error_log('newsletter: stato del plugin non leggibile ' . get_class($e)); return false; }
}

function newsletterReply(int $code, array $json): never {
  http_response_code($code); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
  echo json_encode($json); exit;
}

$nlAction = $_POST['action'] ?? $_GET['action'] ?? '';
$nlOn = newsletterEnabled();
if ($nlAction === 'status') newsletterReply(200, ['enabled' => $nlOn]);
if (!$nlOn && $nlAction !== 'unsubscribe') newsletterReply(503, ['state' => 'disattivo', 'enabled' => false]);

$plugin = null;
foreach ([dirname(__DIR__) . '/backend/plugins/tps-newsletter-social/src', dirname(__DIR__, 2) . '/tps/plugins/tps-newsletter-social/src'] as $d) {
  if (is_file($d . '/http.php')) { $plugin = $d; break; }
}
if ($plugin === null) {
  error_log('newsletter: plugin tps-newsletter-social non installato');
  http_response_code(503); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
  echo '{"state":"errore"}'; exit;
}
require_once $plugin . '/http.php';

/** TPS Security (plugin comune, API interna): configurazione cifrata del Core di questo ambiente. null = non disponibile. */
function security(): ?TpsSecurity {
  static $s = false;
  if ($s !== false) return $s;
  $s = null;
  $core = dirname(__DIR__) . '/backend';
  try {
    if (!is_file($core . '/site-config.php') || !is_file($core . '/security/tps-security.php')) return null;
    require_once $core . '/site-config.php';
    require_once $core . '/security/tps-security.php';
    $env = webCoreEnvironmentFor($_SERVER);
    if ($env !== null) $s = TpsSecurity::fromCore($env);
  } catch (Throwable $e) { error_log('newsletter: TPS Security non disponibile ' . get_class($e)); $s = null; }
  return $s;
}

const NL_TEXT = [
  'it' => ['subject' => 'Conferma la tua iscrizione a uPakk', 'hello' => 'Ciao,', 'body' => 'grazie per esserti iscritto alla newsletter di uPakk: ricette, tradizioni e storie dalla Calabria. Per completare l\'iscrizione conferma il tuo indirizzo:', 'button' => 'Confermo l\'iscrizione', 'ignore' => 'Se non sei stato tu, ignora questa email: senza conferma non riceverai nulla.', 'footer' => 'uPakk – Aloisio sas, Via Togliatti 19, 88811 Cirò Marina (KR), Italia', 'unsub' => 'Cancellati dalla newsletter'],
  'en' => ['subject' => 'Confirm your uPakk subscription', 'hello' => 'Hi,', 'body' => 'thank you for subscribing to the uPakk newsletter: recipes, traditions and stories from Calabria. To complete your subscription, please confirm your address:', 'button' => 'Confirm my subscription', 'ignore' => 'If this wasn\'t you, just ignore this email: without confirmation you won\'t receive anything.', 'footer' => 'uPakk – Aloisio sas, Via Togliatti 19, 88811 Cirò Marina (KR), Italy', 'unsub' => 'Unsubscribe from the newsletter'],
  'pl' => ['subject' => 'Potwierdź zapis do newslettera uPakk', 'hello' => 'Cześć,', 'body' => 'dziękujemy za zapis do newslettera uPakk: przepisy, tradycje i historie z Kalabrii. Aby dokończyć zapis, potwierdź swój adres:', 'button' => 'Potwierdzam zapis', 'ignore' => 'Jeśli to nie Ty, zignoruj tę wiadomość: bez potwierdzenia nic nie otrzymasz.', 'footer' => 'uPakk – Aloisio sas, Via Togliatti 19, 88811 Cirò Marina (KR), Włochy', 'unsub' => 'Wypisz się z newslettera'],
];

$nl = new TpsNewsletter([
  'dir' => $home . '/upakk-private/' . $envName,
  'base' => 'https://' . ($envName === 'staging' ? 'staging.upakk.com' : 'www.upakk.com'),
  'env' => $envName,
  'from' => 'info@upakk.com',
  'from_name' => 'uPakk',
  'brand' => 'uPakk',
  'accent' => '#b3261e',
  'consent_version' => NL_CONSENT_VERSION,
  'langs' => ['it', 'en', 'pl', 'es', 'fr'],
  'pages' => ['it' => '/newsletter/', 'en' => '/en/newsletter/', 'pl' => '/pl/newsletter/', 'es' => '/es/boletin/', 'fr' => '/fr/lettre/'],
  'texts' => NL_TEXT,
  'batch' => 40,
]);

$token = $_SERVER['HTTP_X_NEWSLETTER_TOKEN'] ?? null;
tpsNewsletterEmit(tpsNewsletterHandle($nl, [
  'method' => $_SERVER['REQUEST_METHOD'] ?? 'GET',
  'get' => $_GET,
  'post' => $_POST,
  'token' => is_string($token) ? $token : null,
  'body' => in_array($_POST['action'] ?? $_GET['action'] ?? '', ['send'], true) ? (string) file_get_contents('php://input') : '',
  'ip' => (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
], [
  'site_key' => static fn(): ?string => security()?->publicSiteKey('newsletter'),
  'verify' => static function (string $response, string $ip): bool { $s = security(); return !$s || $s->verify('newsletter', $response, $ip)->allowed; },
]));
