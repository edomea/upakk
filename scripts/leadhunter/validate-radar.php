<?php
declare(strict_types=1);
// Valida una rilevazione radar con lo stesso codice della dashboard, prima di pubblicarla sul server.
// Uso: php scripts/leadhunter/validate-radar.php out/radar.json [cartella-configurazione]
// (la cartella alternativa serve solo alla CI, per validare l'output di prova del collettore)
require __DIR__ . '/../../backend/leadhunter/src/leadhunter-core.php';
$file = $argv[1] ?? '';
if (!is_file($file)) { fwrite(STDERR, "File mancante\n"); exit(2); }
$tmp = sys_get_temp_dir() . '/lh-validate-' . bin2hex(random_bytes(4));
mkdir($tmp, 0700);
copy($file, $tmp . '/radar.json');
try {
    $config = lhConfig($argv[2] ?? __DIR__ . '/../../backend/leadhunter');
    $snap = lhLoadSnapshot($tmp, $config);
    if ($snap === null || ($snap['signals'] === [] && $snap['mentions'] === [])) throw new RuntimeException('rilevazione vuota');
    $raw = json_decode((string)file_get_contents($file), true);
    $dropped = count($raw['signals'] ?? []) - count($snap['signals']);
    if ($dropped > 0) throw new RuntimeException("$dropped segnali scartati: temi o mercati non presenti nella configurazione");
    $radar = lhRadar($snap, $config);
    foreach ($radar as $code => $r) echo $code, ': ', $r['headline'] ?? 'nessun tema in crescita', "\n";
    echo 'Rilevazione valida: ', count($snap['signals']), ' segnali, ', count($snap['mentions']), " menzioni\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Rilevazione non valida: ' . $e->getMessage() . "\n");
    exit(1);
} finally {
    @unlink($tmp . '/radar.json');
    @rmdir($tmp);
}
