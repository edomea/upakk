<?php
declare(strict_types=1);
/**
 * TPS Content Editor — comandi per la pubblicazione del sito (eseguiti sul server da backend/tools/content-run.php,
 * avviato dai workflow tramite cPanel: nessun indirizzo pubblico, nessun token in più).
 *
 *   sync    se c'è <privato>/content-sync.json (export dei Markdown del commit pubblicato) lo importa con il ponte
 *           (nuovi + aggiornamenti dei contenuti mai modificati nell'editor), poi scrive l'export
 *   export  scrive <privato>/content-export.json (0600): la sorgente della build Astro
 *
 * Esito sull'ultima riga: "ESITO: OK", "ESITO: NON CONFIGURATO ..." (plugin spento o database da aggiornare) o "ESITO: ERRORE ...".
 */
final class TpsCeCli
{
    public const PLUGIN = 'tps-content-editor';
    public const MIGRATIONS = 2;

    /** Stato del plugin nel runtime del Core: null = pronto, altrimenti il motivo. */
    public static function notReady(string $privateDir): ?string
    {
        $p = $privateDir . '/plugin-runtime.json';
        $s = is_file($p) && !is_link($p) ? json_decode((string)file_get_contents($p), true) : null;
        $st = is_array($s) ? ($s['plugins'][self::PLUGIN] ?? null) : null;
        if (!is_array($st) || empty($st['enabled']) || !empty($st['quarantined'])) return 'plugin non attivo';
        if ((int)($st['migrated'] ?? 0) < self::MIGRATIONS) return 'database del plugin da aggiornare (pannello: Plugin → Aggiorna database)';
        return null;
    }

    /** @return list<string> righe di output, l'ultima è l'esito */
    public static function run(PDO $pdo, string $privateDir, string $schemaDir, string $cmd): array
    {
        $out = [];
        if (!in_array($cmd, ['sync', 'export'], true)) return ['ESITO: ERRORE comando sconosciuto'];
        if (($why = self::notReady($privateDir)) !== null) return ["ESITO: NON CONFIGURATO $why"];
        try {
            $cfg = json_decode((string)file_get_contents($schemaDir . '/types.json'), true, 16, JSON_THROW_ON_ERROR);
            $store = new TpsCeStore($pdo, static fn(string $n): string => 'twc_p_tps_content_editor_' . $n, $schemaDir, $cfg['types']);
            $store->setLanguages($cfg['languages']['source'] ?? 'it', $cfg['languages']['targets'] ?? []);
            $sync = $privateDir . '/content-sync.json';
            if ($cmd === 'sync' && is_file($sync) && !is_link($sync)) {
                $r = $store->importBridge(json_decode((string)file_get_contents($sync), true, 64, JSON_THROW_ON_ERROR));
                @unlink($sync);
                if ($r['errors']) return [...array_slice($r['errors'], 0, 10), 'ESITO: ERRORE contenuti dei Markdown non validi: nessuna modifica'];
                $out[] = "ponte dai Markdown: {$r['created']} nuovi, {$r['updated']} aggiornati, {$r['unchanged']} invariati";
                foreach ($r['protected'] as $p) $out[] = "protetto (modificato nell'editor, Markdown ignorato): $p";
            }
            $exp = $store->export();
            $tmp = $privateDir . '/.content-export-' . bin2hex(random_bytes(6)) . '.tmp';
            if (file_put_contents($tmp, json_encode($exp, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)) === false) throw new RuntimeException('scrittura export');
            chmod($tmp, 0600);
            if (!rename($tmp, $privateDir . '/content-export.json')) { @unlink($tmp); throw new RuntimeException('scrittura export'); }
            $n = array_map('count', $exp['collections']);
            $out[] = 'export: ' . json_encode($n) . ' checksum ' . $exp['checksum'];
            $out[] = 'ESITO: OK';
        } catch (Throwable $e) {
            $out[] = 'ESITO: ERRORE ' . get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 200);
        }
        return $out;
    }
}
