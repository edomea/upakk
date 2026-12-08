<?php
declare(strict_types=1);
/**
 * TPS CRM (Trasys CRM System, TCRM) — archivio di contatti, consensi, lead, attività e compiti.
 * Tabelle twc_p_tps_crm_* (MySQL in produzione, SQLite nei test), incluse nei backup del Core.
 *
 * Protezione dei dati (roadmap e-commerce §3, progetto Social/Ads/TCRM §5):
 *  - nome, email, telefono e testi delle note sono cifrati (libsodium secretbox) con una chiave derivata dalla chiave d'istanza;
 *  - email e telefono hanno anche un'impronta HMAC per deduplicare e cercare senza dati in chiaro;
 *  - nessuna categoria particolare di dati: le note avvisano di non scriverne;
 *  - ogni apertura di una scheda e ogni esportazione restano nel registro degli accessi;
 *  - i lead non convertiti e fermi oltre il periodo di conservazione vengono resi anonimi (cron giornaliero).
 * Predisposizione TMP: store_id, seller_id, canale e UUID su contatti e lead.
 */
final class TpsCrm
{
    public const STAGES = ['new' => 'Nuovo', 'contacted' => 'Contattato', 'qualified' => 'Qualificato', 'customer' => 'Cliente', 'lost' => 'Perso'];
    public const OPEN_STAGES = ['new', 'contacted', 'qualified'];
    public const SOURCES = [
        'manual' => 'Inserimento manuale', 'site_form' => 'Modulo del sito', 'newsletter' => 'Newsletter',
        'meta_lead_ads' => 'Meta Lead Ads', 'tiktok_lead' => 'TikTok Lead Generation', 'ctwa' => 'Annuncio Click-to-WhatsApp',
        'whatsapp' => 'Messaggio WhatsApp', 'instagram_dm' => 'Messaggio Instagram', 'messenger' => 'Messenger',
        'store' => 'Negozio', 'commerce' => 'E-commerce', 'import' => 'Importazione',
    ];
    public const PURPOSES = [
        'newsletter' => 'Newsletter via email',
        'whatsapp' => 'Messaggi promozionali su WhatsApp',
        'marketing' => 'Offerte e comunicazioni commerciali',
        'profiling' => 'Profilazione e pubblici pubblicitari',
    ];
    public const ACTIVITY = ['note' => 'Nota', 'message' => 'Messaggio', 'email' => 'Email', 'call' => 'Chiamata', 'order' => 'Ordine', 'stage' => 'Fase', 'system' => 'Sistema', 'task' => 'Compito', 'consent' => 'Consenso'];
    public const DEFAULT_RETENTION_DAYS = 365;

    private string $hkey;
    /** @var Closure():int */
    private Closure $clock;

    /** @param callable(string):string $table */
    public function __construct(public readonly PDO $pdo, private readonly mixed $table, private readonly string $key, ?callable $clock = null)
    {
        if (strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) throw new InvalidArgumentException('chiave del CRM non valida');
        $this->hkey = hash_hkdf('sha256', $key, 32, 'tps-crm:lookup');
        $this->clock = $clock !== null ? Closure::fromCallable($clock) : static fn(): int => time();
    }

    public function t(string $name): string { return ($this->table)($name); }
    private function mysql(): bool { return $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'; }
    public function now(): string { return gmdate('Y-m-d H:i:s', ($this->clock)()); }

    // ------------------------------------------------------------------ schema

    /** Migrazione 1: contatti, consensi, lead, attività, compiti, registro degli accessi, impostazioni. */
    public static function migrate1(PDO $db, callable $table): void
    {
        $my = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $id = $my ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $ref = $my ? 'BIGINT UNSIGNED' : 'INTEGER';
        $end = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin' : '';
        $sql = [
            'contacts' => "id $id, uuid CHAR(36) NOT NULL, email_hash CHAR(64) NULL, phone_hash CHAR(64) NULL, name_enc TEXT NULL, email_enc TEXT NULL, phone_enc TEXT NULL,"
                . " lang VARCHAR(8) NOT NULL DEFAULT '', country CHAR(2) NOT NULL DEFAULT '', store_id INT NOT NULL DEFAULT 0, seller_id INT NOT NULL DEFAULT 0,"
                . " created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, anonymized_at DATETIME NULL",
            'consents' => "id $id, contact_id $ref NOT NULL, purpose VARCHAR(20) NOT NULL, granted TINYINT NOT NULL, text_version VARCHAR(40) NOT NULL DEFAULT '',"
                . " source VARCHAR(30) NOT NULL DEFAULT '', by_user INT NULL, at DATETIME NOT NULL",
            'leads' => "id $id, uuid CHAR(36) NOT NULL, contact_id $ref NOT NULL, source VARCHAR(30) NOT NULL, external_id VARCHAR(120) NULL, channel VARCHAR(20) NOT NULL DEFAULT '',"
                . " campaign VARCHAR(120) NOT NULL DEFAULT '', utm_source VARCHAR(80) NOT NULL DEFAULT '', utm_medium VARCHAR(80) NOT NULL DEFAULT '', utm_campaign VARCHAR(80) NOT NULL DEFAULT '',"
                . " stage VARCHAR(16) NOT NULL DEFAULT 'new', score INT NOT NULL DEFAULT 0, owner_id INT NULL, store_id INT NOT NULL DEFAULT 0, seller_id INT NOT NULL DEFAULT 0,"
                . " lost_reason VARCHAR(120) NOT NULL DEFAULT '', created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, last_activity_at DATETIME NOT NULL, closed_at DATETIME NULL",
            'activities' => "id $id, lead_id $ref NULL, contact_id $ref NOT NULL, kind VARCHAR(16) NOT NULL, body_enc TEXT NULL, meta VARCHAR(500) NOT NULL DEFAULT '', by_user INT NULL, at DATETIME NOT NULL",
            'tasks' => "id $id, lead_id $ref NOT NULL, title VARCHAR(160) NOT NULL, due_at DATETIME NULL, owner_id INT NULL, created_by INT NULL, created_at DATETIME NOT NULL, done_at DATETIME NULL",
            'access_log' => "id $id, user_id INT NOT NULL, action VARCHAR(20) NOT NULL, target VARCHAR(60) NOT NULL, reason VARCHAR(200) NOT NULL DEFAULT '', at DATETIME NOT NULL",
            'settings' => 'name VARCHAR(40) NOT NULL PRIMARY KEY, value VARCHAR(200) NOT NULL',
        ];
        foreach ($sql as $name => $cols) $db->exec('CREATE TABLE IF NOT EXISTS ' . $table($name) . " ($cols)$end");
        $idx = [
            ['contacts', 'u1', 'uuid', true], ['contacts', 'e', 'email_hash', false], ['contacts', 'p', 'phone_hash', false],
            ['consents', 'c', 'contact_id, purpose', false],
            ['leads', 'u1', 'uuid', true], ['leads', 'x1', 'source, external_id', true], ['leads', 's', 'stage, last_activity_at', false], ['leads', 'c', 'contact_id', false], ['leads', 'o', 'owner_id', false],
            ['activities', 'l', 'lead_id, at', false], ['activities', 'c', 'contact_id', false],
            ['tasks', 'l', 'lead_id', false], ['tasks', 'o', 'owner_id, done_at', false],
            ['access_log', 'a', 'at', false],
        ];
        foreach ($idx as [$tname, $suffix, $cols, $unique]) {
            $t = $table($tname);
            $u = $unique ? 'UNIQUE ' : '';
            try { $db->exec($my ? "CREATE {$u}INDEX {$t}_{$suffix} ON $t ($cols)" : "CREATE {$u}INDEX IF NOT EXISTS {$t}_{$suffix} ON $t ($cols)"); }
            catch (PDOException) { /* già presente */ }
        }
    }

    // ------------------------------------------------------------------ utilità

    private function q(string $sql, array $p = []): PDOStatement { $s = $this->pdo->prepare($sql); $s->execute($p); return $s; }
    private function rows(string $sql, array $p = []): array { return $this->q($sql, $p)->fetchAll(PDO::FETCH_ASSOC); }
    private function row(string $sql, array $p = []): ?array { $r = $this->q($sql, $p)->fetch(PDO::FETCH_ASSOC); return $r === false ? null : $r; }

    private function seal(?string $plain): ?string
    {
        if ($plain === null || $plain === '') return null;
        $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return 'v1:' . base64_encode($n . sodium_crypto_secretbox($plain, $n, $this->key));
    }
    private function unseal(?string $sealed): string
    {
        if ($sealed === null || $sealed === '') return '';
        if (!str_starts_with($sealed, 'v1:')) throw new RuntimeException('dato cifrato non riconosciuto');
        $v = base64_decode(substr($sealed, 3), true);
        if ($v === false || strlen($v) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) throw new RuntimeException('dato cifrato non valido');
        $p = sodium_crypto_secretbox_open(substr($v, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($v, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $this->key);
        if ($p === false) throw new RuntimeException('dato cifrato non leggibile (chiave diversa?)');
        return $p;
    }
    private function lookupHash(string $kind, string $normalized): string { return hash_hmac('sha256', $kind . ':' . $normalized, $this->hkey); }

    public static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    public static function normEmail(string $email): ?string
    {
        $e = mb_strtolower(trim($email));
        return $e !== '' && strlen($e) <= 254 && filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : null;
    }

    /** Telefono: cifre con eventuale + iniziale (E.164 consigliato), 6–15 cifre. "00" iniziale diventa "+". */
    public static function normPhone(string $phone): ?string
    {
        $p = preg_replace('/[\s().\/-]+/', '', trim($phone)) ?? '';
        if (str_starts_with($p, '00')) $p = '+' . substr($p, 2);
        return preg_match('/^\+?[0-9]{6,15}$/D', $p) ? $p : null;
    }

    /** Email mascherata per gli elenchi: a•••@dominio.it */
    public static function maskEmail(string $email): string
    {
        if (!str_contains($email, '@')) return '';
        [$u, $d] = explode('@', $email, 2);
        return mb_substr($u, 0, 1) . '•••@' . $d;
    }
    public static function maskPhone(string $phone): string { return $phone === '' ? '' : str_repeat('•', max(0, strlen($phone) - 3)) . substr($phone, -3); }

    private static function clip(mixed $v, int $max): string { return mb_substr(trim((string)$v), 0, $max); }

    // ------------------------------------------------------------------ impostazioni

    public function setting(string $name, string $default = ''): string
    {
        $v = $this->q('SELECT value FROM ' . $this->t('settings') . ' WHERE name=?', [$name])->fetchColumn();
        return $v === false ? $default : (string)$v;
    }
    public function setSetting(string $name, string $value): void
    {
        $t = $this->t('settings');
        $this->q($this->mysql() ? "INSERT INTO $t (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value=VALUES(value)" : "INSERT INTO $t (name, value) VALUES (?, ?) ON CONFLICT(name) DO UPDATE SET value=excluded.value", [$name, $value]);
    }
    public function retentionDays(): int { return max(30, min(3650, (int)$this->setting('retention_days', (string)self::DEFAULT_RETENTION_DAYS))); }

    // ------------------------------------------------------------------ contatti e lead

    /**
     * Crea o aggiorna un lead (servizio crm.lead.upsert). Idempotente:
     *  - stessa (source, external_id) → stesso lead, nessun doppione (es. webhook ripetuti di Meta);
     *  - stessa email o telefono → stesso contatto; se ha già un lead aperto, la nuova richiesta diventa un'attività di quel lead.
     * $in: source, external_id?, name?, email?, phone?, lang?, country?, channel?, campaign?, utm_source?, utm_medium?, utm_campaign?,
     *      consents? [purpose => bool], consent_version?, store_id?, seller_id?, note?
     * @return array{lead:string, contact:string, lead_id:int, created:bool}
     */
    public function upsertLead(array $in, ?int $byUser = null): array
    {
        $source = (string)($in['source'] ?? '');
        if (!isset(self::SOURCES[$source])) throw new InvalidArgumentException('fonte del lead non valida');
        $email = isset($in['email']) && $in['email'] !== '' ? self::normEmail((string)$in['email']) : null;
        $phone = isset($in['phone']) && $in['phone'] !== '' ? self::normPhone((string)$in['phone']) : null;
        if (isset($in['email']) && $in['email'] !== '' && $email === null) throw new InvalidArgumentException('email non valida');
        if (isset($in['phone']) && $in['phone'] !== '' && $phone === null) throw new InvalidArgumentException('telefono non valido');
        if ($email === null && $phone === null) throw new InvalidArgumentException('serve almeno email o telefono');
        $ext = isset($in['external_id']) && $in['external_id'] !== '' ? self::clip($in['external_id'], 120) : null;
        $now = $this->now();

        $this->pdo->beginTransaction();
        try {
            if ($ext !== null) {
                $dup = $this->row('SELECT l.id, l.uuid, c.uuid cuuid FROM ' . $this->t('leads') . ' l JOIN ' . $this->t('contacts') . ' c ON c.id=l.contact_id WHERE l.source=? AND l.external_id=?', [$source, $ext]);
                if ($dup) { $this->pdo->commit(); return ['lead' => $dup['uuid'], 'contact' => $dup['cuuid'], 'lead_id' => (int)$dup['id'], 'created' => false]; }
            }
            $contact = $this->findContactRow($email, $phone);
            if ($contact === null) {
                $cuuid = self::uuid();
                $this->q('INSERT INTO ' . $this->t('contacts') . ' (uuid, email_hash, phone_hash, name_enc, email_enc, phone_enc, lang, country, store_id, seller_id, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', [
                    $cuuid, $email ? $this->lookupHash('email', $email) : null, $phone ? $this->lookupHash('phone', $phone) : null,
                    $this->seal(self::clip($in['name'] ?? '', 120)), $this->seal($email), $this->seal($phone),
                    self::clip(strtolower((string)($in['lang'] ?? '')), 8), self::clip(strtoupper((string)($in['country'] ?? '')), 2),
                    (int)($in['store_id'] ?? 0), (int)($in['seller_id'] ?? 0), $now, $now,
                ]);
                $contactId = (int)$this->pdo->lastInsertId();
            } else {
                $contactId = (int)$contact['id'];
                $cuuid = (string)$contact['uuid'];
                $set = ['updated_at = ?']; $p = [$now];
                if ($email !== null && $contact['email_hash'] === null) { $set[] = 'email_hash = ?'; $set[] = 'email_enc = ?'; array_push($p, $this->lookupHash('email', $email), $this->seal($email)); }
                if ($phone !== null && $contact['phone_hash'] === null) { $set[] = 'phone_hash = ?'; $set[] = 'phone_enc = ?'; array_push($p, $this->lookupHash('phone', $phone), $this->seal($phone)); }
                if (($contact['name_enc'] ?? null) === null && self::clip($in['name'] ?? '', 120) !== '') { $set[] = 'name_enc = ?'; $p[] = $this->seal(self::clip($in['name'], 120)); }
                if ($contact['lang'] === '' && !empty($in['lang'])) { $set[] = 'lang = ?'; $p[] = self::clip(strtolower((string)$in['lang']), 8); }
                if ($contact['country'] === '' && !empty($in['country'])) { $set[] = 'country = ?'; $p[] = self::clip(strtoupper((string)$in['country']), 2); }
                $p[] = $contactId;
                $this->q('UPDATE ' . $this->t('contacts') . ' SET ' . implode(', ', $set) . ' WHERE id = ?', $p);
            }
            $this->recordConsents($contactId, (array)($in['consents'] ?? []), $source, self::clip($in['consent_version'] ?? '', 40), $byUser, $now);

            $open = $this->row('SELECT id, uuid FROM ' . $this->t('leads') . " WHERE contact_id=? AND stage IN ('new','contacted','qualified') ORDER BY id DESC LIMIT 1", [$contactId]);
            $meta = json_encode(array_filter(['source' => $source, 'campaign' => self::clip($in['campaign'] ?? '', 120), 'utm_campaign' => self::clip($in['utm_campaign'] ?? '', 80), 'external_id' => $ext]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($open !== null && $ext === null) {
                $leadId = (int)$open['id'];
                $this->q('UPDATE ' . $this->t('leads') . ' SET last_activity_at=?, updated_at=? WHERE id=?', [$now, $now, $leadId]);
                $this->activity($leadId, $contactId, 'system', 'Nuova richiesta: ' . self::SOURCES[$source], $meta, $byUser);
                if (!empty($in['note'])) $this->activity($leadId, $contactId, 'message', self::clip($in['note'], 2000), '', $byUser);
                $this->pdo->commit();
                return ['lead' => (string)$open['uuid'], 'contact' => $cuuid, 'lead_id' => $leadId, 'created' => false];
            }
            $luuid = self::uuid();
            $this->q('INSERT INTO ' . $this->t('leads') . ' (uuid, contact_id, source, external_id, channel, campaign, utm_source, utm_medium, utm_campaign, stage, store_id, seller_id, created_at, updated_at, last_activity_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [
                $luuid, $contactId, $source, $ext, self::clip($in['channel'] ?? '', 20), self::clip($in['campaign'] ?? '', 120),
                self::clip($in['utm_source'] ?? '', 80), self::clip($in['utm_medium'] ?? '', 80), self::clip($in['utm_campaign'] ?? '', 80),
                'new', (int)($in['store_id'] ?? 0), (int)($in['seller_id'] ?? 0), $now, $now, $now,
            ]);
            $leadId = (int)$this->pdo->lastInsertId();
            $this->activity($leadId, $contactId, 'system', 'Lead creato: ' . self::SOURCES[$source], $meta, $byUser);
            if (!empty($in['note'])) $this->activity($leadId, $contactId, 'message', self::clip($in['note'], 2000), '', $byUser);
            $this->pdo->commit();
            return ['lead' => $luuid, 'contact' => $cuuid, 'lead_id' => $leadId, 'created' => true];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    private function findContactRow(?string $email, ?string $phone): ?array
    {
        $c = 'id, uuid, email_hash, phone_hash, name_enc, lang, country';
        if ($email !== null && ($r = $this->row("SELECT $c FROM " . $this->t('contacts') . ' WHERE email_hash=? AND anonymized_at IS NULL ORDER BY id LIMIT 1', [$this->lookupHash('email', $email)]))) return $r;
        if ($phone !== null && ($r = $this->row("SELECT $c FROM " . $this->t('contacts') . ' WHERE phone_hash=? AND anonymized_at IS NULL ORDER BY id LIMIT 1', [$this->lookupHash('phone', $phone)]))) return $r;
        return null;
    }

    private function recordConsents(int $contactId, array $consents, string $source, string $version, ?int $by, string $now): void
    {
        foreach ($consents as $purpose => $granted) {
            if (!isset(self::PURPOSES[$purpose])) throw new InvalidArgumentException('finalità del consenso non valida');
            $this->q('INSERT INTO ' . $this->t('consents') . ' (contact_id, purpose, granted, text_version, source, by_user, at) VALUES (?,?,?,?,?,?,?)', [$contactId, $purpose, $granted ? 1 : 0, $version, $source, $by, $now]);
            $this->activity(null, $contactId, 'consent', null, json_encode(['purpose' => $purpose, 'granted' => (bool)$granted, 'source' => $source]), $by);
        }
    }

    /** Concede o revoca un consenso (lo storico resta: la riga più recente vale). */
    public function setConsent(int $contactId, string $purpose, bool $granted, string $source, string $version, ?int $by): void
    {
        $this->recordConsents($contactId, [$purpose => $granted], $source, self::clip($version, 40), $by, $this->now());
    }

    /** @return array<string,array{granted:bool,at:string,source:string,version:string}> stato attuale per finalità */
    public function consentState(int $contactId): array
    {
        $out = [];
        foreach ($this->rows('SELECT purpose, granted, at, source, text_version FROM ' . $this->t('consents') . ' WHERE contact_id=? ORDER BY id', [$contactId]) as $r)
            $out[$r['purpose']] = ['granted' => (bool)$r['granted'], 'at' => (string)$r['at'], 'source' => (string)$r['source'], 'version' => (string)$r['text_version']];
        return $out;
    }

    /** Servizio crm.consent.check: il contatto (email o telefono) ha un consenso attivo per la finalità? */
    public function hasConsent(string $emailOrPhone, string $purpose): bool
    {
        if (!isset(self::PURPOSES[$purpose])) return false;
        $email = self::normEmail($emailOrPhone);
        $phone = $email === null ? self::normPhone($emailOrPhone) : null;
        $c = $this->findContactRow($email, $phone);
        return $c !== null && (($this->consentState((int)$c['id'])[$purpose]['granted'] ?? false) === true);
    }

    public function activity(?int $leadId, int $contactId, string $kind, ?string $body, string $meta = '', ?int $by = null): void
    {
        if (!isset(self::ACTIVITY[$kind])) throw new InvalidArgumentException('attività non valida');
        $this->q('INSERT INTO ' . $this->t('activities') . ' (lead_id, contact_id, kind, body_enc, meta, by_user, at) VALUES (?,?,?,?,?,?,?)', [$leadId, $contactId, $kind, $this->seal($body === null ? null : self::clip($body, 2000)), mb_substr($meta, 0, 500), $by, $this->now()]);
    }

    private function leadRow(int $leadId): array
    {
        $l = $this->row('SELECT * FROM ' . $this->t('leads') . ' WHERE id=?', [$leadId]);
        if ($l === null) throw new InvalidArgumentException('lead non trovato');
        return $l;
    }
    private function touch(int $leadId): void { $n = $this->now(); $this->q('UPDATE ' . $this->t('leads') . ' SET last_activity_at=?, updated_at=? WHERE id=?', [$n, $n, $leadId]); }

    /** Il lead è visibile a questo utente? Chi ha solo crm.leads vede i lead assegnati a sé. */
    public static function canSee(array $lead, array $user): bool
    {
        $can = $user['can'] ?? static fn(): bool => false;
        if ($can('crm.view') || $can('crm.manage')) return true;
        return $can('crm.leads') && (int)($lead['owner_id'] ?? 0) === (int)($user['id'] ?? -1) && (int)($user['id'] ?? 0) > 0;
    }

    public function setStage(int $leadId, string $stage, ?int $by, string $reason = ''): void
    {
        if (!isset(self::STAGES[$stage])) throw new InvalidArgumentException('fase non valida');
        $l = $this->leadRow($leadId);
        if ($l['stage'] === $stage) return;
        $closed = in_array($stage, ['customer', 'lost'], true) ? $this->now() : null;
        $this->q('UPDATE ' . $this->t('leads') . ' SET stage=?, closed_at=?, lost_reason=? WHERE id=?', [$stage, $closed, $stage === 'lost' ? self::clip($reason, 120) : '', $leadId]);
        $this->activity($leadId, (int)$l['contact_id'], 'stage', null, json_encode(['from' => $l['stage'], 'to' => $stage, 'reason' => self::clip($reason, 120)], JSON_UNESCAPED_UNICODE), $by);
        $this->touch($leadId);
    }

    public function assign(int $leadId, ?int $owner, ?int $by): void
    {
        $l = $this->leadRow($leadId);
        $this->q('UPDATE ' . $this->t('leads') . ' SET owner_id=? WHERE id=?', [$owner, $leadId]);
        $this->activity($leadId, (int)$l['contact_id'], 'system', 'Assegnato', json_encode(['owner' => $owner]), $by);
        $this->touch($leadId);
    }

    public function addNote(int $leadId, string $text, ?int $by, string $kind = 'note'): void
    {
        if (!in_array($kind, ['note', 'message', 'email', 'call'], true)) throw new InvalidArgumentException('tipo di nota non valido');
        $text = self::clip($text, 2000);
        if ($text === '') throw new InvalidArgumentException('nota vuota');
        $l = $this->leadRow($leadId);
        $this->activity($leadId, (int)$l['contact_id'], $kind, $text, '', $by);
        $this->touch($leadId);
    }

    public function addTask(int $leadId, string $title, ?string $dueLocal, ?int $owner, ?int $by): int
    {
        $title = self::clip($title, 160);
        if ($title === '') throw new InvalidArgumentException('titolo del compito vuoto');
        $due = null;
        if ($dueLocal !== null && $dueLocal !== '') {
            $d = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $dueLocal, new DateTimeZone('Europe/Rome')) ?: DateTimeImmutable::createFromFormat('!Y-m-d', $dueLocal, new DateTimeZone('Europe/Rome'));
            if (!$d) throw new InvalidArgumentException('scadenza non valida');
            $due = $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        }
        $l = $this->leadRow($leadId);
        $this->q('INSERT INTO ' . $this->t('tasks') . ' (lead_id, title, due_at, owner_id, created_by, created_at) VALUES (?,?,?,?,?,?)', [$leadId, $title, $due, $owner, $by, $this->now()]);
        $id = (int)$this->pdo->lastInsertId();
        $this->activity($leadId, (int)$l['contact_id'], 'task', $title, json_encode(['task' => $id, 'due' => $due]), $by);
        $this->touch($leadId);
        return $id;
    }

    public function completeTask(int $taskId, ?int $by): int
    {
        $t = $this->row('SELECT id, lead_id, title, done_at FROM ' . $this->t('tasks') . ' WHERE id=?', [$taskId]);
        if ($t === null) throw new InvalidArgumentException('compito non trovato');
        if ($t['done_at'] === null) {
            $this->q('UPDATE ' . $this->t('tasks') . ' SET done_at=? WHERE id=?', [$this->now(), $taskId]);
            $l = $this->leadRow((int)$t['lead_id']);
            $this->activity((int)$t['lead_id'], (int)$l['contact_id'], 'task', 'Completato: ' . $t['title'], json_encode(['task' => $taskId, 'done' => true]), $by);
            $this->touch((int)$t['lead_id']);
        }
        return (int)$t['lead_id'];
    }

    // ------------------------------------------------------------------ letture

    /**
     * Elenco dei lead con nome e recapiti mascherati. $filter: stage, source, owner, q (cerca email/telefono esatti tramite impronta).
     * @return list<array<string,mixed>>
     */
    public function leads(array $filter = [], int $limit = 200): array
    {
        $w = []; $p = [];
        if (!empty($filter['stage']) && isset(self::STAGES[$filter['stage']])) { $w[] = 'l.stage = ?'; $p[] = $filter['stage']; }
        if (($filter['stage'] ?? '') === 'open') $w[] = "l.stage IN ('new','contacted','qualified')";
        if (!empty($filter['source']) && isset(self::SOURCES[$filter['source']])) { $w[] = 'l.source = ?'; $p[] = $filter['source']; }
        if (isset($filter['owner'])) { $w[] = 'l.owner_id = ?'; $p[] = (int)$filter['owner']; }
        if (!empty($filter['q'])) {
            $e = self::normEmail((string)$filter['q']); $ph = $e === null ? self::normPhone((string)$filter['q']) : null;
            if ($e === null && $ph === null) return [];
            $w[] = $e !== null ? 'c.email_hash = ?' : 'c.phone_hash = ?';
            $p[] = $e !== null ? $this->lookupHash('email', $e) : $this->lookupHash('phone', $ph);
        }
        $sql = 'SELECT l.id, l.uuid, l.source, l.channel, l.campaign, l.stage, l.owner_id, l.created_at, l.last_activity_at, c.name_enc, c.email_enc, c.phone_enc, c.country, c.lang, c.anonymized_at'
            . ' FROM ' . $this->t('leads') . ' l JOIN ' . $this->t('contacts') . ' c ON c.id = l.contact_id'
            . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY l.last_activity_at DESC, l.id DESC LIMIT ' . max(1, min(1000, $limit));
        $out = [];
        foreach ($this->rows($sql, $p) as $r) {
            $name = $this->unseal($r['name_enc']);
            $out[] = ['id' => (int)$r['id'], 'uuid' => $r['uuid'], 'source' => $r['source'], 'channel' => $r['channel'], 'campaign' => $r['campaign'], 'stage' => $r['stage'],
                'owner_id' => $r['owner_id'] === null ? null : (int)$r['owner_id'], 'created_at' => $r['created_at'], 'last_activity_at' => $r['last_activity_at'],
                'name' => $r['anonymized_at'] ? 'Contatto anonimo' : ($name !== '' ? $name : '—'),
                'email' => self::maskEmail($this->unseal($r['email_enc'])), 'phone' => self::maskPhone($this->unseal($r['phone_enc'])), 'country' => $r['country'], 'lang' => $r['lang']];
        }
        return $out;
    }

    /** Scheda completa del lead con i dati del contatto in chiaro (chi la apre finisce nel registro degli accessi). */
    public function lead(int $leadId): array
    {
        $l = $this->leadRow($leadId);
        $c = $this->row('SELECT * FROM ' . $this->t('contacts') . ' WHERE id=?', [(int)$l['contact_id']]) ?? [];
        $l['contact'] = ['id' => (int)$c['id'], 'uuid' => $c['uuid'], 'name' => $this->unseal($c['name_enc']), 'email' => $this->unseal($c['email_enc']), 'phone' => $this->unseal($c['phone_enc']),
            'lang' => $c['lang'], 'country' => $c['country'], 'anonymized_at' => $c['anonymized_at'], 'created_at' => $c['created_at']];
        $l['consents'] = $this->consentState((int)$c['id']);
        $l['other_leads'] = $this->rows('SELECT id, stage, source, created_at FROM ' . $this->t('leads') . ' WHERE contact_id=? AND id<>? ORDER BY id DESC LIMIT 20', [(int)$c['id'], $leadId]);
        return $l;
    }

    /** @return list<array{kind:string,body:string,meta:array,by_user:?int,at:string}> */
    public function timeline(int $leadId, int $limit = 200): array
    {
        $l = $this->leadRow($leadId);
        $out = [];
        foreach ($this->rows('SELECT kind, body_enc, meta, by_user, at FROM ' . $this->t('activities') . ' WHERE lead_id=? OR (lead_id IS NULL AND contact_id=?) ORDER BY at DESC, id DESC LIMIT ' . max(1, min(1000, $limit)), [$leadId, (int)$l['contact_id']]) as $r)
            $out[] = ['kind' => $r['kind'], 'body' => $this->unseal($r['body_enc']), 'meta' => (array)(json_decode((string)$r['meta'], true) ?: []), 'by_user' => $r['by_user'] === null ? null : (int)$r['by_user'], 'at' => $r['at']];
        return $out;
    }

    /** @return list<array<string,mixed>> compiti aperti (di un utente, se indicato) */
    public function openTasks(?int $owner = null, int $limit = 200): array
    {
        $sql = 'SELECT t.id, t.lead_id, t.title, t.due_at, t.owner_id, t.created_at FROM ' . $this->t('tasks') . ' t WHERE t.done_at IS NULL' . ($owner !== null ? ' AND t.owner_id = ?' : '') . ' ORDER BY (t.due_at IS NULL), t.due_at, t.id LIMIT ' . max(1, min(1000, $limit));
        return $this->rows($sql, $owner !== null ? [$owner] : []);
    }
    public function taskLead(int $taskId): ?int { $v = $this->q('SELECT lead_id FROM ' . $this->t('tasks') . ' WHERE id=?', [$taskId])->fetchColumn(); return $v === false ? null : (int)$v; }
    public function tasksOf(int $leadId): array { return $this->rows('SELECT id, title, due_at, owner_id, done_at FROM ' . $this->t('tasks') . ' WHERE lead_id=? ORDER BY done_at IS NOT NULL, due_at, id', [$leadId]); }

    /** Servizio crm.stats: solo conteggi, nessun dato personale. */
    public function stats(int $days = 30): array
    {
        $since = gmdate('Y-m-d H:i:s', ($this->clock)() - $days * 86400);
        $stages = array_fill_keys(array_keys(self::STAGES), 0);
        foreach ($this->rows('SELECT stage, COUNT(*) n FROM ' . $this->t('leads') . ' GROUP BY stage') as $r) $stages[$r['stage']] = (int)$r['n'];
        $sources = [];
        foreach ($this->rows('SELECT source, COUNT(*) n FROM ' . $this->t('leads') . ' WHERE created_at >= ? GROUP BY source ORDER BY n DESC', [$since]) as $r) $sources[$r['source']] = (int)$r['n'];
        $won = (int)$this->q('SELECT COUNT(*) FROM ' . $this->t('leads') . " WHERE stage='customer' AND closed_at >= ?", [$since])->fetchColumn();
        return ['stages' => $stages, 'open' => $stages['new'] + $stages['contacted'] + $stages['qualified'], 'new_last_days' => array_sum($sources), 'sources_last_days' => $sources,
            'customers_last_days' => $won, 'open_tasks' => (int)$this->q('SELECT COUNT(*) FROM ' . $this->t('tasks') . ' WHERE done_at IS NULL')->fetchColumn(), 'days' => $days];
    }

    // ------------------------------------------------------------------ registro e privacy

    public function logAccess(int $userId, string $action, string $target, string $reason = ''): void
    {
        $this->q('INSERT INTO ' . $this->t('access_log') . ' (user_id, action, target, reason, at) VALUES (?,?,?,?,?)', [$userId, self::clip($action, 20), self::clip($target, 60), self::clip($reason, 200), $this->now()]);
    }
    public function accessLog(int $limit = 100): array { return $this->rows('SELECT user_id, action, target, reason, at FROM ' . $this->t('access_log') . ' ORDER BY id DESC LIMIT ' . max(1, min(1000, $limit))); }

    /** Rende anonimo un contatto (richiesta dell'interessato o fine della conservazione): via recapiti, nome e testi; restano conteggi e fasi. */
    public function anonymizeContact(int $contactId, ?int $by, string $reason): void
    {
        $now = $this->now();
        $this->q('UPDATE ' . $this->t('contacts') . ' SET email_hash=NULL, phone_hash=NULL, name_enc=NULL, email_enc=NULL, phone_enc=NULL, updated_at=?, anonymized_at=? WHERE id=?', [$now, $now, $contactId]);
        $this->q('UPDATE ' . $this->t('activities') . ' SET body_enc=NULL WHERE contact_id=?', [$contactId]);
        // lost_reason prima di stage: MySQL valuta le assegnazioni da sinistra con i valori già aggiornati.
        $this->q('UPDATE ' . $this->t('leads') . " SET external_id=NULL, campaign='', lost_reason=CASE WHEN stage IN ('new','contacted','qualified') THEN 'anonimizzato' ELSE lost_reason END, stage=CASE WHEN stage IN ('new','contacted','qualified') THEN 'lost' ELSE stage END WHERE contact_id=?", [$contactId]);
        $this->q('INSERT INTO ' . $this->t('activities') . ' (lead_id, contact_id, kind, body_enc, meta, by_user, at) VALUES (NULL,?,?,NULL,?,?,?)', [$contactId, 'system', json_encode(['anonymized' => self::clip($reason, 60)]), $by, $now]);
    }

    /**
     * Fine della conservazione (cron giornaliero): contatti mai diventati clienti, senza attività da più di retention_days.
     * @return int contatti resi anonimi
     */
    public function anonymizeStale(): int
    {
        $limit = gmdate('Y-m-d H:i:s', ($this->clock)() - $this->retentionDays() * 86400);
        $c = $this->t('contacts'); $l = $this->t('leads');
        $ids = $this->q("SELECT c.id FROM $c c WHERE c.anonymized_at IS NULL"
            . " AND NOT EXISTS (SELECT 1 FROM $l x WHERE x.contact_id = c.id AND (x.stage = 'customer' OR x.last_activity_at >= ?))"
            . " AND c.updated_at < ?", [$limit, $limit])->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) $this->anonymizeContact((int)$id, null, 'conservazione');
        return count($ids);
    }

    public function contactIdOfLead(int $leadId): int { return (int)$this->leadRow($leadId)['contact_id']; }
    public function leadIdByUuid(string $uuid): ?int { $v = $this->q('SELECT id FROM ' . $this->t('leads') . ' WHERE uuid=?', [$uuid])->fetchColumn(); return $v === false ? null : (int)$v; }
}
