<?php
declare(strict_types=1);
// TPS Security — azioni del pannello. Il chiamante (Core TPS) ha già verificato sessione, ruolo, CSRF, password e TOTP.

const TPS_SECURITY_ACTIONS = ['tps_security_keys', 'tps_security_activate', 'tps_security_disable'];

/** Esegue un'azione del pannello e restituisce il messaggio per l'amministratore. */
function tpsSecurityAdminHandle(TpsSecurity $sec, string $act, array $post, string $ip): string
{
    if ($act === 'tps_security_keys') {
        $site = trim((string)($post['site_key'] ?? ''));
        $secret = trim((string)($post['secret_key'] ?? ''));
        $domains = preg_split('/[\s,;]+/', (string)($post['domains'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $sec->saveKeys($site, $secret === '' ? null : $secret, $domains);
        return $sec->config()['services'] === []
            ? 'Chiavi e domini salvati. Le protezioni sono spente: completa la verifica per attivarle.'
            : 'Domini aggiornati.';
    }
    if ($act === 'tps_security_activate') {
        $wanted = [];
        foreach (TpsSecurity::SERVICES as $name => $_) $wanted[$name] = ($post['service_' . $name] ?? '') === '1';
        $r = $sec->activate($wanted, (string)($post['cf-turnstile-response'] ?? ''), $ip);
        if (!$r->allowed) {
            return match ($r->reason) {
                'missing' => 'Completa il controllo Turnstile prima di salvare.',
                'unavailable' => 'Cloudflare non raggiungibile: riprova tra poco. Nessuna modifica.',
                'hostname' => 'Il dominio di questa pagina non è tra quelli autorizzati: aggiungilo nei domini e nel widget Cloudflare.',
                'replay' => 'Controllo già usato: ricarica la pagina e riprova.',
                default => 'Verifica non superata: controlla Site Key, Secret Key e domini del widget.',
            };
        }
        return 'Verifica riuscita. Protezioni aggiornate.';
    }
    if ($act === 'tps_security_disable') {
        $sec->disableAll();
        return 'Tutte le protezioni anti-spam sono disattivate.';
    }
    throw new InvalidArgumentException('tps-security: azione sconosciuta');
}
