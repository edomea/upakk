<?php
// Vista Logistica → Spedizioni InPost: modulo con codice Authenticator, spedizione creata con etichetta, impostazioni.
declare(strict_types=1);
$tmp = sys_get_temp_dir().'/upakk-shipview-'.bin2hex(random_bytes(4)); mkdir($tmp, 0700, true); putenv('TWC_PRIVATE_DIR='.$tmp);
require __DIR__.'/../backend/shipping/inpost-shipping.php';
require __DIR__.'/../backend/commerce/commerce-core.php';
function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function te(string $s): string { return e($s); }
function formStart(): void { echo '<form method="post"><input type="hidden" name="csrf" value="x">'; }
function action(string $v, string $l): void { echo '<button name="action" value="'.e($v).'">'.te($l).'</button></form>'; }
$ok = fn(bool $c, string $m) => $c ?: throw new RuntimeException($m);
$pack = commerceCatalog()['packs'][0];
$o = ['id' => str_repeat('c', 32), 'status' => 'paid', 'country' => 'IT', 'locker' => 'KR01P | Tabacchi <b> | Via Roma', 'phone' => '3331234567', 'payer_name' => 'Rosa Maria Bianchi', 'payer_email' => 'rosa@example.test', 'pack_id' => $pack['id'], 'pack_name' => $pack['name'], 'created_at' => '2026-12-03 10:00:00'];
$render = function (array $view): string { $shippingView = $view; ob_start(); require __DIR__.'/../backend/shipping/shipping-view.php'; return (string)ob_get_clean(); };
$base = ['settings' => inpostShipDefaults(), 'cred' => false, 'api' => '', 'missing' => ['dati del mittente'], 'orders' => [$o], 'shipments' => [], 'form' => null, 'orgs' => null];
$h = $render($base);
$ok(str_contains($h, 'Non ancora pronte') && str_contains($h, 'dati del mittente'), 'stato non pronto');
$ok(str_contains($h, 'name="otp"') && str_contains($h, 'value="ship_create"') && str_contains($h, 'Crea spedizione (reale, a pagamento)'), 'codice Authenticator nel modulo di creazione');
$ok(str_contains($h, 'value="KR01P"') && str_contains($h, 'value="Rosa"') && str_contains($h, 'value="Maria Bianchi"'), 'modulo precompilato dall\'ordine');
$ok(!str_contains($h, '<b>') && str_contains($h, '&lt;b&gt;'), 'dati dell\'ordine escapati');
$ok(substr_count($h, 'value="ship_settings_save"') === 1 && str_contains($h, 'api:returns:write'), 'impostazioni con i permessi');
// Senza codice obbligatorio il campo non c'è nel modulo di creazione (resta per le impostazioni)
$h2 = $render(['settings' => ['require_totp' => false] + inpostShipDefaults()] + $base);
$ok(substr_count($h2, 'name="otp"') === 1, 'codice solo per le impostazioni quando non obbligatorio');
// Spedizione creata: tracking ed etichetta, modulo per il pacco 2
$row = ['status' => 'created', 'tracking_number' => '620000000000000000000001', 'size' => 'L', 'weight_g' => 12500, 'point_id' => 'KR01P', 'created_by' => 'ops', 'error' => null];
$h3 = $render(['shipments' => [$o['id'] => [1 => $row]], 'missing' => []] + $base);
$ok(str_contains($h3, '620000000000000000000001') && str_contains($h3, 'value="ship_label"') && str_contains($h3, 'pacco 2') && str_contains($h3, 'Pronte'), 'spedizione creata con etichetta');
// Errori del modulo mostrati accanto ai campi
$h4 = $render(['form' => ['form' => 'ship', 'order' => $o['id'], 'input' => ['weight_kg' => '99'], 'errors' => ['weight_kg' => ['peso tra 0,1 e 25 kg'], 'otp' => ['codice errato']]]] + $base);
$ok(str_contains($h4, 'peso tra 0,1 e 25 kg') && str_contains($h4, 'codice errato') && str_contains($h4, 'value="99"') && str_contains($h4, '<details open'), 'errori e valori inseriti');
exec('rm -rf '.escapeshellarg($tmp));
echo "Shipping view checks passed\n";
