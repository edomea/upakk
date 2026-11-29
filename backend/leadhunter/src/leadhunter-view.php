<?php
declare(strict_types=1);
// Sezione "Lead Hunter" della dashboard. Inclusa da dashboard-view.php: mai raggiungibile direttamente (.htaccess + controllo).
if (!isset($leadHunter, $page) || $page !== 'leads' || !function_exists('e')) { http_response_code(403); exit; }
$lh = $leadHunter;
$vocab = lhCommunityVocab();
$sources = lhSources();
$statusLabel = ['ok' => 'Attiva', 'partial' => 'Parziale', 'error' => 'Errore', 'not_configured' => 'Non configurata', 'pending_access' => 'In attesa di accesso'];
$trendLabel = ['sale' => '▲ sale', 'scende' => '▼ scende', 'stabile' => '● stabile'];
$f = $lh['filters'];
?>
<p class="intro">Il Lead Hunter ragiona su <strong>temi, mercati e community</strong>, non su singole persone. Usa solo API ufficiali e dati pubblici aggregati: nessuno scraping di profili, gruppi o commenti.</p>
<nav class="lh-tabs" aria-label="Sezioni Lead Hunter"><a href="#radar">Radar trend</a><a href="#community">Mappa community</a><a href="#segnali">Segnali dai canali</a><a href="#lead">Lead con consenso</a><a href="#raccomandazioni">Raccomandazioni</a></nav>
<?php foreach ($lh['errors'] as $err): ?><p class="panel" role="alert"><?= e($err) ?></p><?php endforeach; ?>
<?php if ($lh['config'] !== null): $snap = $lh['snapshot']; ?>
<section class="panel" id="radar" aria-labelledby="lh-radar-title"><h2 id="lh-radar-title">Radar trend</h2>
<?php if ($snap === null): ?>
<div class="empty">Nessuna rilevazione ancora pubblicata. Il workflow <strong>Lead Hunter - radar</strong> gira ogni lunedì e la scrive nella cartella privata del sito.</div>
<?php else: ?>
<p>Settimana <?= e($snap['period']['from']) ?> → <?= e($snap['period']['to']) ?> · rilevazione del <?= e($snap['generated_at']) ?><?php if ($snap['age_days'] > LH_STALE_DAYS): ?> · <strong class="lh-warn">dati di <?= e((string)$snap['age_days']) ?> giorni fa: controlla il workflow</strong><?php endif; ?></p>
<div class="lh-markets"><?php foreach ($lh['radar'] as $code => $r): ?>
<article class="lh-market"><h3><?= e($r['market']['name']) ?> <span class="lh-code"><?= e($code) ?></span></h3>
<p class="lh-headline"><?= e($r['headline'] ?? 'Nessun tema in crescita questa settimana') ?></p>
<?php if ($r['topics'] === []): ?><p>Nessun segnale per questo mercato.</p><?php else: ?>
<div class="audit-scroll"><table><thead><tr><th>Tema</th><th>Tendenza</th><th>Variazione</th><th>Fonti</th><th>Pacchi collegati</th></tr></thead><tbody>
<?php foreach ($r['topics'] as $t): ?><tr><td><?= e($t['label']) ?></td><td><span class="lh-trend lh-<?= e($t['trend']) ?>"><?= e($trendLabel[$t['trend']]) ?></span></td><td><?= e(lhPercent($t['momentum'])) ?></td><td><?= e(implode(', ', array_map(fn($s) => explode(' ', $sources[$s]['label'])[0], $t['sources']))) ?></td><td><?= e(implode(', ', $t['packs'])) ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
<?php if ($r['mentions'] !== []): ?><details><summary>Di tendenza nel paese (<?= count($r['mentions']) ?>)</summary><ul><?php foreach (array_slice($r['mentions'], 0, 15) as $mn): ?><li><?= e($mn['term']) ?> <small>· <?= e(explode(' ', $sources[$mn['source']]['label'])[0]) ?><?= $mn['date'] ? ' · ' . e($mn['date']) : '' ?></small></li><?php endforeach; ?></ul></details><?php endif; ?>
</article><?php endforeach; ?></div>
<?php endif; ?>
<details class="lh-sources"><summary>Fonti del radar</summary><div class="audit-scroll"><table><thead><tr><th>Fonte</th><th>Livello</th><th>Stato</th><th>Note</th></tr></thead><tbody>
<?php foreach ($sources as $k => $src): $st = $snap['sources'][$k] ?? ['status' => 'not_configured', 'note' => '']; ?><tr><td><?= e($src['label']) ?></td><td><?= e($src['scope']) ?></td><td><span class="status-pill <?= $st['status'] === 'ok' ? 'active' : 'pending' ?>"><?= e($statusLabel[$st['status']]) ?></span></td><td><?= e($st['note']) ?></td></tr><?php endforeach; ?>
</tbody></table></div><p>Wikipedia misura l'interesse per lingua (es. francese vale per Belgio e Lussemburgo); YouTube e Google Trends per paese; gli hashtag Instagram sono globali e pesano la metà.</p></details>
</section>

<section class="panel" id="community" aria-labelledby="lh-comm-title"><h2 id="lh-comm-title">Mappa community</h2>
<p>Dove andare, con quali regole, e cosa ha reso. Iscrizione e post restano manuali: le piattaforme non permettono di automatizzarli. Ogni post usa il suo link tracciato, così l'esito torna nelle statistiche.</p>
<form method="get" class="lh-filters"><input type="hidden" name="section" value="leads">
<label>Paese <select name="country"><option value="">Tutti</option><?php foreach ($lh['config']['markets'] as $code => $mk): ?><option value="<?= e($code) ?>"<?= $f['country'] === $code ? ' selected' : '' ?>><?= e($mk['name']) ?></option><?php endforeach; ?></select></label>
<?php foreach (['platform' => 'Piattaforma', 'audience' => 'Pubblico', 'status' => 'Stato'] as $k => $label): ?><label><?= e($label) ?> <select name="<?= e($k) ?>"><option value="">Tutti</option><?php foreach ($vocab[$k] as $val => $txt): ?><option value="<?= e($val) ?>"<?= $f[$k] === $val ? ' selected' : '' ?>><?= e($txt) ?></option><?php endforeach; ?></select></label><?php endforeach; ?>
<label>Codice campagna (UTM) <input name="utm" value="<?= e($f['utm']) ?>" pattern="[a-z0-9-]{3,40}" placeholder="es. domenica-calabrese" maxlength="40"></label>
<button type="submit">Filtra</button></form>
<p role="status"><?= count($lh['communities']) ?> voci su <?= count($lh['config']['communities']) ?><?= $f['utm'] === '' ? ' · inserisci un codice campagna per generare i link tracciati' : '' ?></p>
<div class="audit-scroll"><table><thead><tr><th>Community</th><th>Paese</th><th>Piattaforma</th><th>Pubblico</th><th>Iscritti</th><th>Promozione</th><th>Stato</th><th>Esito</th><?php if ($f['utm'] !== ''): ?><th>Link tracciato</th><?php endif; ?></tr></thead><tbody>
<?php foreach ($lh['communities'] as $c): $res = $lh['results'][$c['id']] ?? null; ?><tr>
<td><?php if ($c['url']): ?><a href="<?= e($c['url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($c['name']) ?></a><?php else: ?><?= e($c['name']) ?><?php endif; ?><br><small><?= e($vocab['kind'][$c['kind']]) ?><?= $c['city'] ? ' · ' . e($c['city']) : '' ?> · <?= e(strtoupper($c['language'])) ?></small><?php if ($c['notes'] !== ''): ?><br><small><?= e($c['notes']) ?></small><?php endif; ?></td>
<td><?= e($c['country']) ?></td><td><?= e($vocab['platform'][$c['platform']]) ?></td><td><?= e($vocab['audience'][$c['audience']]) ?></td>
<td><?= $c['size'] !== null ? e(number_format($c['size'], 0, ',', '.')) . ($c['size_checked_at'] ? '<br><small>al ' . e($c['size_checked_at']) . '</small>' : '') : '—' ?></td>
<td><?= e($vocab['promo_policy'][$c['promo_policy']]) ?></td><td><span class="status-pill <?= $c['status'] === 'attiva' ? 'active' : 'pending' ?>"><?= e($vocab['status'][$c['status']]) ?></span></td>
<td><?= $res ? e($res['visits'] . ' visite' . ($res['orders'] !== null ? ' · ' . $res['orders'] . ' ordini' : '')) . '<br><small>' . e($res['period']) . '</small>' : '—' ?></td>
<?php if ($f['utm'] !== ''): ?><td><?php if ($c['kind'] === 'ricerca'): ?><small>Prima registra il gruppo reale</small><?php elseif ($c['promo_policy'] === 'vietata'): ?><small>Promozione vietata</small><?php else: ?><input class="lh-link" readonly value="<?= e(lhUtmLink($lh['origin'], $c['platform'], $f['utm'], $c['id'])) ?>" aria-label="Link tracciato per <?= e($c['name']) ?>"><?php endif; ?></td><?php endif; ?>
</tr><?php endforeach; ?></tbody></table></div>
<p>La mappa si aggiorna modificando <code>backend/leadhunter/communities.json</code> con una pull request. Non registrare mai nomi o profili di persone: solo gruppi, pagine ed enti.</p>
</section>

<div class="panels">
<section class="panel" id="segnali"><h2>Segnali dai canali uPakk</h2><p>Commenti, messaggi e interazioni sui post delle pagine uPakk via API ufficiali Meta e TikTok. Si attiva quando esistono la pagina Facebook, l'account Instagram Business e l'account TikTok Business con le app approvate.</p><p class="lh-next">In preparazione</p></section>
<section class="panel" id="lead"><h2>Lead con consenso</h2><p>Solo chi scrive su WhatsApp, compila un modulo Meta Lead Ads o si iscrive alla newsletter, con informativa e consenso registrati. Lista nel database del backend, mai nel repository.</p><p class="lh-next">In preparazione — serve prima il numero WhatsApp Business</p></section>
<section class="panel" id="raccomandazioni"><h2>Raccomandazioni della settimana</h2><p>Incrocio di radar, community, Search Console e Matomo: «spingi questo pacco, in questo paese, su questo canale, con questo tema, in questi gruppi».</p><p class="lh-next">In preparazione — servono alcune settimane di dati</p></section>
</div>
<?php endif; ?>
