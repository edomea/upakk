<?php
declare(strict_types=1);
/**
 * TPS Core, contenuti — comandi per la pubblicazione del sito (eseguiti sul server da backend/tools/content-run.php,
 * avviato dai workflow tramite cPanel: nessun indirizzo pubblico, nessun token in più). Era il plugin tps-content-editor.
 *
 *   sync    se c'è <privato>/content-sync.json (export dei Markdown del commit pubblicato) lo importa con il ponte
 *           (nuovi + aggiornamenti dei contenuti mai modificati nell'editor), poi scrive l'export
 *   export  scrive <privato>/content-export.json (0600): la sorgente della build Astro
 *   seed    (staging) importa <privato>/content-seed.json, i contenuti di produzione, nel database dello staging
 *   apply   applica <privato>/content-request.json (richiesta di Claude o di SEO Autopilot, vedi apply()) e scrive l'export
 *
 * Esito sull'ultima riga: "ESITO: OK" o "ESITO: ERRORE ...". Le tabelle le prepara il Core (contentMigrate): l'archivio è
 * sempre pronto, non esiste più lo stato "NON CONFIGURATO" del plugin.
 */
final class TpsContentCli
{
    /** Operazioni consentite a SEO Autopilot: solo SEO, osservazioni di visibilità e annullamento. */
    public const AUTOPILOT_OPS = ['seo', 'observe', 'rollback'];

    /**
     * Applica una richiesta dell'editor in un'unica transazione (un errore = nessuna modifica). Formato:
     *   {"author": "claude"|"autopilot", "note": "...", "publish": true|false, "ops": [ ... ]}
     *   {"op":"save", "type", "slug", "data", "body", "status"?: draft|published|scheduled, "publish_at"?: "AAAA-MM-GG HH:MM"}
     *   {"op":"translation", "type", "slug", "lang", "data", "body", "machine"?: bool, "reviewed"?: bool}
     *        kind/lang/source/source_hash li completa l'editor (impronta corrente dell'originale)
     *   {"op":"seo", "type", "slug", "lang"?: "en", "fields": {"title"?, "description"?}}
     *   {"op":"observe", "type", "slug", "lang", "kind": ranking|traffic|audit|change, "source", "on": "AAAA-MM-GG", "metrics": {...}, "note"?}
     *   {"op":"rename", "type", "from", "to"}
     *   {"op":"rollback", "type", "slug", "revision", "lang"?}
     *   {"op":"redirect", "type", "from", "to", "lang"?}  redirect 301 da un indirizzo che non è più un contenuto (lang vuota = tutte le lingue con lo slug italiano)
     * SEO Autopilot può usare solo seo, observe e rollback.
     * @return list<string>
     */
    public static function apply(TpsContentStore $store, mixed $req): array
    {
        if (!is_array($req) || !in_array($req['author'] ?? null, ['claude', 'autopilot'], true)) throw new InvalidArgumentException('autore non ammesso (claude o autopilot)');
        $ops = $req['ops'] ?? null;
        if (!is_array($ops) || !array_is_list($ops) || !$ops || count($ops) > 200) throw new InvalidArgumentException('operazioni mancanti o troppe');
        $author = $req['author'];
        $s = static fn(array $o, string $k): string => is_string($o[$k] ?? null) ? $o[$k] : throw new InvalidArgumentException("campo $k mancante");
        $out = [];
        $store->transaction(function () use ($store, $ops, $author, $s, &$out) {
            foreach ($ops as $i => $o) {
                $op = is_array($o) ? ($o['op'] ?? '') : '';
                if ($author === 'autopilot' && !in_array($op, self::AUTOPILOT_OPS, true)) throw new InvalidArgumentException("operazione $i ($op) non consentita a SEO Autopilot");
                $r = match ($op) {
                    'save' => $store->save($s($o, 'type'), $s($o, 'slug'), is_array($o['data'] ?? null) ? $o['data'] : [], (string)($o['body'] ?? ''), $author,
                        isset($o['status']) ? $s($o, 'status') : null, isset($o['publish_at']) ? $s($o, 'publish_at') : null),
                    'translation' => $store->saveTranslation($s($o, 'type'), $s($o, 'slug'), $s($o, 'lang'),
                        ['kind' => $o['type'], 'lang' => $o['lang'], 'source' => $o['slug'], 'source_hash' => $store->sourceHash($o['type'], $o['slug']),
                            'machine' => (bool)($o['machine'] ?? true), 'reviewed' => (bool)($o['reviewed'] ?? false)]
                        + (is_array($o['data'] ?? null) ? array_diff_key($o['data'], array_flip(['kind', 'lang', 'source', 'source_hash', 'machine', 'reviewed'])) : []),
                        (string)($o['body'] ?? ''), $author),
                    'seo' => $store->saveSeo($s($o, 'type'), $s($o, 'slug'), is_array($o['fields'] ?? null) ? $o['fields'] : [], $author, (string)($o['lang'] ?? '')),
                    'observe' => 'id ' . $store->recordSeo($s($o, 'type'), $s($o, 'slug'), $s($o, 'lang'), $s($o, 'kind'), $s($o, 'source'), $s($o, 'on'),
                        is_array($o['metrics'] ?? null) ? $o['metrics'] : [], $author, (string)($o['note'] ?? '')),
                    'rename' => (function () use ($store, $o, $s, $author) { $store->rename($s($o, 'type'), $s($o, 'from'), $s($o, 'to'), $author); return 'renamed'; })(),
                    'redirect' => $store->manualRedirect($s($o, 'type'), (string)($o['lang'] ?? ''), $s($o, 'from'), $s($o, 'to'), $author),
                    'rollback' => $store->rollback($s($o, 'type'), $s($o, 'slug'), (int)($o['revision'] ?? 0), $author, (string)($o['lang'] ?? '')),
                    default => throw new InvalidArgumentException("operazione $i sconosciuta: $op"),
                };
                $out[] = "op $i $op " . ($o['type'] ?? '') . '/' . ($o['slug'] ?? $o['from'] ?? '') . (isset($o['lang']) ? ' [' . $o['lang'] . ']' : '') . ": $r";
            }
        });
        return $out;
    }

    /** @return list<string> righe di output, l'ultima è l'esito */
    public static function run(PDO $pdo, string $privateDir, string $schemaDir, string $cmd): array
    {
        $out = [];
        if (!in_array($cmd, ['sync', 'export', 'apply', 'seed'], true)) return ['ESITO: ERRORE comando sconosciuto'];
        try {
            $store = contentStore($pdo, $schemaDir, dirname(realpath($schemaDir) ?: $schemaDir, 2) . '/media');
            $req = $privateDir . '/content-request.json';
            if ($cmd === 'apply') {
                if (!is_file($req) || is_link($req)) return ['ESITO: ERRORE nessuna richiesta'];
                $raw = (string)file_get_contents($req); @unlink($req);
                try { $out = self::apply($store, json_decode($raw, true, 64, JSON_THROW_ON_ERROR)); }
                catch (TpsContentInvalid $e) { return [...array_slice($e->errors, 0, 10), 'ESITO: ERRORE richiesta non valida: nessuna modifica']; }
                catch (InvalidArgumentException | JsonException $e) { return ['ESITO: ERRORE richiesta non valida: ' . mb_substr($e->getMessage(), 0, 200) . ' (nessuna modifica)']; }
            }
            // seed (solo staging): copia nel database dello staging i contenuti di produzione (<privato>/content-seed.json,
            // export di produzione portato dal workflow). Le parti modificate sullo staging e non ancora messe in produzione
            // restano intatte (TpsPromotion::seed); non cancella contenuti. Nessun export scritto: lo staging non lo usa.
            if ($cmd === 'seed') {
                $seed = $privateDir . '/content-seed.json';
                if (!is_file($seed) || is_link($seed)) return ['ESITO: ERRORE nessun contenuto da copiare'];
                $promo = new TpsPromotion($pdo, $store, dirname(realpath($schemaDir) ?: $schemaDir, 2) . '/media', $privateDir);
                $r = $promo->seed(json_decode((string)file_get_contents($seed), true, 64, JSON_THROW_ON_ERROR));
                @unlink($seed);
                if ($r['errors']) return [...array_slice($r['errors'], 0, 10), 'ESITO: ERRORE contenuti di produzione non validi: nessuna modifica'];
                return ["contenuti di produzione nello staging: {$r['created']} nuovi, {$r['updated']} aggiornati, {$r['unchanged']} invariati, " . count($r['kept']) . ' lasciati come sono (modificati sullo staging, da pubblicare su www)', 'ESITO: OK'];
            }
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
            $out[] = 'export: ' . json_encode($n) . ' checksum ' . $exp['checksum'] . ' modificati nell\'editor ' . $exp['edited'];
            $out[] = 'ESITO: OK';
        } catch (Throwable $e) {
            $out[] = 'ESITO: ERRORE ' . get_class($e) . ': ' . mb_substr($e->getMessage(), 0, 200);
        }
        return $out;
    }
}
