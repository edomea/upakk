<?php
declare(strict_types=1);
/**
 * TPS Social & Ads — collegamenti agli account (token cifrati), regole di spesa e registro delle operazioni.
 * Tabelle twc_p_tps_social_ads_* (MySQL in produzione, SQLite nei test), nei backup del Core.
 * I token sono cifrati (libsodium) con una chiave derivata dalla chiave d'istanza: mai in chiaro nel database, nei log o nel pannello.
 */
final class TpsSocialStore
{
    /** Regole di spesa predefinite (decisione del 08/12/2026; tetto del profilo Marketing da confermare dal titolare). */
    public const DEFAULT_POLICY = ['currency' => 'EUR', 'marketing_month_cents' => 10000, 'campaign_cents' => 5000, 'cpl_stop_cents' => 0];

    /** @var Closure():int */
    private Closure $clock;

    /** @param callable(string):string $table */
    public function __construct(public readonly PDO $pdo, private readonly mixed $table, private readonly string $key, ?callable $clock = null)
    {
        if (strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) throw new InvalidArgumentException('chiave dei token non valida');
        $this->clock = $clock !== null ? Closure::fromCallable($clock) : static fn(): int => time();
    }

    public function t(string $n): string { return ($this->table)($n); }
    private function mysql(): bool { return $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'; }
    public function now(): string { return gmdate('Y-m-d H:i:s', ($this->clock)()); }
    private function q(string $sql, array $p = []): PDOStatement { $s = $this->pdo->prepare($sql); $s->execute($p); return $s; }

    public static function migrate1(PDO $db, callable $table): void
    {
        $my = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $id = $my ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $end = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin' : '';
        $sql = [
            'connections' => "channel VARCHAR(20) NOT NULL PRIMARY KEY, fields VARCHAR(1000) NOT NULL, token_enc TEXT NOT NULL, token_hint VARCHAR(8) NOT NULL,"
                . " connected_by INT NULL, connected_at DATETIME NOT NULL, checked_at DATETIME NULL, last_error VARCHAR(300) NOT NULL DEFAULT ''",
            'settings' => 'name VARCHAR(40) NOT NULL PRIMARY KEY, value VARCHAR(200) NOT NULL',
            'audit' => "id $id, user_id INT NULL, action VARCHAR(30) NOT NULL, detail VARCHAR(300) NOT NULL DEFAULT '', at DATETIME NOT NULL",
        ];
        foreach ($sql as $name => $cols) $db->exec('CREATE TABLE IF NOT EXISTS ' . $table($name) . " ($cols)$end");
    }

    private function seal(string $plain): string
    {
        $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return 'v1:' . base64_encode($n . sodium_crypto_secretbox($plain, $n, $this->key));
    }
    private function unseal(string $sealed): string
    {
        $v = str_starts_with($sealed, 'v1:') ? base64_decode(substr($sealed, 3), true) : false;
        if ($v === false || strlen($v) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) throw new RuntimeException('token cifrato non valido');
        $p = sodium_crypto_secretbox_open(substr($v, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($v, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $this->key);
        if ($p === false) throw new RuntimeException('token non leggibile (chiave d\'istanza cambiata?): ricollegare il canale');
        return $p;
    }

    // ------------------------------------------------------------------ collegamenti

    public function connect(string $channel, array $fields, string $token, ?int $by): void
    {
        $f = TpsSocialChannels::validateFields($channel, $fields);
        $tok = TpsSocialChannels::validateToken($token);
        $t = $this->t('connections');
        $vals = [$channel, json_encode($f, JSON_UNESCAPED_SLASHES), $this->seal($tok), substr($tok, -4), $by, $this->now()];
        $this->q($this->mysql()
            ? "INSERT INTO $t (channel, fields, token_enc, token_hint, connected_by, connected_at, checked_at, last_error) VALUES (?,?,?,?,?,?,NULL,'') ON DUPLICATE KEY UPDATE fields=VALUES(fields), token_enc=VALUES(token_enc), token_hint=VALUES(token_hint), connected_by=VALUES(connected_by), connected_at=VALUES(connected_at), checked_at=NULL, last_error=''"
            : "INSERT INTO $t (channel, fields, token_enc, token_hint, connected_by, connected_at, checked_at, last_error) VALUES (?,?,?,?,?,?,NULL,'') ON CONFLICT(channel) DO UPDATE SET fields=excluded.fields, token_enc=excluded.token_enc, token_hint=excluded.token_hint, connected_by=excluded.connected_by, connected_at=excluded.connected_at, checked_at=NULL, last_error=''", $vals);
        $this->audit($by, 'connect', $channel . ' ' . json_encode($f, JSON_UNESCAPED_SLASHES));
    }

    public function disconnect(string $channel, ?int $by): bool
    {
        if (!isset(TpsSocialChannels::ALL[$channel])) throw new InvalidArgumentException('canale sconosciuto');
        $n = $this->q('DELETE FROM ' . $this->t('connections') . ' WHERE channel=?', [$channel])->rowCount();
        $this->audit($by, 'disconnect', $channel);
        return $n > 0;
    }

    /** Stato dei canali, senza token: per il pannello e il servizio social.channels. */
    public function channels(): array
    {
        $rows = [];
        foreach ($this->q('SELECT channel, fields, token_hint, connected_by, connected_at, checked_at, last_error FROM ' . $this->t('connections'))->fetchAll(PDO::FETCH_ASSOC) as $r) $rows[$r['channel']] = $r;
        $out = [];
        foreach (TpsSocialChannels::ALL as $id => $def) {
            $r = $rows[$id] ?? null;
            $out[$id] = ['label' => $def['label'], 'group' => $def['group'], 'phase' => $def['phase'], 'connected' => $r !== null,
                'fields' => $r ? (array)json_decode((string)$r['fields'], true) : [], 'token_hint' => $r ? '…' . $r['token_hint'] : '',
                'connected_by' => $r && $r['connected_by'] !== null ? (int)$r['connected_by'] : null, 'connected_at' => $r['connected_at'] ?? null,
                'checked_at' => $r['checked_at'] ?? null, 'last_error' => (string)($r['last_error'] ?? '')];
        }
        return $out;
    }

    /** Esito dell'ultima verifica del collegamento con le API del canale. */
    public function markChecked(string $channel, string $error): void
    {
        $this->q('UPDATE ' . $this->t('connections') . ' SET checked_at=?, last_error=? WHERE channel=?', [$this->now(), mb_substr($error, 0, 300), $channel]);
    }

    /** @return array<string,string> campi del collegamento (ID degli account), vuoto se non collegato */
    public function fields(string $channel): array
    {
        $v = $this->q('SELECT fields FROM ' . $this->t('connections') . ' WHERE channel=?', [$channel])->fetchColumn();
        return $v === false ? [] : (array)json_decode((string)$v, true);
    }

    /** Token in chiaro, solo per le chiamate alle API (mai mostrato nel pannello). */
    public function token(string $channel): ?string
    {
        $v = $this->q('SELECT token_enc FROM ' . $this->t('connections') . ' WHERE channel=?', [$channel])->fetchColumn();
        return $v === false ? null : $this->unseal((string)$v);
    }

    // ------------------------------------------------------------------ regole di spesa

    public function setting(string $name): ?string { $v = $this->q('SELECT value FROM ' . $this->t('settings') . ' WHERE name=?', [$name])->fetchColumn(); return $v === false ? null : (string)$v; }
    public function setSetting(string $name, string $value): void
    {
        $t = $this->t('settings');
        $this->q($this->mysql() ? "INSERT INTO $t (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value=VALUES(value)" : "INSERT INTO $t (name, value) VALUES (?, ?) ON CONFLICT(name) DO UPDATE SET value=excluded.value", [$name, $value]);
    }

    /** @return array{currency:string, marketing_month_cents:int, campaign_cents:int, cpl_stop_cents:int} */
    public function policy(): array
    {
        $p = self::DEFAULT_POLICY;
        foreach (['marketing_month_cents', 'campaign_cents', 'cpl_stop_cents'] as $k) { $v = $this->setting($k); if ($v !== null) $p[$k] = (int)$v; }
        return $p;
    }

    public function setPolicy(int $monthCents, int $campaignCents, int $cplStopCents, ?int $by): void
    {
        foreach (['tetto mensile' => $monthCents, 'tetto per campagna' => $campaignCents, 'stop per costo del lead' => $cplStopCents] as $label => $v)
            if ($v < 0 || $v > 100_000_000) throw new InvalidArgumentException($label . ': importo non valido');
        if ($campaignCents > $monthCents && $monthCents > 0) throw new InvalidArgumentException('il tetto per campagna non può superare il tetto mensile');
        $this->setSetting('marketing_month_cents', (string)$monthCents);
        $this->setSetting('campaign_cents', (string)$campaignCents);
        $this->setSetting('cpl_stop_cents', (string)$cplStopCents);
        $this->audit($by, 'policy', "mese $monthCents, campagna $campaignCents, stop CPL $cplStopCents (centesimi)");
    }

    /**
     * Può questo ruolo approvare una spesa di $amountCents, con $monthApprovedCents già approvati nel mese dal sito?
     * Amministratore operativo: sempre (con password + Authenticator). Altri ruoli con ads.spend.approve: entro i tetti
     * (il tetto per campagna vale sul totale della campagna $campaignTotalCents, il tetto mensile sull'importo nuovo).
     * @return array{ok:bool, reason:string}
     */
    public static function canApproveSpend(array $policy, string $role, bool $hasPermission, int $amountCents, int $monthApprovedCents, ?int $campaignTotalCents = null): array
    {
        if (!$hasPermission) return ['ok' => false, 'reason' => 'Il ruolo non può approvare spese pubblicitarie.'];
        if ($amountCents <= 0) return ['ok' => false, 'reason' => 'Importo non valido.'];
        if ($role === 'operational_admin') return ['ok' => true, 'reason' => ''];
        if (max($amountCents, (int)$campaignTotalCents) > $policy['campaign_cents']) return ['ok' => false, 'reason' => 'Oltre il tetto per campagna: serve l\'Amministratore operativo.'];
        if ($monthApprovedCents + $amountCents > $policy['marketing_month_cents']) return ['ok' => false, 'reason' => 'Oltre il tetto mensile del Marketing: serve l\'Amministratore operativo.'];
        return ['ok' => true, 'reason' => ''];
    }

    // ------------------------------------------------------------------ registro

    public function audit(?int $by, string $action, string $detail = ''): void
    {
        $this->q('INSERT INTO ' . $this->t('audit') . ' (user_id, action, detail, at) VALUES (?,?,?,?)', [$by, mb_substr($action, 0, 30), mb_substr($detail, 0, 300), $this->now()]);
    }
    public function auditLog(int $limit = 50): array { return $this->q('SELECT user_id, action, detail, at FROM ' . $this->t('audit') . ' ORDER BY id DESC LIMIT ' . max(1, min(500, $limit)))->fetchAll(PDO::FETCH_ASSOC); }
}
