<?php
declare(strict_types=1);
/**
 * TPS Image Optimizer — indice delle foto e registro dei lavori (tabelle twc_p_tps_image_optimizer_*, nei backup del Core).
 * MySQL in produzione, SQLite nei test.
 */
final class TpsImgDb
{
    /** @param callable(string):string $table */
    public function __construct(public readonly PDO $pdo, private readonly mixed $table) {}

    public function t(string $name): string { return ($this->table)($name); }
    public function mysql(): bool { return $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'; }

    /** Migrazione 1: indice delle foto e registro dei lavori. */
    public static function migrate1(PDO $db, callable $table): void
    {
        $my = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $id = $my ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $end = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin' : '';
        $n = 'INT NOT NULL DEFAULT 0';
        $big = $my ? 'BIGINT NOT NULL DEFAULT 0' : 'INTEGER NOT NULL DEFAULT 0';
        $sql = [
            // area: media (editor), catalog (foto dei prodotti), site (file della build: solo controllo)
            'files' => "uh CHAR(40) NOT NULL PRIMARY KEY, area VARCHAR(10) NOT NULL, path VARCHAR(400) NOT NULL, width $n, height $n, bytes $big, mtime $big,"
                . " variants $n, var_bytes $big, typical $big, status VARCHAR(12) NOT NULL DEFAULT '', message VARCHAR(200) NOT NULL DEFAULT '', checked_at DATETIME NOT NULL",
            'runs' => "id $id, job VARCHAR(20) NOT NULL, started_at DATETIME NOT NULL, ok TINYINT NOT NULL, message VARCHAR(500) NOT NULL",
        ];
        foreach ($sql as $name => $cols) $db->exec('CREATE TABLE IF NOT EXISTS ' . $table($name) . " ($cols)$end");
        foreach (['files' => 'area, bytes', 'runs' => 'job, started_at'] as $name => $cols) {
            $t = $table($name);
            try { $db->exec($my ? "CREATE INDEX {$t}_i ON $t ($cols)" : "CREATE INDEX IF NOT EXISTS {$t}_i ON $t ($cols)"); }
            catch (PDOException) { /* già presente */ }
        }
    }

    /** @return list<array<string,mixed>> */
    public function rows(string $sql, array $p = []): array
    {
        $s = $this->pdo->prepare($sql); $s->execute($p);
        return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    public function one(string $sql, array $p = []): mixed
    {
        $s = $this->pdo->prepare($sql); $s->execute($p);
        return $s->fetchColumn();
    }

    public function exec(string $sql, array $p = []): int
    {
        $s = $this->pdo->prepare($sql); $s->execute($p);
        return $s->rowCount();
    }

    /** Inserisce o aggiorna la riga di una foto. */
    public function putFile(string $area, string $path, array $vals, string $now): void
    {
        $t = $this->t('files');
        $row = ['uh' => sha1($area . ':' . $path), 'area' => $area, 'path' => mb_substr($path, 0, 400)] + array_intersect_key($vals, array_flip(['width', 'height', 'bytes', 'mtime', 'variants', 'var_bytes', 'typical', 'status', 'message']))
            + ['checked_at' => $now];
        if (isset($row['message'])) $row['message'] = mb_substr((string)$row['message'], 0, 200);
        $cols = array_keys($row);
        $upd = array_values(array_diff($cols, ['uh']));
        $q = "INSERT INTO $t (" . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')'
            . ($this->mysql() ? ' ON DUPLICATE KEY UPDATE ' . implode(',', array_map(fn($c) => "$c=VALUES($c)", $upd))
                : ' ON CONFLICT(uh) DO UPDATE SET ' . implode(',', array_map(fn($c) => "$c=excluded.$c", $upd)));
        $this->pdo->prepare($q)->execute(array_values($row));
    }

    /** Toglie dall'indice le foto di un'area non più presenti. @param array<string,true> $seen uh viste */
    public function prune(string $area, array $seen): int
    {
        $n = 0;
        foreach ($this->rows('SELECT uh FROM ' . $this->t('files') . ' WHERE area=?', [$area]) as $r)
            if (!isset($seen[$r['uh']])) $n += $this->exec('DELETE FROM ' . $this->t('files') . ' WHERE uh=?', [$r['uh']]);
        return $n;
    }

    public function logRun(string $job, bool $ok, string $message, string $now): void
    {
        $this->exec('INSERT INTO ' . $this->t('runs') . ' (job,started_at,ok,message) VALUES (?,?,?,?)', [$job, $now, $ok ? 1 : 0, mb_substr($message, 0, 500)]);
        $keep = $this->one('SELECT id FROM ' . $this->t('runs') . ' ORDER BY id DESC LIMIT 1 OFFSET 199');
        if ($keep !== false) $this->exec('DELETE FROM ' . $this->t('runs') . ' WHERE id<?', [(int)$keep]);
    }
}
