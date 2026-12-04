<?php
declare(strict_types=1);
// Fase 2 dell'editor: il Markdown dei contenuti trasformato dal Core deve essere identico a quello di Astro.
// Riferimenti in tests/fixtures/markdown.json (scripts/markdown-fixtures.mjs): casi di prova; con TPS_MD_CORPUS anche i testi dei contenuti.
require __DIR__ . '/../backend/content/content-markdown.php';
$f = json_decode((string)file_get_contents(__DIR__ . '/fixtures/markdown.json'), true, 64, JSON_THROW_ON_ERROR);
// In CI anche i testi di tutti i contenuti di oggi (scripts/markdown-fixtures.mjs --corpus).
if (($c = getenv('TPS_MD_CORPUS')) && is_file($c)) $f['cases'] = [...$f['cases'], ...json_decode((string)file_get_contents($c), true, 64, JSON_THROW_ON_ERROR)['cases']];
$bad = [];
foreach ($f['cases'] as $c) {
    $got = TpsMarkdown::render($c['md']);
    if ($got !== $c['html']) $bad[] = $c['id'] . ' ' . json_encode($c['md'], JSON_UNESCAPED_UNICODE) . "\n  Astro: " . json_encode($c['html'], JSON_UNESCAPED_UNICODE) . "\n  Core:  " . json_encode($got, JSON_UNESCAPED_UNICODE);
}
if ($bad) { fwrite(STDERR, implode("\n", array_slice($bad, 0, 8)) . "\n"); throw new RuntimeException('FAIL: Markdown diverso da Astro in ' . count($bad) . ' casi su ' . count($f['cases'])); }
echo 'Markdown del Core identico ad Astro: ' . count($f['cases']) . " casi — OK\n";
