<?php
// ESEMPIO della configurazione privata. NON va nel repository né nel webroot.
// Copiare in <home>/upakk-private/staging/config.php con permessi 0600 (cartelle 0700).
return [
 'environment' => 'staging',
 'database' => [
  'name' => 'ACCOUNT_upk_stage',   // deve rispettare db_name_pattern in backend/site.php
  'user' => 'ACCOUNT_upk_stage',
  'password' => 'INSERISCI_PASSWORD_MYSQL',
  'host' => 'localhost',
  'port' => 3306,
 ],
 'paypal' => [
  'mode' => 'sandbox',             // staging = sandbox, produzione = live (controllato dal codice)
  'client_id' => 'INSERISCI_CLIENT_ID_SANDBOX',
  'secret' => 'INSERISCI_SECRET_SANDBOX',
  'webhook_id' => 'INSERISCI_WEBHOOK_ID',
 ],
];
