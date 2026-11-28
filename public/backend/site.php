<?php
// Identità pubblica del progetto (nessun segreto: il repository è pubblico).
// Percorsi privati, credenziali DB, chiavi e token stanno SOLO nella directory privata
// fuori dal webroot (vedi docs/configurazione.md).
return [
 'project' => 'UPAKK',
 'slug' => 'upakk',
 'owner' => 'Trasys S.r.l.',
 'domain' => 'upakk.com',
 'version' => '0.1.0',
 'session_prefix' => 'UPK',
 // Nome della directory privata sotto la home dell'hosting: <home>/<private_dir>/<ambiente>
 // Sovrascrivibile con la variabile d'ambiente TWC_PRIVATE_DIR (percorso assoluto completo).
 'private_dir' => 'upakk-private',
 'environments' => [
  'staging' => [
   'host' => 'staging.upakk.com',
   'enabled' => true,
   // Il nome del database deve rispettare il pattern: impedisce a uno staging di puntare al DB di produzione.
   'db_name_pattern' => '/^[a-z0-9]+_upk_stage$/D',
  ],
  'production' => [
   'host' => 'upakk.com',
   // Produzione bloccata finché collaudo staging e checklist privacy non sono completati.
   'enabled' => false,
   'db_name_pattern' => '/^[a-z0-9]+_upk_prod$/D',
  ],
 ],
];
