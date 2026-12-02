<?php
// TPS Security — AntiSpam: riquadro nella sezione Sicurezza del Control Panel tecnico (incluso da dashboard-view.php).
if (!isset($view) || $view !== 'dashboard' || ($_SESSION['auth'] ?? false) !== true) { http_response_code(404); exit; }
$as = isset($antispam) && is_array($antispam) ? $antispam : [];
$asReady = twcAntispamReady($as);
?>
<section class="panel profile-forms" id="antispam"><h2><?=te('TPS Security — AntiSpam (Cloudflare Turnstile)')?></h2>
<?php if (isset($_SESSION['antispam_admin_notice'])): ?><p role="status"><?=e($_SESSION['antispam_admin_notice'])?></p><?php unset($_SESSION['antispam_admin_notice']); endif; ?>
<p><?=te('Blocca i robot senza far risolvere enigmi alle persone. Protegge l\'accesso a questo pannello e l\'iscrizione alla newsletter del sito.')?></p>
<dl class="health">
<div><dt><?=te('Chiavi Turnstile')?></dt><dd class="<?=$asReady?'ok':''?>"><?=$asReady?e(te('Salvate').' · site key '.substr((string)$as['site_key'],0,10).'…'):te('Non configurate')?></dd></div>
<?php foreach (TWC_ANTISPAM_PLACES as $place => $label): ?><div><dt><?=te($label)?></dt><dd class="<?=twcAntispamEnforced($as,$place)?'ok':''?>"><?=twcAntispamEnforced($as,$place)?te('Protetto'):te('Non protetto')?></dd></div><?php endforeach; ?>
<?php if (($as['verified_at'] ?? '') !== ''): ?><div><dt><?=te('Ultima verifica riuscita')?></dt><dd><?=e((string)$as['verified_at'])?> UTC</dd></div><?php endif; ?>
</dl>

<h3>1. <?=te('Chiavi')?></h3>
<p><?=te('Cloudflare → Turnstile → Aggiungi widget: modalità "Gestita", dominio')?> <code><?=e(WEB_CORE_DOMAIN)?></code>. <?=te('Copia qui Site Key e Secret Key. Salvare le chiavi spegne le protezioni finché non completi la verifica.')?></p>
<?php formStart(); ?><label>Site Key<input name="site_key" required maxlength="80" autocomplete="off" value="<?=e((string)($as['site_key'] ?? ''))?>"></label><label>Secret Key<input name="secret_key" type="password" maxlength="100" autocomplete="off" placeholder="<?=$asReady?e(te('salvata: lascia vuoto per non cambiarla')):''?>"<?=$asReady?'':' required'?>></label>
<?php field('current_password','Password attuale','password','current-password'); field('otp','Codice Authenticator attuale','text','one-time-code'); action('antispam_keys','Salva chiavi'); ?>

<?php if ($asReady): ?>
<h3>2. <?=te('Verifica e attivazione')?></h3>
<p><?=te('Completa il controllo qui sotto: se Cloudflare conferma, le protezioni scelte si attivano. Così non si rischia di restare chiusi fuori con chiavi sbagliate.')?></p>
<?php formStart(); ?>
<label class="staff-check"><input type="checkbox" name="protect_login" value="1"<?=!empty($as['login'])?' checked':''?>> <?=te('Proteggi l\'accesso al pannello (amministratore e utenti)')?></label>
<label class="staff-check"><input type="checkbox" name="protect_newsletter" value="1"<?=!empty($as['newsletter'])?' checked':''?>> <?=te('Proteggi l\'iscrizione alla newsletter del sito')?></label>
<?=twcAntispamWidget($as, 'admin_test')?>
<?php field('current_password','Password attuale','password','current-password'); field('otp','Codice Authenticator attuale','text','one-time-code'); action('antispam_enable','Verifica e salva protezioni'); ?>
<?php if (!empty($as['login']) || !empty($as['newsletter'])): ?>
<?php formStart(); field('current_password','Password attuale','password','current-password'); field('otp','Codice Authenticator attuale','text','one-time-code'); action('antispam_disable','Disattiva tutte le protezioni'); ?>
<?php endif; ?>
<?php endif; ?>
<p><small><?=te('Se Cloudflare non risponde, l\'accesso al pannello non viene bloccato (password e codice Authenticator restano obbligatori) e l\'evento compare nel registro di sicurezza.')?></small></p>
</section>
