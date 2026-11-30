<?php
declare(strict_types=1);
// Prova reale dell'assistente AI dell'anagrafica (usata dal workflow "cPanel - chiave AI").
// Stampa solo esiti e conteggi: mai la chiave né i testi completi.
require __DIR__.'/../backend/catalog/catalog-ai.php';
$key = getenv('ANTHROPIC_API_KEY') ?: '';
if ($key === '') { fwrite(STDERR, "ANTHROPIC_API_KEY mancante\n"); exit(1); }
$cats = []; foreach (CATALOG_DEFAULT_CATEGORIES as $c) $cats[$c[0]] = ['id' => $c[0], 'names' => ['it' => $c[1]]];
$t = microtime(true);
$r = catalogAiLookup($key, getenv('AI_SMOKE_QUERY') ?: "'Nduja di Spilinga in vasetto o sottovuoto", '', $cats, []);
$in = $r['input'];
printf("Proposta in %.0f s · trovato: %s · affidabilità: %s · categoria: %s · fonti: %d\n", microtime(true) - $t, $r['meta']['found'] ? 'sì' : 'no', $r['meta']['confidence'], $in['category_id'] ?: '—', count($r['meta']['sources']));
foreach (CATALOG_LANGS as $l) printf("  %s: %s\n", $l, isset($in['t'][$l]['name']) ? 'nome ok, '.count($in['t'][$l]).' campi' : 'mancante');
printf("  allergeni: %d · nutrizione: %d valori · codice suggerito: %s\n", count($in['allergens']), count($in['nutrition']), $in['id']);
catalogProductInput($in, array_fill_keys(array_keys($cats), true), true);
$tr = catalogAiTranslate($key, ['name' => 'Frese integrali', 'ingredients' => 'Farina integrale di *grano* duro, acqua, sale.'], ['en', 'pl']);
printf("Traduzione: %s\n", isset($tr['en']['name'], $tr['pl']['ingredients']) && str_contains($tr['pl']['ingredients'], '*') ? 'ok (asterischi conservati)' : 'da controllare');
echo "AI smoke OK\n";
