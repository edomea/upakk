<?php
declare(strict_types=1);
/**
 * TPS Core — migrazione dei contenuti Staging → Live ("Metti in produzione"). Decisione del titolare del 04/12/2026.
 *
 * Lo staging NON si collega mai al database di produzione. Il passaggio avviene con un pacchetto in una cartella privata
 * condivisa dai due ambienti (<home>/<cartella privata>/transfer/, fuori dal sito):
 *   1. staging: propone solo ciò che è stato creato o modificato sullo staging e non ancora migrato (parte per parte:
 *      contenuto principale e ogni traduzione); chi lavora sceglie e prepara il pacchetto, con le foto e i video usati;
 *   2. produzione: il pannello di www mostra il pacchetto confrontato con ciò che è online (nuovo, aggiorna, modificato
 *      anche su www dopo l'ultima copia nello staging, identico); conferma con password e codice Authenticator;
 *      solo allora il database di produzione riceve le parti scelte, e nient'altro;
 *   3. produzione scrive una ricevuta; lo staging la legge e non ripropone più le parti migrate.
 * La copia www → staging (seed) non sovrascrive le parti modificate sullo staging e non ancora migrate.
 */

final class TpsPromotion
{
    public const FORMAT = 'tps-promotion';
    private const MEDIA_EXT = ['jpg', 'jpeg', 'png', 'webp', 'mp4', 'webm'];
    private const MAX_FILE = 200 * 1024 * 1024;

    public function __construct(private readonly PDO $db, private readonly TpsContentStore $store, private readonly string $transferDir,
        private readonly string $mediaDir, private readonly string $privateDir, private readonly ?Closure $clock = null) {}

    private function t(string $n): string { return contentTable($n); }
    private function now(): string { return gmdate('Y-m-d H:i:s', $this->clock ? ($this->clock)() : time()); }

    /** Tabella dello staging con l'impronta di ogni parte già migrata. Idempotente. */
    public static function migrate(PDO $db): void
    {
        $end = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin' : '';
        $db->exec('CREATE TABLE IF NOT EXISTS ' . contentTable('promoted') . " (type VARCHAR(40) NOT NULL, slug VARCHAR(190) NOT NULL, lang VARCHAR(8) NOT NULL,
            fingerprint CHAR(64) NOT NULL, promoted_at DATETIME NOT NULL, promoted_by VARCHAR(80) NOT NULL, PRIMARY KEY (type, slug, lang))$end");
    }

    /** Impronta del contenuto principale: dati, testo, stato e programmazione (cambiare solo lo stato è una modifica). */
    public static function mainFingerprint(string $hash, string $status, ?string $publishAt): string { return hash('sha256', $hash . '|' . $status . '|' . (string)$publishAt); }

    // ------------------------------------------------------------------ cartella condivisa

    private function dir(string $sub): string
    {
        $d = rtrim($this->transferDir, '/') . ($sub !== '' ? '/' . $sub : '');
        if (!is_dir($d) && !@mkdir($d, 0700, true) && !is_dir($d)) throw new RuntimeException('cartella di trasferimento non disponibile');
        if (is_link($d)) throw new RuntimeException('cartella di trasferimento non valida');
        return $d;
    }
    private function packageDir(): string { return rtrim($this->transferDir, '/') . '/staging-to-production'; }

    private static function writeJson(string $file, array $data): void
    {
        $tmp = dirname($file) . '/.' . basename($file) . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)) === false) throw new RuntimeException('scrittura non riuscita');
        @chmod($tmp, 0600);
        if (!@rename($tmp, $file)) { @unlink($tmp); throw new RuntimeException('scrittura non riuscita'); }
    }

    private static function readJson(string $file): ?array
    {
        if (!is_file($file) || is_link($file)) return null;
        $j = json_decode((string)file_get_contents($file), true, 64);
        return is_array($j) ? $j : null;
    }

    private static function rmTree(string $dir): void
    {
        if (!file_exists($dir) && !is_link($dir)) return;
        if (!is_dir($dir) || is_link($dir)) { unlink($dir); return; }
        foreach (scandir($dir) ?: [] as $f) if ($f !== '.' && $f !== '..') self::rmTree("$dir/$f");
        rmdir($dir);
    }

    // ------------------------------------------------------------------ staging: cosa migrare

    /** @return array<string,string> "tipo/slug/lingua" → impronta migrata */
    private function promoted(): array
    {
        self::migrate($this->db);
        $out = [];
        foreach ($this->db->query('SELECT type,slug,lang,fingerprint FROM ' . $this->t('promoted'))->fetchAll(PDO::FETCH_ASSOC) as $r) $out["{$r['type']}/{$r['slug']}/{$r['lang']}"] = $r['fingerprint'];
        return $out;
    }

    /** Traduzioni con autore e data dell'ultima modifica. @return list<array> */
    private function translationRows(?string $type = null, ?string $slug = null): array
    {
        $sql = 'SELECT c.type,c.slug,i.lang,i.data_json,i.body,i.hash,i.updated_at,i.updated_by FROM ' . $this->t('i18n') . ' i JOIN ' . $this->t('content') . ' c ON c.id=i.content_id';
        $args = [];
        if ($type !== null) { $sql .= ' WHERE c.type=? AND c.slug=?'; $args = [$type, $slug]; }
        $q = $this->db->prepare($sql . ' ORDER BY c.type,c.slug,i.lang');
        $q->execute($args);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Contenuti con parti create o modificate sullo staging e non ancora migrate. Le parti copiate da www (autore "import")
     * e quelle già migrate senza modifiche successive non si propongono.
     * @return list<array{key:string,type:string,slug:string,title:string,parts:list<array{lang:string,updated_at:string,updated_by:string}>,new:bool}>
     */
    public function candidates(): array
    {
        $this->consumeReceipts();
        $done = $this->promoted();
        $out = [];
        foreach ($this->types() as $type) foreach ($this->store->list($type) as $c) {
            $fp = self::mainFingerprint($c['hash'], $c['status'], $c['publish_at']);
            if ($c['updated_by'] !== 'import' && ($done["$type/{$c['slug']}/"] ?? null) !== $fp)
                $out["$type/{$c['slug']}"]['parts'][] = ['lang' => '', 'updated_at' => $c['updated_at'], 'updated_by' => $c['updated_by']];
        }
        foreach ($this->translationRows() as $r) {
            if (!in_array($r['type'], $this->types(), true)) continue;
            if ($r['updated_by'] !== 'import' && ($done["{$r['type']}/{$r['slug']}/{$r['lang']}"] ?? null) !== $r['hash'])
                $out["{$r['type']}/{$r['slug']}"]['parts'][] = ['lang' => $r['lang'], 'updated_at' => $r['updated_at'], 'updated_by' => $r['updated_by']];
        }
        $list = [];
        foreach ($out as $key => $x) {
            [$type, $slug] = explode('/', $key, 2);
            $c = $this->store->get($type, $slug);
            if (!$c) continue;
            $everDone = (bool)array_filter(array_keys($done), fn($k) => str_starts_with($k, "$key/"));
            $list[] = ['key' => $key, 'type' => $type, 'slug' => $slug, 'title' => (string)($c['data']['title'] ?? $slug), 'status' => $c['status'],
                'parts' => $x['parts'], 'new' => !$everDone && $c['created_by'] !== 'import'];
        }
        usort($list, fn($a, $b) => strcmp(max(array_column($b['parts'], 'updated_at')), max(array_column($a['parts'], 'updated_at'))) ?: strcmp($a['key'], $b['key']));
        return $list;
    }

    private function types(): array { return $this->store->types(); }

    /** Foto e video dello staging usati da dati e traduzioni (per id o per indirizzo /media/…). @return list<array> */
    private function mediaUsed(array $values): array
    {
        $strings = [];
        array_walk_recursive($values, function ($v) use (&$strings) { if (is_string($v) && strlen($v) < 300) $strings[$v] = true; });
        $out = [];
        foreach ($this->store->listMedia() as $m) if (isset($strings[$m['id']]) || isset($strings[$m['src']])) $out[$m['id']] = $m;
        return array_values($out);
    }

    /** Pacchetto in attesa di conferma su www (o null). */
    public function pending(): ?array
    {
        $p = self::readJson($this->packageDir() . '/package.json');
        return $p && ($p['format'] ?? '') === self::FORMAT ? $p : null;
    }

    /**
     * Prepara il pacchetto con i contenuti scelti (solo le parti da migrare). Sostituisce un pacchetto non ancora confermato.
     * @param list<string> $keys "tipo/slug"
     */
    public function prepare(array $keys, string $by): array
    {
        $cands = array_column($this->candidates(), null, 'key');
        $keys = array_values(array_unique(array_filter($keys, fn($k) => is_string($k) && isset($cands[$k]))));
        if (!$keys) throw new InvalidArgumentException('nessun contenuto scelto fra quelli da migrare');
        $items = []; $media = [];
        foreach ($keys as $key) {
            [$type, $slug] = explode('/', $key, 2);
            $c = $this->store->get($type, $slug);
            $langs = array_column($cands[$key]['parts'], 'lang');
            $item = ['type' => $type, 'slug' => $slug, 'title' => $cands[$key]['title'], 'main' => null, 'translations' => []];
            $values = [];
            if (in_array('', $langs, true)) {
                $item['main'] = ['status' => $c['status'], 'publish_at' => $c['publish_at'], 'data' => $c['data'], 'body' => $c['body'], 'source_hash' => $c['source_hash'],
                    'fingerprint' => self::mainFingerprint($c['hash'], $c['status'], $c['publish_at'])];
                $values[] = $c['data'];
            }
            foreach ($this->translationRows($type, $slug) as $r) {
                if (!in_array($r['lang'], $langs, true)) continue;
                $d = json_decode($r['data_json'], true, 64, JSON_THROW_ON_ERROR);
                $item['translations'][] = ['lang' => $r['lang'], 'data' => $d, 'body' => $r['body'], 'fingerprint' => $r['hash']];
                $values[] = $d;
            }
            foreach ($this->mediaUsed($values) as $m) { $media[$m['id']] = $m; $item['media'][] = $m['id']; }
            $items[] = $item;
        }
        // cartella temporanea, poi rinomina: www vede sempre un pacchetto completo
        $base = $this->dir('');
        $tmp = $base . '/.pacchetto-' . bin2hex(random_bytes(6));
        if (!@mkdir($tmp . '/files', 0700, true)) throw new RuntimeException('cartella del pacchetto non creata');
        try {
            $files = [];
            foreach ($media as $id => $m) {
                $src = $this->mediaDir . substr($m['src'], strlen('/media'));
                if (!is_file($src) || is_link($src)) throw new RuntimeException("file mancante sullo staging: {$m['src']}");
                $ext = strtolower(pathinfo($m['src'], PATHINFO_EXTENSION));
                if (!in_array($ext, self::MEDIA_EXT, true)) throw new RuntimeException("tipo di file non ammesso: {$m['src']}");
                $sha = hash_file('sha256', $src);
                if (!copy($src, "$tmp/files/$sha.$ext")) throw new RuntimeException("copia non riuscita: {$m['src']}");
                $files[] = ['id' => $id, 'kind' => $m['kind'], 'src' => $m['src'], 'alt' => $m['alt'], 'author' => (string)$m['author'], 'license' => (string)$m['license'],
                    'file' => "files/$sha.$ext", 'sha256' => $sha, 'bytes' => filesize($src)];
            }
            $seed = self::readJson(contentDataDir($this->privateDir) . '/seeded-at.json');
            $pkg = ['format' => self::FORMAT, 'version' => 1, 'id' => gmdate('YmdHis') . '-' . bin2hex(random_bytes(4)), 'prepared_at' => $this->now(), 'prepared_by' => $by,
                'seeded_at' => $seed['at'] ?? null, 'items' => $items, 'media' => $files];
            self::writeJson("$tmp/package.json", $pkg);
            self::rmTree($this->packageDir());
            if (!@rename($tmp, $this->packageDir())) throw new RuntimeException('pacchetto non salvato');
        } catch (Throwable $e) { self::rmTree($tmp); throw $e; }
        return $pkg;
    }

    public function cancel(): void { self::rmTree($this->packageDir()); }

    /** Ricevute di www: le parti migrate non si propongono più. @return int contenuti segnati come migrati */
    public function consumeReceipts(): int
    {
        $dir = rtrim($this->transferDir, '/') . '/production-receipts';
        if (!is_dir($dir)) return 0;
        self::migrate($this->db);
        $n = 0;
        foreach (glob($dir . '/*.json') ?: [] as $f) {
            $r = self::readJson($f);
            foreach ((array)($r['items'] ?? []) as $it) {
                foreach ((array)($it['parts'] ?? []) as $lang => $fp) {
                    if (!is_string($fp) || !preg_match('/^[a-f0-9]{64}$/D', $fp)) continue;
                    $lang = (string)$lang === '_' ? '' : (string)$lang;
                    $this->db->prepare('DELETE FROM ' . $this->t('promoted') . ' WHERE type=? AND slug=? AND lang=?')->execute([(string)$it['type'], (string)$it['slug'], $lang]);
                    $this->db->prepare('INSERT INTO ' . $this->t('promoted') . ' (type,slug,lang,fingerprint,promoted_at,promoted_by) VALUES (?,?,?,?,?,?)')
                        ->execute([(string)$it['type'], (string)$it['slug'], $lang, $fp, (string)($r['applied_at'] ?? $this->now()), substr((string)($r['applied_by'] ?? 'www'), 0, 80)]);
                }
                $n++;
            }
            $last = ['applied_at' => $r['applied_at'] ?? null, 'applied_by' => $r['applied_by'] ?? null, 'count' => count((array)($r['items'] ?? []))];
            self::writeJson(contentDataDir($this->privateDir) . '/last-promotion.json', $last);
            @unlink($f);
        }
        return $n;
    }

    public function lastPromotion(): ?array { return self::readJson(contentDataDir($this->privateDir) . '/last-promotion.json'); }

    /**
     * Copia www → staging senza perdere il lavoro dello staging: le parti modificate sullo staging e non ancora migrate restano;
     * tutto il resto prende la versione di produzione. Registra l'ora della copia (serve a www per riconoscere i conflitti).
     */
    public function seed(array $export): array
    {
        TpsContentStore::checkExport($export);
        $this->consumeReceipts();
        $keepMain = []; $keepTr = [];
        foreach ($this->candidates() as $c) foreach ($c['parts'] as $p) $p['lang'] === '' ? $keepMain[$c['key']] = true : $keepTr["{$c['key']}/{$p['lang']}"] = true;
        $col = $export['collections']; $kept = [];
        foreach ($this->types() as $type) $col[$type] = array_values(array_filter($col[$type] ?? [], function ($e) use ($type, $keepMain, &$kept) {
            if (!isset($keepMain["$type/" . ($e['id'] ?? '')])) return true;
            $kept[] = "$type/{$e['id']}"; return false;
        }));
        $col['translations'] = array_values(array_filter($col['translations'] ?? [], function ($e) use ($keepTr, &$kept) {
            $d = $e['data'] ?? [];
            if (!isset($keepTr[($d['kind'] ?? '') . '/' . ($d['source'] ?? '') . '/' . ($d['lang'] ?? '')])) return true;
            $kept[] = 'translations/' . ($e['id'] ?? ''); return false;
        }));
        $f = ['format' => $export['format'], 'version' => $export['version'], 'collections' => $col, 'checksum' => hash('sha256', TpsContentStore::canonical($col))];
        $r = $this->store->import($f, 'import');
        if (!$r['errors']) self::writeJson(contentDataDir($this->privateDir) . '/seeded-at.json', ['at' => $this->now()]);
        return $r + ['kept' => $kept];
    }

    // ------------------------------------------------------------------ produzione: controllo e conferma

    /**
     * Pacchetto confrontato con il database di produzione (solo lettura).
     * Stato di ogni contenuto: new (non c'è su www), update, conflict (su www modificato dopo l'ultima copia nello staging),
     * same (già identico), blocked (dati o file non validi). @return ?array
     */
    public function review(): ?array
    {
        $pkg = $this->pending();
        if (!$pkg) return null;
        $mediaById = array_column((array)($pkg['media'] ?? []), null, 'id');
        $prodMedia = array_column($this->store->listMedia(), null, 'id');
        $seeded = is_string($pkg['seeded_at'] ?? null) ? $pkg['seeded_at'] : null;
        foreach ($pkg['items'] as $i => $it) {
            $type = (string)($it['type'] ?? ''); $slug = (string)($it['slug'] ?? '');
            $problems = [];
            if (!in_array($type, $this->types(), true)) $problems[] = 'tipo sconosciuto';
            $c = $problems ? null : $this->store->get($type, $slug);
            $changes = []; $conflict = false;
            if (!empty($it['main'])) {
                $m = $it['main'];
                $fp = TpsContentStore::hash((array)$m['data'], (string)$m['body']);
                $same = $c && self::mainFingerprint($c['hash'], $c['status'], $c['publish_at']) === self::mainFingerprint($fp, (string)$m['status'], $m['publish_at']);
                if (!$same) $changes[] = $c ? 'testo e dati' : 'nuovo';
                if ($c && !$same && $seeded && $c['updated_at'] > $seeded && $c['updated_by'] !== 'import') $conflict = true;
            } elseif (!$c) $problems[] = 'il contenuto principale non è su www e non è nel pacchetto';
            foreach ((array)($it['translations'] ?? []) as $t) {
                $cur = $c ? $this->store->translation($type, $slug, (string)$t['lang']) : null;
                if ($cur && $cur['hash'] === TpsContentStore::hash((array)$t['data'], (string)$t['body'])) continue;
                $changes[] = 'traduzione ' . strtoupper((string)$t['lang']);
                if ($cur && $seeded) {
                    $q = $this->db->prepare('SELECT i.updated_at,i.updated_by FROM ' . $this->t('i18n') . ' i JOIN ' . $this->t('content') . ' c ON c.id=i.content_id WHERE c.type=? AND c.slug=? AND i.lang=?');
                    $q->execute([$type, $slug, $t['lang']]); $row = $q->fetch(PDO::FETCH_ASSOC);
                    if ($row && $row['updated_at'] > $seeded && $row['updated_by'] !== 'import') $conflict = true;
                }
            }
            foreach ((array)($it['media'] ?? []) as $mid) {
                $m = $mediaById[$mid] ?? null;
                if (!$m) { $problems[] = "file $mid mancante nel pacchetto"; continue; }
                if (isset($prodMedia[$mid]) && $prodMedia[$mid]['src'] !== $m['src']) $problems[] = "su www il nome \"$mid\" è già usato da un altro file";
            }
            $pkg['items'][$i]['state'] = $problems ? 'blocked' : (!$changes ? 'same' : (!$c ? 'new' : ($conflict ? 'conflict' : 'update')));
            $pkg['items'][$i]['changes'] = $changes;
            $pkg['items'][$i]['problems'] = $problems;
            $pkg['items'][$i]['key'] = "$type/$slug";
        }
        return $pkg;
    }

    /**
     * Mette in produzione i contenuti scelti del pacchetto. Scrive solo le parti del pacchetto (mai altri contenuti), copia i
     * file nuovi in /media/, scrive le pagine (o chiede la pubblicazione), lascia la ricevuta allo staging e chiude il pacchetto.
     * @param list<string> $keys "tipo/slug"
     */
    public function apply(array $keys, string $by, ?TpsPagePublisher $pages): array
    {
        $pkg = $this->review() ?? throw new RuntimeException('nessun pacchetto in attesa dallo staging');
        $chosen = [];
        foreach ($pkg['items'] as $it) if (in_array($it['key'], $keys, true) && in_array($it['state'], ['new', 'update', 'conflict', 'same'], true)) $chosen[] = $it;
        if (!$chosen) throw new InvalidArgumentException('nessun contenuto scelto');
        $mediaById = array_column((array)$pkg['media'], null, 'id');
        $prodMedia = array_column($this->store->listMedia(), null, 'id');
        // 1. file: copiati in /media/ prima dei dati (un contenuto non deve mai puntare a un file assente)
        $copied = [];
        foreach ($chosen as $it) foreach ((array)($it['media'] ?? []) as $mid) {
            if (isset($prodMedia[$mid]) || isset($copied[$mid])) continue;
            $m = $mediaById[$mid];
            $src = $this->packageDir() . '/' . $m['file'];
            if (!preg_match('~^files/[a-f0-9]{64}\.(jpg|jpeg|png|webp|mp4|webm)$~D', (string)$m['file']) || !is_file($src) || is_link($src)) throw new RuntimeException("file $mid non valido nel pacchetto");
            if (filesize($src) > self::MAX_FILE || hash_file('sha256', $src) !== $m['sha256']) throw new RuntimeException("file $mid alterato nel pacchetto");
            if (!preg_match('~^/media/[a-z0-9][a-z0-9/_.-]{1,180}$~D', (string)$m['src']) || str_contains($m['src'], '..') || strtolower(pathinfo($m['src'], PATHINFO_EXTENSION)) !== pathinfo($m['file'], PATHINFO_EXTENSION))
                throw new RuntimeException("percorso del file $mid non valido");
            $dest = $this->mediaDir . substr($m['src'], strlen('/media'));
            if (is_file($dest) && hash_file('sha256', $dest) !== $m['sha256']) throw new RuntimeException("su www esiste già un file diverso in {$m['src']}");
            if (!is_dir(dirname($dest)) && !@mkdir(dirname($dest), 0755, true)) throw new RuntimeException('cartella dei file non creata');
            if (!is_file($dest) && !copy($src, $dest)) throw new RuntimeException("copia del file $mid non riuscita");
            @chmod($dest, 0644);
            $copied[$mid] = $m;
        }
        // 2. dati: tutto o niente
        $receipt = [];
        $this->store->transaction(function () use ($chosen, $copied, $by, &$receipt) {
            foreach ($copied as $mid => $m) $this->store->addMedia($mid, (string)$m['kind'], (string)$m['src'], (string)$m['alt'], (string)$m['author'], (string)$m['license'], $by);
            foreach ($chosen as $it) {
                $parts = [];
                if (!empty($it['main'])) {
                    $m = $it['main'];
                    $this->store->save($it['type'], $it['slug'], (array)$m['data'], (string)$m['body'], $by, (string)$m['status'], $m['publish_at'] ?? null, 'promote');
                    $parts['_'] = (string)$m['fingerprint'];
                }
                foreach ((array)$it['translations'] as $t) {
                    $this->store->saveTranslation($it['type'], $it['slug'], (string)$t['lang'], (array)$t['data'], (string)$t['body'], $by, 'promote');
                    $parts[(string)$t['lang']] = (string)$t['fingerprint'];
                }
                $receipt[] = ['type' => $it['type'], 'slug' => $it['slug'], 'parts' => $parts];
            }
        });
        // 3. pagine: scritte dal Core per i tipi accesi, gli altri con la pubblicazione via GitHub
        $github = false; $notes = [];
        foreach ($chosen as $it) {
            if ($pages?->handles($it['type'])) {
                try { $pages->publish($it['type'], $it['slug']); }
                catch (Throwable $e) { error_log("TPS migrazione pagine {$it['key']}: " . $e->getMessage()); $github = true; }
            } else $github = true;
        }
        if ($github) contentRequestPublish($this->privateDir, $by, true);
        // 4. ricevuta per lo staging, pacchetto chiuso
        $rdir = $this->dir('production-receipts');
        self::writeJson("$rdir/{$pkg['id']}.json", ['package' => $pkg['id'], 'applied_at' => $this->now(), 'applied_by' => $by, 'items' => $receipt]);
        $this->cancel();
        return ['count' => count($chosen), 'media' => count($copied), 'github' => $github, 'titles' => array_column($chosen, 'title'), 'skipped' => count($pkg['items']) - count($chosen)];
    }
}

/** Migrazione Staging → Live per l'ambiente corrente. $privateDir: cartella privata dell'ambiente. */
function contentPromotion(PDO $pdo, string $privateDir): TpsPromotion
{
    $store = contentStore($pdo);
    return new TpsPromotion($pdo, $store, dirname(rtrim($privateDir, '/')) . '/transfer', contentMediaDir(), $privateDir);
}
