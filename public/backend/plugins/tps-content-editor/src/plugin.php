<?php
declare(strict_types=1);
/**
 * TPS Content Editor 0.1.0 — fondamenta (fase A): archivio dei contenuti, validazione con gli schemi del progetto,
 * import idempotente ed export deterministico per la build Astro, pubblicazione dei programmati (cron).
 * L'interfaccia di redazione (moduli, anteprima, pannello SEO, media) arriva con il Runtime 1.1 (fase B).
 *
 * Configurazione del progetto (fuori dal plugin, pubblicata con il Core): backend/content-schemas/
 *   types.json            {"types": ["blog", "calabria", ...]}  tipi gestiti dall'editor
 *   <tipo>.schema.json    schemi generati da Astro (scripts/content-schemas.mjs)
 */
require_once __DIR__ . '/Schema.php';
require_once __DIR__ . '/Store.php';

return static function (TwcPluginApi $tps): void {
    $schemaDir = dirname(__DIR__, 3) . '/content-schemas';
    $table = static fn(string $n): string => $tps->table($n);
    $store = static function () use ($tps, $schemaDir, $table): TpsCeStore {
        static $s = null;
        if ($s) return $s;
        $cfg = json_decode((string)@file_get_contents($schemaDir . '/types.json'), true);
        if (!is_array($cfg['types'] ?? null)) throw new RuntimeException('configurazione dei tipi mancante (content-schemas/types.json)');
        return $s = new TpsCeStore($tps->db(), $table, $schemaDir, array_values(array_filter($cfg['types'], 'is_string')));
    };

    $tps->migrate(1, static fn(PDO $db) => TpsCeStore::migrate1($db, $table));
    $tps->service('content.store', static fn() => $store());
    $tps->cron('publish-due', 'hourly', static function () use ($store): void { $store()->publishDue(); });

    $tps->section('contenuti', 'Contenuti', 'plugins.manage', static function () use ($store): string {
        $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $s = $store();
        $exp = $s->export();
        $rows = '';
        foreach ($exp['collections'] as $type => $items) $rows .= '<tr><td>' . $h($type) . '</td><td>' . count($items) . '</td></tr>';
        return '<h2>TPS Content Editor</h2><p>Archivio dei contenuti attivo. La redazione (moduli, anteprima, SEO, media) arriva con la prossima versione.</p>'
            . '<table><thead><tr><th>Tipo</th><th>Contenuti esportabili</th></tr></thead><tbody>' . $rows . '</tbody></table>'
            . '<p>Checksum dell\'export: <code>' . $h(substr($exp['checksum'], 0, 16)) . '</code></p>';
    });
};
