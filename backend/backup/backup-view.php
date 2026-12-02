<?php
// Sezione "Backup & Recovery" del Control Panel tecnico (inclusa da dashboard-view.php).
if (!isset($view) || $view !== 'dashboard' || ($_SESSION['auth'] ?? false) !== true) { http_response_code(404); exit; }
if (!isset($backupState) || !is_array($backupState)) { echo '<section class="panel"><p>'.te('Modulo backup non disponibile: controlla i permessi della cartella privata.').'</p></section>'; return; }
$bs = $backupState; $kinds = BKP_KINDS;
?>
<?php if (isset($_SESSION['backup_notice'])): ?><p role="status" class="panel"><?=e($_SESSION['backup_notice'])?></p><?php unset($_SESSION['backup_notice']); endif; ?>
<section class="panel"><h2><?=te('Stato')?></h2>
<dl class="health">
<div><dt><?=te('Chiave di ripristino')?></dt><dd class="<?=$bs['has_key']?'ok':''?>"><?=$bs['has_key']?te('Generata (la parte segreta è solo tua, offline)'):te('Da generare')?></dd></div>
<div><dt>Google Drive</dt><dd class="<?=$bs['drive']?'ok':''?>"><?=$bs['drive']?te('Collegato'):($bs['has_client']?te('Credenziali salvate, da collegare'):te('Non configurato'))?></dd></div>
<div><dt><?=te('Ultimo backup riuscito')?></dt><dd><?=e($bs['last_ok']??'—')?><?=($bs['last_ok']??null)?' UTC':''?></dd></div>
<div><dt><?=te('Rotazione')?></dt><dd><?=te('Ultime 7 copie per tipo su Drive: quotidiano, manuale, prima di un aggiornamento')?></dd></div>
</dl></section>

<?php if (!$bs['has_key']): ?>
<section class="panel profile-forms"><h2>1. <?=te('Chiave di ripristino')?></h2>
<p><?=te('Ogni backup viene cifrato prima di lasciare il server. Si apre solo con la chiave di ripristino che scarichi ora: il server conserva solo la parte pubblica. Salvala offline (chiavetta, cassaforte, gestore password). Se la perdi, i backup non si possono aprire.')?></p>
<?php formStart(); field('current_password','Password attuale','password','current-password'); field('otp','Codice Authenticator attuale','text','one-time-code'); action('backup_keys','Genera e scarica la chiave di ripristino'); ?>
</section>
<?php endif; ?>

<section class="panel profile-forms"><h2><?=$bs['has_key']?'1':'2'?>. Google Drive</h2>
<p><?=te('Serve un\'app Google Cloud (tipo "Applicazione web") con l\'API Google Drive attiva e questo URI di reindirizzamento autorizzato:')?></p>
<p><code><?=e($bs['redirect_uri'])?></code></p>
<p><?=te('Il permesso richiesto è il più ristretto (drive.file): il pannello vede solo i file che crea. Pubblica l\'app "In produzione", altrimenti Google revoca l\'accesso dopo 7 giorni.')?></p>
<?php formStart(); ?><label>Client ID<input name="client_id" required maxlength="200" autocomplete="off" value="<?=e($bs['client_id'])?>"></label><label>Client secret<input name="client_secret" type="password" required maxlength="200" autocomplete="off" placeholder="<?=$bs['has_client']?e(te('salvato: reinseriscilo solo per cambiarlo')):''?>"></label>
<?php field('current_password','Password attuale','password','current-password'); field('otp','Codice Authenticator attuale','text','one-time-code'); action('backup_drive_save','Salva credenziali Google'); ?>
<?php if ($bs['has_client']): ?>
<?php if (!empty($bs['auth_url'])): ?><p><a class="staff-link" href="<?=e($bs['auth_url'])?>" rel="noreferrer"><?=te('Apri Google e autorizza (valido 10 minuti)')?></a></p><?php endif; ?>
<?php formStart(); field('current_password','Password attuale','password','current-password'); field('otp','Codice Authenticator attuale','text','one-time-code'); action('backup_drive_connect',$bs['drive']?'Ricollega Google Drive':'Collega Google Drive'); ?>
<?php endif; ?>
</section>

<?php if ($bs['has_key'] && $bs['drive']): ?>
<section class="panel profile-forms"><h2><?=te('Backup ora')?></h2>
<p><?=te('Da fare prima di ogni intervento tecnico. Il backup quotidiano e quello prima di ogni aggiornamento partono da soli.')?></p>
<?php formStart(); ?><label><?=te('Motivo')?><input name="reason" required minlength="3" maxlength="200" placeholder="<?=e(te('es. prima della modifica al menu'))?>"></label>
<?php field('current_password','Password attuale','password','current-password'); field('otp','Codice Authenticator attuale','text','one-time-code'); action('backup_now','Esegui backup'); ?>
</section>
<?php endif; ?>

<section class="panel"><h2><?=te('Storico')?></h2>
<?php if (!$bs['runs']): ?><p><?=te('Nessun backup eseguito.')?></p><?php else: ?>
<div class="audit-scroll"><table><thead><tr><th><?=te('Inizio UTC')?></th><th><?=te('Tipo')?></th><th><?=te('Motivo')?></th><th><?=te('Esito')?></th><th><?=te('Dimensione')?></th></tr></thead><tbody>
<?php foreach ($bs['runs'] as $r): ?><tr><td><?=e($r['started_at'])?></td><td><?=e(te($kinds[$r['kind']]??$r['kind']))?></td><td><?=e(trim($r['reason'].' '.($r['actor']!==''?'· '.$r['actor']:'')))?></td><td><?=$r['status']==='ok'?te('Riuscito'):($r['status']==='running'?te('In corso'):e(te('Errore').': '.$r['error']))?></td><td><?=$r['bytes']!==null?e(number_format((int)$r['bytes']/1024,0,',','.').' KB'):'—'?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
</section>
<section class="panel"><h2><?=te('Ripristino')?></h2><p><?=te('Gli archivi contengono database del Core, configurazione e chiavi della cartella privata e iscritti alla newsletter. La verifica e l\'anteprima del contenuto con la chiave di ripristino sono disponibili; il ripristino automatico del database è in sviluppo: oggi si esegue con assistenza tecnica.')?></p></section>
