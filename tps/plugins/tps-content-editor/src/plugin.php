<?php
declare(strict_types=1);
/**
 * TPS Content Editor 1.0.0 — archivio multilingua dei contenuti, validazione con gli schemi del progetto, import idempotente
 * ed export deterministico per la build Astro, pubblicazione dei programmati (cron), copertura delle traduzioni.
 * Redazione nel pannello operativo (Runtime 1.1): Post, Pagine, Media — vedi src/Editor.php e GUIDA.md.
 *
 * Configurazione del progetto (fuori dal plugin, pubblicata con il Core): backend/content-schemas/
 *   types.json             {"types": [...], "languages": {"source": "it", "targets": ["en", "pl"]}, "labels": {"<tipo>": "Etichetta"}}
 *   <tipo>.schema.json     schemi generati da Astro (scripts/content-schemas.mjs)
 *   content-export.json    contenuti del sito al momento della pubblicazione (scripts/content-export-md.mjs, dal workflow):
 *                          sorgente dell'import "Importa i contenuti del sito"
 */
require_once __DIR__ . '/Schema.php';
require_once __DIR__ . '/Store.php';
require_once __DIR__ . '/Editor.php';

return static function (TwcPluginApi $tps): void {
    $schemaDir = dirname(__DIR__, 3) . '/content-schemas';
    $bundle = $schemaDir . '/content-export.json';
    $table = static fn(string $n): string => $tps->table($n);
    $store = static function () use ($tps, $schemaDir, $table): TpsCeStore {
        static $s = null;
        if ($s) return $s;
        $cfg = json_decode((string)@file_get_contents($schemaDir . '/types.json'), true);
        if (!is_array($cfg['types'] ?? null)) throw new RuntimeException('configurazione dei tipi mancante (content-schemas/types.json)');
        $s = new TpsCeStore($tps->db(), $table, $schemaDir, array_values(array_filter($cfg['types'], 'is_string')));
        $l = $cfg['languages'] ?? ['source' => 'it', 'targets' => []];
        $s->setLanguages((string)($l['source'] ?? 'it'), array_values(array_filter((array)($l['targets'] ?? []), 'is_string')));
        $s->setMediaRoot(dirname(__DIR__, 4) . '/media');
        return $s;
    };
    $readBundle = static function () use ($bundle): ?array {
        if (!is_file($bundle) || is_link($bundle)) return null;
        $e = json_decode((string)file_get_contents($bundle), true, 64);
        return is_array($e) ? $e : null;
    };

    $tps->migrate(1, static fn(PDO $db) => TpsCeStore::migrate1($db, $table));
    $tps->migrate(2, static fn(PDO $db) => TpsCeStore::migrate2($db, $table));

    // Redazione nel pannello operativo (Runtime 1.1). File caricati nella cartella pubblica del sito: <sito>/media/.
    $editor = static function () use ($store, $schemaDir, $tps): TpsCeEditor {
        static $e = null;
        if ($e) return $e;
        $cfg = json_decode((string)@file_get_contents($schemaDir . '/types.json'), true) ?: [];
        $types = array_values(array_filter((array)($cfg['types'] ?? []), 'is_string'));
        return $e = new TpsCeEditor($store(), $types, array_filter((array)($cfg['labels'] ?? []), 'is_string'), dirname(__DIR__, 4) . '/media', '/media', $tps->dataDir());
    };
    // Contenuti programmati: pubblicati dal cron orario del Core; se ne esce almeno uno si chiede la ripubblicazione del sito.
    $tps->cron('publish-due', 'hourly', static function () use ($store, $editor): void {
        if ($store()->publishDue()) $editor()->requestPublish(['id' => 0, 'username' => 'programmazione'], true);
    });
    foreach (['posts' => 'Post', 'pages' => 'Pagine', 'media' => 'Media'] as $sec => $label)
        $tps->opSection($sec, $label, static fn(array $q, array $u): string => $editor()->render($sec, $q, $u));
    $write = ['posts.manage', 'posts.publish', 'posts.review', 'posts.draft', 'posts.own.draft', 'pages.manage'];
    $tps->opAction('p_ce_save', $write, static fn(array $p, array $f, array $u): array => $editor()->save($p, $u));
    $tps->opAction('p_ce_translation', $write, static fn(array $p, array $f, array $u): array => $editor()->saveTranslation($p, $u));
    $tps->opAction('p_ce_rename', ['posts.manage', 'posts.publish', 'posts.review', 'pages.manage'], static fn(array $p, array $f, array $u): array => $editor()->rename($p, $u));
    $tps->opAction('p_ce_rollback', ['posts.manage', 'posts.publish', 'posts.review', 'pages.manage'], static fn(array $p, array $f, array $u): array => $editor()->rollback($p, $u));
    $tps->opAction('p_ce_media_upload', ['media.manage', 'media.upload', 'posts.manage', 'pages.manage'], static fn(array $p, array $f, array $u): array => $editor()->upload($p, $f, $u));
    $tps->opAction('p_ce_media_delete', ['media.manage'], static fn(array $p, array $f, array $u): array => $editor()->deleteMedia($p, $u));
    $tps->service('content.store', static fn() => $store());

    // Trasferimento: importa nel database i contenuti del sito (Markdown al momento della pubblicazione). Ripetibile: solo novità.
    $tps->action('content_import', 'plugins.manage', static function (array $post) use ($store, $readBundle): string {
        $exp = $readBundle() ?? throw new RuntimeException('contenuti del sito non presenti: ripubblica il sito');
        $r = $store()->import($exp, 'import');
        if ($r['errors']) return 'Import fermato, nessuna modifica: ' . implode('; ', array_slice($r['errors'], 0, 3));
        return "Import completato: {$r['created']} nuovi, {$r['updated']} aggiornati, {$r['unchanged']} invariati.";
    });

    $tps->section('contenuti', 'Contenuti', 'plugins.manage', static function () use ($store, $readBundle): string {
        $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $s = $store();
        $lang = $s->languages();
        $exp = $s->export();
        $cov = [];
        foreach ($s->translationStatus() as $r) $cov[$r['type']][$r['lang']][$r['state']] = ($cov[$r['type']][$r['lang']][$r['state']] ?? 0) + 1;
        $head = '<tr><th>Tipo</th><th>Contenuti (' . $h(strtoupper($lang['source'])) . ')</th>';
        foreach ($lang['targets'] as $l) $head .= '<th>' . $h(strtoupper($l)) . '</th>';
        $rows = '';
        foreach ($exp['collections'] as $type => $items) {
            if ($type === 'translations') continue;
            $rows .= '<tr><td>' . $h($type) . '</td><td>' . count($items) . '</td>';
            foreach ($lang['targets'] as $l) {
                $c = $cov[$type][$l] ?? [];
                $rows .= '<td>' . (int)($c['aggiornata'] ?? 0) . ' aggiornate'
                    . (!empty($c['da aggiornare']) ? ' · <strong>' . (int)$c['da aggiornare'] . ' da aggiornare</strong>' : '')
                    . (!empty($c['mancante']) ? ' · ' . (int)$c['mancante'] . ' mancanti' : '') . '</td>';
            }
            $rows .= '</tr>';
        }
        $other = array_diff(array_unique(array_map(fn($t) => explode('/', $t['id'])[1], $exp['collections']['translations'])), $lang['targets']);
        $html = '<h2>TPS Content Editor</h2><p>Contenuti nel database, con le loro traduzioni. Lingua originale: ' . $h(strtoupper($lang['source'])) . '; lingue attive: '
            . $h(strtoupper(implode(', ', $lang['targets']))) . '.' . ($other ? ' Conservate anche le traduzioni in ' . $h(strtoupper(implode(', ', $other))) . ' (lingue non attive).' : '') . '</p>'
            . '<table><thead>' . $head . '</tr></thead><tbody>' . $rows . '</tbody></table>'
            . '<p><small>Traduzioni: ' . count($exp['collections']['translations']) . ' · checksum dell\'export <code>' . $h(substr($exp['checksum'], 0, 12)) . '</code></small></p>';

        // Trasferimento dei contenuti del sito
        $b = $readBundle();
        $html .= '<h3>Contenuti del sito</h3>';
        if (!$b) return $html . '<p>Nessun pacchetto dei contenuti del sito: viene aggiunto a ogni pubblicazione.</p>';
        try { $p = $s->importPreview($b); } catch (Throwable $e) { return $html . '<p role="alert">Pacchetto dei contenuti non valido: ' . $h($e->getMessage()) . '</p>'; }
        if ($p['nuovi'] + $p['modificati'] === 0) return $html . '<p>Database allineato ai contenuti pubblicati sul sito (' . (int)$p['invariati'] . ' tra contenuti e traduzioni).</p>';
        $csrf = $h((string)($_SESSION['csrf'] ?? ''));
        return $html . '<p>Da importare: <strong>' . (int)$p['nuovi'] . ' nuovi</strong>, ' . (int)$p['modificati'] . ' modificati, ' . (int)$p['invariati'] . ' già presenti. '
            . 'L\'import controlla tutto prima di scrivere (un errore = nessuna modifica), registra ogni contenuto come revisione "import" e conserva tutte le traduzioni. Le pagine del sito non cambiano.</p>'
            . '<form method="post"><input type="hidden" name="csrf" value="' . $csrf . '">'
            . '<label>Password attuale <input type="password" name="current_password" autocomplete="current-password" required></label>'
            . '<label>Codice Authenticator attuale <input type="text" name="otp" autocomplete="one-time-code" inputmode="numeric" required></label>'
            . '<button type="submit" name="action" value="content_import">Importa i contenuti del sito</button></form>';
    });
};
