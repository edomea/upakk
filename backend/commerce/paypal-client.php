<?php
declare(strict_types=1);
// Client PayPal REST (Orders v2) minimale, senza SDK. Nessun dato di carta transita dal nostro server.
// Il trasporto HTTP è iniettabile per i test.

final class PayPalClient {
 private ?string $token = null;
 /** @var callable(string $method,string $url,array $headers,string $body):array{0:int,1:string} */
 private $transport;

 public function __construct(private string $mode, private string $clientId, private string $secret, ?callable $transport = null) {
  if (!in_array($mode, ['sandbox','live'], true)) throw new InvalidArgumentException('paypal mode');
  if (!preg_match('/^[A-Za-z0-9_-]{20,128}$/D', $clientId) || strlen($secret) < 20 || strlen($secret) > 256) throw new InvalidArgumentException('paypal credentials');
  $this->transport = $transport ?? [self::class, 'curlTransport'];
 }

 public static function forEnvironment(array $cfg, string $env, ?callable $transport = null): self {
  $mode = $cfg['mode'] ?? null;
  // Staging usa sempre sandbox, produzione sempre live: nessun incrocio possibile.
  if (($env === 'staging' && $mode !== 'sandbox') || ($env === 'production' && $mode !== 'live')) throw new RuntimeException('paypal mode/environment mismatch');
  return new self($mode, (string)($cfg['client_id'] ?? ''), (string)($cfg['secret'] ?? ''), $transport);
 }

 public function apiBase(): string { return $this->mode === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com'; }
 public function approveHost(): string { return $this->mode === 'live' ? 'www.paypal.com' : 'www.sandbox.paypal.com'; }

 private function accessToken(): string {
  if ($this->token !== null) return $this->token;
  [$status, $body] = ($this->transport)('POST', $this->apiBase().'/v1/oauth2/token', [
   'Authorization: Basic '.base64_encode($this->clientId.':'.$this->secret),
   'Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'], 'grant_type=client_credentials');
  $j = json_decode($body, true);
  if ($status !== 200 || !is_string($j['access_token'] ?? null)) throw new RuntimeException('paypal token '.$status);
  return $this->token = $j['access_token'];
 }

 private function call(string $method, string $path, ?array $payload, ?string $requestId = null): array {
  $headers = ['Authorization: Bearer '.$this->accessToken(), 'Content-Type: application/json', 'Accept: application/json', 'Prefer: return=representation'];
  if ($requestId !== null) $headers[] = 'PayPal-Request-Id: '.$requestId;
  [$status, $body] = ($this->transport)($method, $this->apiBase().$path, $headers, $payload === null ? '' : json_encode($payload, JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
  $j = json_decode($body, true);
  if ($status < 200 || $status >= 300 || !is_array($j)) throw new RuntimeException('paypal '.$path.' '.$status);
  return $j;
 }

 /** Crea l'ordine PayPal e ritorna [paypalOrderId, approveUrl]. La Request-Id rende la chiamata idempotente. */
 public function createOrder(string $orderId, string $description, int $amountCents, string $currency, string $returnUrl, string $cancelUrl, string $brand, string $locale = 'it-IT'): array {
  if (!preg_match('/^[a-z]{2}-[A-Z]{2}$/D', $locale)) $locale = 'it-IT';
  $j = $this->call('POST', '/v2/checkout/orders', [
   'intent' => 'CAPTURE',
   'purchase_units' => [[
    'reference_id' => $orderId, 'custom_id' => $orderId, 'description' => mb_substr($description, 0, 127),
    'amount' => ['currency_code' => $currency, 'value' => commerceFormatAmount($amountCents)],
   ]],
   'payment_source' => ['paypal' => ['experience_context' => [
    'brand_name' => mb_substr($brand, 0, 127), 'locale' => $locale, 'shipping_preference' => 'NO_SHIPPING',
    'user_action' => 'PAY_NOW', 'return_url' => $returnUrl, 'cancel_url' => $cancelUrl]]],
  ], 'create-'.$orderId);
  $id = $j['id'] ?? null; $approve = null;
  foreach (($j['links'] ?? []) as $l) if (in_array($l['rel'] ?? '', ['payer-action','approve'], true)) $approve = $l['href'] ?? null;
  if (!is_string($id) || !preg_match('/^[A-Z0-9]{5,64}$/D', $id) || !is_string($approve) || !$this->isApproveUrl($approve)) throw new RuntimeException('paypal create response');
  return [$id, $approve];
 }

 public function isApproveUrl(string $url): bool {
  $p = parse_url($url);
  return is_array($p) && ($p['scheme'] ?? '') === 'https' && ($p['host'] ?? '') === $this->approveHost() && !isset($p['user']) && !isset($p['port']);
 }

 /** Cattura il pagamento. Ritorna dati normalizzati della cattura. */
 public function captureOrder(string $paypalId): array {
  if (!preg_match('/^[A-Z0-9]{5,64}$/D', $paypalId)) throw new InvalidArgumentException('paypal id');
  $j = $this->call('POST', '/v2/checkout/orders/'.$paypalId.'/capture', null, 'capture-'.$paypalId);
  return self::normalizeCapture($j);
 }

 public static function normalizeCapture(array $j): array {
  $cap = $j['purchase_units'][0]['payments']['captures'][0] ?? null;
  if (($j['status'] ?? '') !== 'COMPLETED' || !is_array($cap) || ($cap['status'] ?? '') !== 'COMPLETED') throw new RuntimeException('capture not completed');
  $amount = commerceParseAmount($cap['amount']['value'] ?? null);
  if ($amount === null || !is_string($cap['id'] ?? null)) throw new RuntimeException('capture shape');
  $name = trim(($j['payer']['name']['given_name'] ?? '').' '.($j['payer']['name']['surname'] ?? ''));
  return ['order_id' => (string)($j['id'] ?? ''), 'capture_id' => $cap['id'], 'amount_cents' => $amount,
   'currency' => (string)($cap['amount']['currency_code'] ?? ''), 'payer' => ['email' => $j['payer']['email_address'] ?? '', 'name' => $name]];
 }

 /** Verifica la firma del webhook tramite l'API PayPal. */
 public function verifyWebhook(array $headers, string $rawBody, string $webhookId): bool {
  $h = array_change_key_case($headers, CASE_LOWER);
  $need = ['paypal-auth-algo','paypal-cert-url','paypal-transmission-id','paypal-transmission-sig','paypal-transmission-time'];
  foreach ($need as $k) if (!is_string($h[$k] ?? null) || $h[$k] === '' || strlen($h[$k]) > 2048) return false;
  $event = json_decode($rawBody, true);
  if (!is_array($event) || !preg_match('/^[A-Z0-9]{5,64}$/D', $webhookId)) return false;
  $j = $this->call('POST', '/v1/notifications/verify-webhook-signature', [
   'auth_algo' => $h['paypal-auth-algo'], 'cert_url' => $h['paypal-cert-url'], 'transmission_id' => $h['paypal-transmission-id'],
   'transmission_sig' => $h['paypal-transmission-sig'], 'transmission_time' => $h['paypal-transmission-time'],
   'webhook_id' => $webhookId, 'webhook_event' => $event]);
  return ($j['verification_status'] ?? '') === 'SUCCESS';
 }

 public static function curlTransport(string $method, string $url, array $headers, string $body): array {
  $c = curl_init($url);
  curl_setopt_array($c, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_POSTFIELDS => $body,
   CURLOPT_RETURNTRANSFER => true, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
   CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 30]);
  $res = curl_exec($c); $status = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
  if ($res === false) throw new RuntimeException('paypal transport');
  return [$status, (string)$res];
 }
}
