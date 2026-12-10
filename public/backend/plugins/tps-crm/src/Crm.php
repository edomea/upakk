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
    /** Fasi predefinite (modificabili in Impostazioni: etichette, ordine, fasi intermedie). new, customer e lost sono fisse. */
    public const STAGES = [
        'new' => 'Acquisito', 'assigned' => 'Agente assegnato', 'contacted' => 'Contattato', 'appointment' => 'Appuntamento fissato',
        'qualified' => 'Qualificato', 'proposal' => 'Offerta inviata', 'customer' => 'Cliente', 'lost' => 'Perso',
    ];
    public const FIXED_STAGES = ['new', 'customer', 'lost'];
    /** Probabilità di chiusura (%) e giorni massimi di sosta per fase (0 = nessun limite), modificabili in Impostazioni. */
    public const STAGE_DEFAULTS = [
        'new' => [10, 3], 'assigned' => [20, 3], 'contacted' => [30, 7], 'appointment' => [50, 10],
        'qualified' => [60, 14], 'proposal' => [75, 14], 'customer' => [100, 0], 'lost' => [0, 0],
    ];
    public const CLOSED_STAGES = ['customer', 'lost'];
    /** Fonti predefinite (modificabili in Impostazioni; si possono aggiungere fonti proprie). */
    public const SOURCES = [
        'site_form' => 'Web (modulo del sito)', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'meta_lead_ads' => 'Meta Lead Ads',
        'tiktok_lead' => 'TikTok Lead Generation', 'ctwa' => 'Annuncio Click-to-WhatsApp', 'whatsapp' => 'Messaggio WhatsApp',
        'instagram_dm' => 'Messaggio Instagram', 'messenger' => 'Messenger', 'cold_call' => 'Cold call', 'agent' => 'Agente',
        'referral' => 'Segnalazione / passaparola', 'event' => 'Fiera / evento', 'phone_in' => 'Telefonata ricevuta', 'store' => 'Negozio',
        'newsletter' => 'Newsletter', 'commerce' => 'E-commerce', 'import' => 'Importazione', 'manual' => 'Altro (inserimento manuale)',
    ];
    /** Fonti che solo i sistemi usano (non si scelgono a mano). */
    public const SYSTEM_SOURCES = ['meta_lead_ads', 'tiktok_lead', 'ctwa', 'newsletter', 'commerce', 'import'];
    public const APPOINTMENT_MODES = ['office' => 'In sede', 'customer' => 'Presso il cliente', 'phone' => 'Telefono', 'video' => 'Videochiamata'];
    public const APPOINTMENT_OUTCOMES = ['planned' => 'Fissato', 'done' => 'Svolto', 'noshow' => 'Non presentato', 'cancelled' => 'Annullato'];
    public const DEFAULT_SECTORS = ['Privato', 'Ristorazione', 'Alimentari / gastronomia', 'Commercio al dettaglio', 'Turismo / ricettivo', 'Artigianato', 'Servizi', 'Altro'];
    public const PURPOSES = [
        'newsletter' => 'Newsletter via email',
        'whatsapp' => 'Messaggi promozionali su WhatsApp',
        'marketing' => 'Offerte e comunicazioni commerciali',
        'profiling' => 'Profilazione e pubblici pubblicitari',
    ];
    public const ACTIVITY = ['note' => 'Nota', 'message' => 'Messaggio', 'email' => 'Email', 'call' => 'Chiamata', 'order' => 'Ordine', 'stage' => 'Fase', 'system' => 'Sistema', 'task' => 'Compito', 'consent' => 'Consenso', 'appointment' => 'Appuntamento'];
    public const DEFAULT_RETENTION_DAYS = 365;

    private string $hkey;
    /** Anagrafica unica dello staff dal Core (Runtime 1.4, $tps->staff()): fn(array $anyPermission): list<{id,username,role,role_label}> */
    public ?Closure $staff = null;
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

    /** Migrazione 2 (0.2.0): aziende, referenti (contatti legati all'azienda), agente e appuntamenti. */
    public static function migrate2(PDO $db, callable $table): void
    {
        $my = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $id = $my ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $ref = $my ? 'BIGINT UNSIGNED' : 'INTEGER';
        $end = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin' : '';
        $db->exec('CREATE TABLE IF NOT EXISTS ' . $table('companies') . " (id $id, uuid CHAR(36) NOT NULL, name VARCHAR(160) NOT NULL, name_key VARCHAR(160) NOT NULL, vat VARCHAR(20) NOT NULL DEFAULT '',"
            . " tax_code VARCHAR(20) NOT NULL DEFAULT '', sector VARCHAR(60) NOT NULL DEFAULT '', website VARCHAR(200) NOT NULL DEFAULT '', phone VARCHAR(30) NOT NULL DEFAULT '', email VARCHAR(254) NOT NULL DEFAULT '',"
            . " address VARCHAR(200) NOT NULL DEFAULT '', zip VARCHAR(10) NOT NULL DEFAULT '', city VARCHAR(80) NOT NULL DEFAULT '', province VARCHAR(4) NOT NULL DEFAULT '', country CHAR(2) NOT NULL DEFAULT 'IT',"
            . " notes_enc TEXT NULL, store_id INT NOT NULL DEFAULT 0, seller_id INT NOT NULL DEFAULT 0, created_by INT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL)$end");
        $db->exec('CREATE TABLE IF NOT EXISTS ' . $table('appointments') . " (id $id, lead_id $ref NOT NULL, at DATETIME NOT NULL, mode VARCHAR(12) NOT NULL, place VARCHAR(160) NOT NULL DEFAULT '',"
            . " agent_id INT NULL, outcome VARCHAR(12) NOT NULL DEFAULT 'planned', note_enc TEXT NULL, created_by INT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL)$end");
        $cols = [
            'contacts' => ['company_id' => "$ref NULL", 'job_title' => "VARCHAR(80) NOT NULL DEFAULT ''", 'is_primary' => 'TINYINT NOT NULL DEFAULT 0'],
            'leads' => ['company_id' => "$ref NULL", 'agent_id' => 'INT NULL', 'source_detail' => "VARCHAR(120) NOT NULL DEFAULT ''"],
        ];
        // le impostazioni di inserimento (fasi, fonti, settori) sono JSON: su MySQL serve TEXT (SQLite non limita la lunghezza)
        if ($my) $db->exec('ALTER TABLE ' . $table('settings') . ' MODIFY value TEXT NOT NULL');
        foreach ($cols as $tn => $list) foreach ($list as $col => $def) {
            try { $db->exec('ALTER TABLE ' . $table($tn) . " ADD COLUMN $col $def"); } catch (PDOException) { /* già presente */ }
        }
        foreach ([['companies', 'u1', 'uuid', true], ['companies', 'v', 'vat', false], ['companies', 'n', 'name_key, city', false], ['contacts', 'co', 'company_id', false],
                  ['leads', 'co', 'company_id', false], ['leads', 'ag', 'agent_id', false], ['appointments', 'l', 'lead_id, at', false], ['appointments', 'a', 'agent_id, at', false]] as [$tname, $suffix, $c, $unique]) {
            $t = $table($tname); $u = $unique ? 'UNIQUE ' : '';
            try { $db->exec($my ? "CREATE {$u}INDEX {$t}_{$suffix} ON $t ($c)" : "CREATE {$u}INDEX IF NOT EXISTS {$t}_{$suffix} ON $t ($c)"); } catch (PDOException) { /* già presente */ }
        }
    }

    /** Migrazione 3 (0.3.0): valore e chiusura prevista, ingresso nella fase (lead fermi), etichette. */
    public static function migrate3(PDO $db, callable $table): void
    {
        $my = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $id = $my ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $ref = $my ? 'BIGINT UNSIGNED' : 'INTEGER';
        $end = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin' : '';
        foreach (['value_cents' => 'BIGINT NOT NULL DEFAULT 0', 'expected_close' => 'DATE NULL', 'stage_changed_at' => 'DATETIME NULL', 'stale_notified' => "VARCHAR(30) NOT NULL DEFAULT ''"] as $col => $def) {
            try { $db->exec('ALTER TABLE ' . $table('leads') . " ADD COLUMN $col $def"); } catch (PDOException) { /* già presente */ }
        }
        $db->exec('UPDATE ' . $table('leads') . ' SET stage_changed_at = last_activity_at WHERE stage_changed_at IS NULL');
        $db->exec('CREATE TABLE IF NOT EXISTS ' . $table('tags') . " (id $id, lead_id $ref NOT NULL, tag VARCHAR(40) NOT NULL)$end");
        foreach ([['tags', 'u', 'lead_id, tag', true], ['tags', 't', 'tag', false], ['leads', 'sc', 'stage, stage_changed_at', false]] as [$tname, $suffix, $c, $unique]) {
            $t = $table($tname); $u = $unique ? 'UNIQUE ' : '';
            try { $db->exec($my ? "CREATE {$u}INDEX {$t}_{$suffix} ON $t ($c)" : "CREATE {$u}INDEX IF NOT EXISTS {$t}_{$suffix} ON $t ($c)"); } catch (PDOException) { /* già presente */ }
        }
    }

    /** Migrazione 4 (0.4.0): coda delle notifiche email (solo riferimenti: il testo si compone all'invio, nessun dato personale in coda). */
    public static function migrate4(PDO $db, callable $table): void
    {
        $my = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $id = $my ? 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $ref = $my ? 'BIGINT UNSIGNED' : 'INTEGER';
        $end = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin' : '';
        $t = $table('outbox');
        $db->exec("CREATE TABLE IF NOT EXISTS $t (id $id, event VARCHAR(20) NOT NULL, lead_id $ref NULL, from_stage VARCHAR(30) NOT NULL DEFAULT '', to_stage VARCHAR(30) NOT NULL DEFAULT '', by_user $ref NULL, info VARCHAR(400) NOT NULL DEFAULT '', recipient VARCHAR(254) NOT NULL DEFAULT '', status VARCHAR(10) NOT NULL DEFAULT 'queued', attempts INT NOT NULL DEFAULT 0, error VARCHAR(300) NOT NULL DEFAULT '', created_at DATETIME NOT NULL, sent_at DATETIME NULL)$end");
        try { $db->exec($my ? "CREATE INDEX {$t}_s ON $t (status, id)" : "CREATE INDEX IF NOT EXISTS {$t}_s ON $t (status, id)"); } catch (PDOException) { /* già presente */ }
    }

    // ------------------------------------------------------------------ notifiche email (0.4)

    /** Eventi notificabili. In futuro ogni evento potrà andare a chi è di competenza (agente, responsabile, marketing). */
    public const NOTIFY_EVENTS = ['lead' => 'Nuovo lead (da qualsiasi canale) e nuove richieste su lead aperti', 'stage' => 'Ogni cambio di fase (anche automatico)'];
    /** true durante l'import CSV e la creazione di un lead: niente notifiche per riga o per fase iniziale. */
    private bool $quiet = false;

    /** @return array{to:string, events:array<string,bool>, url:string} */
    public function notifyConfig(): array
    {
        $c = $this->jsonSetting('notify') ?? [];
        $ev = [];
        foreach (self::NOTIFY_EVENTS as $k => $_) $ev[$k] = (bool)($c['events'][$k] ?? true);
        return ['to' => (string)($c['to'] ?? ''), 'events' => $ev, 'url' => (string)($c['url'] ?? '')];
    }

    /** Indirizzo unico per ora; $panelUrl = indirizzo del pannello per i link nelle email (https://…/backend/). */
    public function saveNotifyConfig(string $to, array $events, string $panelUrl, int $by): void
    {
        $to = trim($to);
        if ($to !== '' && (!filter_var($to, FILTER_VALIDATE_EMAIL) || strlen($to) > 254)) throw new InvalidArgumentException('indirizzo email non valido');
        if ($panelUrl !== '' && !preg_match('~^https://[a-z0-9.-]+(:\d+)?/[A-Za-z0-9/_.-]*$~D', $panelUrl)) $panelUrl = '';
        $ev = [];
        foreach (self::NOTIFY_EVENTS as $k => $_) $ev[$k] = !empty($events[$k]);
        $this->setSetting('notify', json_encode(['to' => $to, 'events' => $ev, 'url' => $panelUrl], JSON_UNESCAPED_SLASHES));
        $this->logAccess($by, 'settings', 'crm:notify', $to === '' ? 'notifiche spente' : 'notifiche a ' . $to);
    }

    private function enqueue(string $event, ?int $leadId, string $from = '', string $to = '', ?int $by = null, string $info = ''): void
    {
        $c = $this->notifyConfig();
        $group = $event === 'request' ? 'lead' : ($event === 'import' ? 'lead' : $event);
        if ($c['to'] === '' || empty($c['events'][$group])) return;
        $this->q('INSERT INTO ' . $this->t('outbox') . ' (event, lead_id, from_stage, to_stage, by_user, info, recipient, created_at) VALUES (?,?,?,?,?,?,?,?)',
            [$event, $leadId, $from, $to, $by, self::clip($info, 400), $c['to'], $this->now()]);
    }

    /** Testo dell'email (composto all'invio, dallo stato attuale del lead). @return array{0:string,1:string} oggetto, testo */
    public function composeNotification(array $n): array
    {
        $c = $this->notifyConfig();
        $stages = $this->stages(false); $src = $this->sources(false);
        if ($n['event'] === 'import') return ['CRM - Import CSV: ' . $n['info'], "Import CSV completato nel CRM.\n\n" . $n['info'] . "\n" . ($n['by_user'] !== null ? 'Eseguito da: ' . $this->staffName((int)$n['by_user']) . "\n" : '') . ($c['url'] !== '' ? "\nApri il CRM: " . $c['url'] . "?section=crm&tab=lead\n" : '')];
        if ($n['event'] === 'test') return ['CRM - Email di prova', "Le notifiche del CRM arrivano a questo indirizzo.\n\nRiceverai un'email per ogni nuovo lead (da qualsiasi canale) e per ogni cambio di fase, secondo le Impostazioni del CRM.\n"];
        $l = $this->lead((int)$n['lead_id']);
        $who = $l['company']['name'] ?? '';
        $name = $l['contact']['anonymized_at'] ? '' : (string)$l['contact']['name'];
        $title = $who !== '' ? $who : ($name !== '' ? $name : 'Lead #' . (int)$l['id']);
        $by = $n['by_user'] !== null ? $this->staffName((int)$n['by_user']) : 'automatico';
        $lines = [];
        if ($who !== '') $lines[] = 'Azienda: ' . $who . ($l['company']['city'] ?? '' ? ' (' . $l['company']['city'] . ')' : '');
        if ($name !== '') $lines[] = 'Referente: ' . $name . ($l['contact']['job_title'] !== '' ? ' - ' . $l['contact']['job_title'] : '');
        $lines[] = 'Fonte: ' . ($src[$l['source']] ?? $l['source']) . ((string)$l['source_detail'] !== '' ? ' - ' . $l['source_detail'] : '') . ((string)$l['campaign'] !== '' ? ' - campagna ' . $l['campaign'] : '');
        $lines[] = 'Fase attuale: ' . ($stages[$l['stage']] ?? $l['stage']);
        $lines[] = 'Agente: ' . ($l['agent_id'] !== null ? $this->staffName((int)$l['agent_id']) : 'non assegnato');
        if ((int)$l['value_cents'] > 0) $lines[] = 'Valore: ' . number_format((int)$l['value_cents'] / 100, 2, ',', '.') . ' EUR' . ($l['expected_close'] ? ', chiusura prevista ' . $l['expected_close'] : '');
        if ($l['tags']) $lines[] = 'Etichette: ' . implode(', ', $l['tags']);
        $link = $c['url'] !== '' ? "\nApri il lead: " . $c['url'] . '?section=crm&tab=lead&id=' . (int)$l['id'] . "\n" : '';
        $foot = "\n--\nNotifica automatica del CRM. Email e telefono del contatto sono solo nel CRM. Indirizzo e notifiche: CRM -> Impostazioni.\n";
        return match ($n['event']) {
            'lead' => ['CRM - Nuovo lead: ' . $title . ' (' . ($src[$l['source']] ?? $l['source']) . ')', "Nuovo lead acquisito.\n\n" . implode("\n", $lines) . "\nInserito da: " . $by . "\n" . $link . $foot],
            'request' => ['CRM - Nuova richiesta: ' . $title . ' (' . ($src[$n['info']] ?? $n['info']) . ')', "Nuova richiesta su un lead già aperto (canale: " . ($src[$n['info']] ?? $n['info']) . ").\n\n" . implode("\n", $lines) . "\n" . $link . $foot],
            'stage' => ['CRM - ' . $title . ': ' . ($stages[$n['from_stage']] ?? $n['from_stage']) . ' -> ' . ($stages[$n['to_stage']] ?? $n['to_stage']),
                'Cambio di fase: ' . ($stages[$n['from_stage']] ?? $n['from_stage']) . ' -> ' . ($stages[$n['to_stage']] ?? $n['to_stage']) . ($n['info'] !== '' ? ' (motivo: ' . $n['info'] . ')' : '') . "\nDa: " . $by . "\n\n" . implode("\n", $lines) . "\n" . $link . $foot],
            default => throw new InvalidArgumentException('evento sconosciuto'),
        };
    }

    /**
     * Invia le notifiche in coda (dopo ogni operazione e ogni ora). Fino a 5 tentativi, poi "failed".
     * @param callable(string,string,string):void $mail
     * @return array{sent:int, failed:int}
     */
    public function flushNotifications(callable $mail, int $max = 20): array
    {
        $out = ['sent' => 0, 'failed' => 0];
        foreach ($this->rows('SELECT * FROM ' . $this->t('outbox') . " WHERE status='queued' ORDER BY id LIMIT " . max(1, min(100, $max))) as $n) {
            try {
                [$subject, $text] = $this->composeNotification($n + ['by_user' => null]);
                $mail((string)$n['recipient'], $subject, $text);
                $this->q('UPDATE ' . $this->t('outbox') . " SET status='sent', sent_at=?, attempts=attempts+1, error='' WHERE id=?", [$this->now(), (int)$n['id']]);
                $out['sent']++;
            } catch (Throwable $e) {
                $att = (int)$n['attempts'] + 1;
                $this->q('UPDATE ' . $this->t('outbox') . ' SET status=?, attempts=?, error=? WHERE id=?', [$att >= 5 ? 'failed' : 'queued', $att, self::clip($e->getMessage(), 300), (int)$n['id']]);
                $out['failed']++;
                if (str_contains($e->getMessage(), 'non configurato') || str_contains($e->getMessage(), 'troppe email')) break;
            }
        }
        return $out;
    }

    /** Email di prova immediata. */
    public function sendTestNotification(callable $mail): void
    {
        $c = $this->notifyConfig();
        if ($c['to'] === '') throw new InvalidArgumentException('prima salva un indirizzo email');
        [$subject, $text] = $this->composeNotification(['event' => 'test', 'by_user' => null]);
        $mail($c['to'], $subject, $text);
    }

    /** @return array{queued:int, failed:int, sent_7d:int, last_error:string, last_sent:?string} */
    public function notifyStatus(): array
    {
        $t = $this->t('outbox');
        $count = fn(string $w, array $p = []) => (int)$this->q("SELECT COUNT(*) FROM $t WHERE $w", $p)->fetchColumn();
        $err = $this->row("SELECT error FROM $t WHERE error <> '' ORDER BY id DESC LIMIT 1");
        $last = $this->row("SELECT sent_at FROM $t WHERE status='sent' ORDER BY sent_at DESC LIMIT 1");
        return ['queued' => $count("status='queued'"), 'failed' => $count("status='failed'"), 'sent_7d' => $count("status='sent' AND sent_at >= ?", [gmdate('Y-m-d H:i:s', ($this->clock)() - 7 * 86400)]),
            'last_error' => (string)($err['error'] ?? ''), 'last_sent' => $last['sent_at'] ?? null];
    }

    /** Rimette in coda le notifiche non riuscite (dopo aver sistemato l'SMTP). */
    public function retryNotifications(): int
    {
        return $this->q('UPDATE ' . $this->t('outbox') . " SET status='queued', attempts=0 WHERE status='failed'")->rowCount();
    }

    // ------------------------------------------------------------------ impostazioni di inserimento (fasi, fonti, settori)

    private function jsonSetting(string $name): ?array { $v = $this->setting($name, ''); $d = $v !== '' ? json_decode($v, true) : null; return is_array($d) ? $d : null; }

    /** @return array<string,string> fasi in ordine (chiave => etichetta); $activeOnly=false include quelle spente (per i lead già in quella fase) */
    public function stages(bool $activeOnly = true): array
    {
        $cfg = $this->jsonSetting('stages') ?? array_map(fn($k, $v) => ['key' => $k, 'label' => $v, 'active' => true], array_keys(self::STAGES), self::STAGES);
        $out = [];
        foreach ($cfg as $r) if (!$activeOnly || !empty($r['active']) || in_array($r['key'], self::FIXED_STAGES, true)) $out[(string)$r['key']] = (string)$r['label'];
        foreach (self::FIXED_STAGES as $k) $out[$k] ??= self::STAGES[$k];
        // Cliente e Perso sempre in fondo
        foreach (self::CLOSED_STAGES as $k) { $v = $out[$k]; unset($out[$k]); $out[$k] = $v; }
        return $out;
    }

    /** @return array<string,array{label:string,prob:int,rot:int,active:bool}> fasi con probabilità (%) e giorni massimi di sosta */
    public function stagesMeta(): array
    {
        $cfg = $this->jsonSetting('stages') ?? [];
        $byKey = [];
        foreach ($cfg as $r) $byKey[(string)$r['key']] = $r;
        $out = [];
        foreach ($this->stages(false) as $k => $label) {
            [$p, $d] = self::STAGE_DEFAULTS[$k] ?? [50, 0];
            $r = $byKey[$k] ?? [];
            $out[$k] = ['label' => $label, 'prob' => max(0, min(100, (int)($r['prob'] ?? $p))), 'rot' => max(0, min(365, (int)($r['rot'] ?? $d))),
                'active' => in_array($k, self::FIXED_STAGES, true) || ($cfg === [] ? true : !empty($r['active']))];
        }
        $out['customer']['prob'] = 100; $out['lost']['prob'] = 0; $out['customer']['rot'] = 0; $out['lost']['rot'] = 0;
        return $out;
    }

    /** @return array<string,string> fonti (chiave => etichetta) */
    public function sources(bool $activeOnly = true): array
    {
        $cfg = $this->jsonSetting('sources') ?? array_map(fn($k, $v) => ['key' => $k, 'label' => $v, 'active' => true], array_keys(self::SOURCES), self::SOURCES);
        $out = [];
        foreach ($cfg as $r) if (!$activeOnly || !empty($r['active'])) $out[(string)$r['key']] = (string)$r['label'];
        foreach (self::SOURCES as $k => $v) if (!$activeOnly) $out[$k] ??= $v; // fonti di sistema sempre valide per i lead che arrivano dalle API
        return $out;
    }
    /** Fonti che l'operatore può scegliere a mano. */
    public function manualSources(): array { return array_diff_key($this->sources(), array_flip(self::SYSTEM_SOURCES)); }

    public function sectors(): array { return $this->jsonSetting('sectors') ?? self::DEFAULT_SECTORS; }

    /**
     * Salva le impostazioni di inserimento. $stages / $sources: list<array{key?:string,label:string,active:bool}> nell'ordine voluto
     * (senza key = nuova voce: la chiave nasce dall'etichetta). Le fasi fisse non si spengono; le chiavi già usate non si cancellano (si spengono).
     */
    public function saveConfig(array $stages, array $sources, array $sectors, ?int $by): void
    {
        $norm = static function (array $rows, array $fixed, string $prefix): array {
            $out = []; $seen = [];
            foreach ($rows as $r) {
                $label = self::clip($r['label'] ?? '', 60);
                if ($label === '') continue;
                $key = (string)($r['key'] ?? '');
                if ($key === '') $key = $prefix . trim((string)preg_replace('/[^a-z0-9]+/', '_', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $label) ?: $label)), '_');
                if (!preg_match('/^[a-z][a-z0-9_]{1,29}$/D', $key)) throw new InvalidArgumentException('chiave non valida: ' . $label);
                if (isset($seen[$key])) continue;
                $seen[$key] = true;
                $row = ['key' => $key, 'label' => $label, 'active' => in_array($key, $fixed, true) || !empty($r['active'])];
                if (array_key_exists('prob', $r)) $row['prob'] = max(0, min(100, (int)$r['prob']));
                if (array_key_exists('rot', $r)) $row['rot'] = max(0, min(365, (int)$r['rot']));
                $out[] = $row;
            }
            foreach ($fixed as $k) if (!isset($seen[$k])) throw new InvalidArgumentException("la voce «{$k}» è obbligatoria");
            return $out;
        };
        $st = $norm($stages, self::FIXED_STAGES, 'x_');
        $so = $norm($sources, [], 'x_');
        if (!array_filter($so, fn($r) => $r['active'])) throw new InvalidArgumentException('serve almeno una fonte attiva');
        $sec = array_values(array_unique(array_filter(array_map(fn($x) => self::clip($x, 60), $sectors))));
        $this->setSetting('stages', json_encode($st, JSON_UNESCAPED_UNICODE));
        $this->setSetting('sources', json_encode($so, JSON_UNESCAPED_UNICODE));
        $this->setSetting('sectors', json_encode($sec, JSON_UNESCAPED_UNICODE));
        if ($by !== null) $this->logAccess($by, 'settings', 'crm:config', count($st) . ' fasi, ' . count($so) . ' fonti, ' . count($sec) . ' settori');
    }

    // ------------------------------------------------------------------ staff (anagrafica unica del Core)

    /** @return array<int,array{id:int,username:string,role:string,role_label:string}> */
    public function staffList(array $anyPermission = ['crm.leads', 'crm.manage']): array
    {
        $out = [];
        if ($this->staff !== null) foreach (($this->staff)($anyPermission) as $u) $out[(int)$u['id']] = $u;
        return $out;
    }
    /** Agenti e commerciali: chi lavora i lead assegnati. */
    public function agents(): array { return array_filter($this->staffList(['crm.leads']), fn($u) => in_array($u['role'], ['sales_agent', 'salesperson'], true)) ?: $this->staffList(['crm.leads']); }
    public function staffName(?int $id): string { if ($id === null) return 'nessuno'; return $this->staffList(['dashboard.view'])[$id]['username'] ?? ('utente #' . $id); }
    /** Valida un utente dello staff: se l'anagrafica del Core è disponibile, l'ID deve esserci. */
    private function staffId(mixed $id): ?int
    {
        if ($id === null || $id === '' || (int)$id <= 0) return null;
        $id = (int)$id;
        if ($this->staff !== null && !isset($this->staffList(['dashboard.view'])[$id])) throw new InvalidArgumentException('utente non presente nell\'anagrafica del Core');
        return $id;
    }

    // ------------------------------------------------------------------ aziende e referenti

    private static function companyKey(string $name): string { return mb_substr(trim((string)preg_replace('/\s+/', ' ', mb_strtolower(trim($name)))), 0, 160); }
    private static function cleanVat(string $v): string { return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $v) ?? ''); }

    /** Azienda esistente (stessa partita IVA, o stesso nome nella stessa città) oppure nuova. */
    public function findOrCreateCompany(array $c, ?int $by): int
    {
        $name = self::clip($c['name'] ?? '', 160);
        if ($name === '') throw new InvalidArgumentException('ragione sociale obbligatoria');
        $vat = self::cleanVat((string)($c['vat'] ?? ''));
        if ($vat !== '' && !preg_match('/^[A-Z]{0,2}[0-9A-Z]{8,14}$/D', $vat)) throw new InvalidArgumentException('partita IVA non valida');
        $email = trim((string)($c['email'] ?? ''));
        if ($email !== '' && self::normEmail($email) === null) throw new InvalidArgumentException('email dell\'azienda non valida');
        $web = trim((string)($c['website'] ?? ''));
        if ($web !== '' && !preg_match('~^https?://[^\s<>"]{3,190}$~i', $web)) $web = 'https://' . ltrim($web, '/');
        $city = self::clip($c['city'] ?? '', 80);
        $found = $vat !== '' ? $this->row('SELECT id FROM ' . $this->t('companies') . ' WHERE vat=? ORDER BY id LIMIT 1', [$vat]) : null;
        $found ??= $this->row('SELECT id FROM ' . $this->t('companies') . ' WHERE name_key=? AND city=? ORDER BY id LIMIT 1', [self::companyKey($name), $city]);
        $now = $this->now();
        $vals = ['vat' => $vat, 'tax_code' => strtoupper(self::clip($c['tax_code'] ?? '', 20)), 'sector' => self::clip($c['sector'] ?? '', 60), 'website' => mb_substr($web, 0, 200),
            'phone' => self::clip($c['phone'] ?? '', 30), 'email' => $email !== '' ? (string)self::normEmail($email) : '', 'address' => self::clip($c['address'] ?? '', 200),
            'zip' => self::clip($c['zip'] ?? '', 10), 'city' => $city, 'province' => strtoupper(self::clip($c['province'] ?? '', 4)), 'country' => strtoupper(self::clip($c['country'] ?? 'IT', 2)) ?: 'IT'];
        if ($found) {
            // completa i campi vuoti, non sovrascrive quelli già compilati
            $set = []; $p = [];
            $cur = $this->row('SELECT * FROM ' . $this->t('companies') . ' WHERE id=?', [(int)$found['id']]);
            foreach ($vals as $k => $v) if ($v !== '' && (string)$cur[$k] === '') { $set[] = "$k=?"; $p[] = $v; }
            if ($set) { $p[] = $now; $p[] = (int)$found['id']; $this->q('UPDATE ' . $this->t('companies') . ' SET ' . implode(', ', $set) . ', updated_at=? WHERE id=?', $p); }
            return (int)$found['id'];
        }
        $this->q('INSERT INTO ' . $this->t('companies') . ' (uuid, name, name_key, vat, tax_code, sector, website, phone, email, address, zip, city, province, country, notes_enc, store_id, seller_id, created_by, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [
            self::uuid(), $name, self::companyKey($name), $vals['vat'], $vals['tax_code'], $vals['sector'], $vals['website'], $vals['phone'], $vals['email'], $vals['address'], $vals['zip'], $vals['city'], $vals['province'], $vals['country'],
            $this->seal(self::clip($c['notes'] ?? '', 2000)), (int)($c['store_id'] ?? 0), (int)($c['seller_id'] ?? 0), $by, $now, $now]);
        return (int)$this->pdo->lastInsertId();
    }

    public function updateCompany(int $id, array $c, ?int $by): void
    {
        $cur = $this->row('SELECT id FROM ' . $this->t('companies') . ' WHERE id=?', [$id]) ?? throw new InvalidArgumentException('azienda non trovata');
        $name = self::clip($c['name'] ?? '', 160);
        if ($name === '') throw new InvalidArgumentException('ragione sociale obbligatoria');
        $vat = self::cleanVat((string)($c['vat'] ?? ''));
        if ($vat !== '' && !preg_match('/^[A-Z]{0,2}[0-9A-Z]{8,14}$/D', $vat)) throw new InvalidArgumentException('partita IVA non valida');
        $email = trim((string)($c['email'] ?? ''));
        if ($email !== '' && self::normEmail($email) === null) throw new InvalidArgumentException('email dell\'azienda non valida');
        $this->q('UPDATE ' . $this->t('companies') . ' SET name=?, name_key=?, vat=?, tax_code=?, sector=?, website=?, phone=?, email=?, address=?, zip=?, city=?, province=?, country=?, notes_enc=?, updated_at=? WHERE id=?', [
            $name, self::companyKey($name), $vat, strtoupper(self::clip($c['tax_code'] ?? '', 20)), self::clip($c['sector'] ?? '', 60), self::clip($c['website'] ?? '', 200), self::clip($c['phone'] ?? '', 30),
            $email !== '' ? (string)self::normEmail($email) : '', self::clip($c['address'] ?? '', 200), self::clip($c['zip'] ?? '', 10), self::clip($c['city'] ?? '', 80), strtoupper(self::clip($c['province'] ?? '', 4)),
            strtoupper(self::clip($c['country'] ?? 'IT', 2)) ?: 'IT', $this->seal(self::clip($c['notes'] ?? '', 2000)), $this->now(), $id]);
        if ($by !== null) $this->logAccess($by, 'company_edit', 'company:' . $id);
    }

    public function company(int $id): array
    {
        $c = $this->row('SELECT * FROM ' . $this->t('companies') . ' WHERE id=?', [$id]) ?? throw new InvalidArgumentException('azienda non trovata');
        $c['notes'] = $this->unseal($c['notes_enc']); unset($c['notes_enc']);
        $c['contacts'] = [];
        foreach ($this->rows('SELECT id, uuid, name_enc, email_enc, phone_enc, job_title, is_primary, anonymized_at FROM ' . $this->t('contacts') . ' WHERE company_id=? ORDER BY is_primary DESC, id', [$id]) as $r)
            $c['contacts'][] = ['id' => (int)$r['id'], 'uuid' => $r['uuid'], 'name' => $r['anonymized_at'] ? 'Contatto anonimo' : $this->unseal($r['name_enc']), 'email' => $this->unseal($r['email_enc']),
                'phone' => $this->unseal($r['phone_enc']), 'job_title' => (string)$r['job_title'], 'is_primary' => (bool)$r['is_primary']];
        return $c;
    }

    /** @return list<array<string,mixed>> */
    public function companies(string $q = '', int $limit = 300): array
    {
        $w = ''; $p = [];
        if (trim($q) !== '') { $w = ' WHERE (co.name_key LIKE ? OR co.vat = ? OR LOWER(co.city) LIKE ?)'; $p = ['%' . self::companyKey($q) . '%', self::cleanVat($q), '%' . mb_strtolower(trim($q)) . '%']; }
        return $this->rows('SELECT co.id, co.name, co.vat, co.sector, co.city, co.province, co.updated_at,'
            . ' (SELECT COUNT(*) FROM ' . $this->t('contacts') . ' c WHERE c.company_id = co.id) referents,'
            . ' (SELECT COUNT(*) FROM ' . $this->t('leads') . " l WHERE l.company_id = co.id AND l.stage NOT IN ('customer','lost')) open_leads,"
            . ' (SELECT COUNT(*) FROM ' . $this->t('leads') . " l WHERE l.company_id = co.id AND l.stage = 'customer') won"
            . ' FROM ' . $this->t('companies') . ' co' . $w . ' ORDER BY co.name_key LIMIT ' . max(1, min(1000, $limit)), $p);
    }
    private function companyHasPrimary(int $companyId): bool { return (bool)$this->q('SELECT 1 FROM ' . $this->t('contacts') . ' WHERE company_id=? AND is_primary=1 LIMIT 1', [$companyId])->fetchColumn(); }

    /** Aggiunge un referente a un'azienda (anche senza recapiti). @return int id del contatto */
    public function addReferent(int $companyId, array $in, ?int $by): int
    {
        $this->company($companyId);
        $name = self::clip($in['name'] ?? '', 120);
        if ($name === '') throw new InvalidArgumentException('nome del referente obbligatorio');
        $email = ($in['email'] ?? '') !== '' ? self::normEmail((string)$in['email']) : null;
        $phone = ($in['phone'] ?? '') !== '' ? self::normPhone((string)$in['phone']) : null;
        if (($in['email'] ?? '') !== '' && $email === null) throw new InvalidArgumentException('email non valida');
        if (($in['phone'] ?? '') !== '' && $phone === null) throw new InvalidArgumentException('telefono non valido');
        $existing = $this->findContactRow($email, $phone);
        $now = $this->now();
        $primary = !empty($in['is_primary']) || !$this->companyHasPrimary($companyId);
        if ($primary) $this->q('UPDATE ' . $this->t('contacts') . ' SET is_primary=0 WHERE company_id=?', [$companyId]);
        if ($existing) {
            $this->q('UPDATE ' . $this->t('contacts') . ' SET company_id=?, job_title=?, is_primary=?, updated_at=? WHERE id=?', [$companyId, self::clip($in['job_title'] ?? '', 80), $primary ? 1 : 0, $now, (int)$existing['id']]);
            $id = (int)$existing['id'];
        } else {
            $this->q('INSERT INTO ' . $this->t('contacts') . ' (uuid, email_hash, phone_hash, name_enc, email_enc, phone_enc, lang, country, store_id, seller_id, created_at, updated_at, company_id, job_title, is_primary) VALUES (?,?,?,?,?,?,?,?,0,0,?,?,?,?,?)', [
                self::uuid(), $email ? $this->lookupHash('email', $email) : null, $phone ? $this->lookupHash('phone', $phone) : null, $this->seal($name), $this->seal($email), $this->seal($phone),
                self::clip(strtolower((string)($in['lang'] ?? 'it')), 8), '', $now, $now, $companyId, self::clip($in['job_title'] ?? '', 80), $primary ? 1 : 0]);
            $id = (int)$this->pdo->lastInsertId();
        }
        if (!empty($in['consents'])) $this->recordConsents($id, (array)$in['consents'], 'manual', self::clip($in['consent_version'] ?? '', 40), $by, $now);
        $this->activity(null, $id, 'system', 'Referente dell\'azienda', json_encode(['company' => $companyId]), $by);
        return $id;
    }

    // ------------------------------------------------------------------ valore, previsione, lead fermi, etichette (0.3)

    private function daysSince(string $utc): int { return max(0, intdiv(($this->clock)() - (int)strtotime($utc . ' UTC'), 86400)); }

    /** Valore in euro ("1.250,50" o "1250.5") → centesimi. */
    public static function parseEuro(mixed $v): int
    {
        $s = trim((string)$v);
        if ($s === '') return 0;
        $s = str_replace([' ', '€'], '', $s);
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $s)) $s = str_replace(['.', ','], ['', '.'], $s);
        else $s = str_replace(',', '.', $s);
        if (!preg_match('/^\d{1,10}(\.\d{1,2})?$/D', $s)) throw new InvalidArgumentException('valore non valido');
        return (int)round((float)$s * 100);
    }

    private function applyDeal(int $leadId, mixed $value, mixed $close): void
    {
        $cents = $value === null ? null : self::parseEuro($value);
        $date = null;
        if ($close !== null && trim((string)$close) !== '') {
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', trim((string)$close));
            if (!$d) throw new InvalidArgumentException('data di chiusura prevista non valida');
            $date = $d->format('Y-m-d');
        }
        $this->q('UPDATE ' . $this->t('leads') . ' SET value_cents=COALESCE(?, value_cents), expected_close=? WHERE id=?', [$cents, $date, $leadId]);
    }

    /** Valore del lead e data di chiusura prevista. */
    public function setDeal(int $leadId, mixed $valueEur, mixed $expectedClose, ?int $by): void
    {
        $l = $this->leadRow($leadId);
        $this->applyDeal($leadId, $valueEur === null || $valueEur === '' ? '0' : $valueEur, $expectedClose);
        $n = $this->leadRow($leadId);
        $this->activity($leadId, (int)$l['contact_id'], 'system', 'Valore ' . number_format((int)$n['value_cents'] / 100, 2, ',', '.') . ' €' . ($n['expected_close'] ? ', chiusura prevista ' . $n['expected_close'] : ''), json_encode(['value' => (int)$n['value_cents'], 'close' => $n['expected_close']]), $by);
        $this->touch($leadId);
    }

    /**
     * Previsione: per ogni fase aperta numero di lead, valore totale e valore pesato con la probabilità della fase.
     * @return array{stages:array<string,array{count:int,value:int,weighted:int,prob:int}>, open_value:int, weighted:int, won_value:int}
     */
    public function forecast(?int $forUser = null): array
    {
        $meta = $this->stagesMeta();
        $w = $forUser !== null ? ' WHERE (owner_id = ? OR agent_id = ?)' : '';
        $rows = $this->rows('SELECT stage, COUNT(*) n, COALESCE(SUM(value_cents),0) v FROM ' . $this->t('leads') . $w . ' GROUP BY stage', $forUser !== null ? [$forUser, $forUser] : []);
        $st = []; $open = 0; $weighted = 0; $won = 0;
        foreach ($rows as $r) {
            $k = (string)$r['stage']; $prob = $meta[$k]['prob'] ?? 0; $v = (int)$r['v'];
            $st[$k] = ['count' => (int)$r['n'], 'value' => $v, 'weighted' => intdiv($v * $prob, 100), 'prob' => $prob];
            if ($k === 'customer') $won += $v;
            elseif ($k !== 'lost') { $open += $v; $weighted += $st[$k]['weighted']; }
        }
        return ['stages' => $st, 'open_value' => $open, 'weighted' => $weighted, 'won_value' => $won];
    }

    /**
     * Lead fermi oltre i giorni massimi della fase (cron giornaliero): un compito all'agente (o al responsabile), una volta per fase.
     * @return int compiti creati
     */
    public function notifyStale(): int
    {
        $meta = $this->stagesMeta(); $n = 0;
        foreach ($this->rows('SELECT id, contact_id, stage, stage_changed_at, created_at, agent_id, owner_id, stale_notified FROM ' . $this->t('leads') . " WHERE stage NOT IN ('customer','lost')") as $l) {
            $rot = $meta[$l['stage']]['rot'] ?? 0;
            $days = $this->daysSince((string)($l['stage_changed_at'] ?? $l['created_at']));
            if ($rot <= 0 || $days <= $rot || $l['stale_notified'] === $l['stage']) continue;
            $to = $l['agent_id'] !== null ? (int)$l['agent_id'] : ($l['owner_id'] !== null ? (int)$l['owner_id'] : null);
            $this->addTask((int)$l['id'], 'Lead fermo da ' . $days . ' giorni in «' . ($meta[$l['stage']]['label'] ?? $l['stage']) . '»: fai avanzare o chiudi', null, $to, null);
            $this->q('UPDATE ' . $this->t('leads') . ' SET stale_notified=? WHERE id=?', [$l['stage'], (int)$l['id']]);
            $n++;
        }
        return $n;
    }

    public static function normTag(string $t): string { return mb_substr(trim((string)preg_replace('/[^\p{L}\p{N} _-]+/u', '', mb_strtolower(trim($t)))), 0, 40); }
    public function tagsOf(int $leadId): array { return array_map('strval', $this->q('SELECT tag FROM ' . $this->t('tags') . ' WHERE lead_id=? ORDER BY tag', [$leadId])->fetchAll(PDO::FETCH_COLUMN)); }
    /** @param list<int> $ids @return array<int,list<string>> */
    private function tagsFor(array $ids): array
    {
        if (!$ids) return [];
        $out = [];
        foreach ($this->rows('SELECT lead_id, tag FROM ' . $this->t('tags') . ' WHERE lead_id IN (' . implode(',', array_map('intval', $ids)) . ') ORDER BY tag') as $r) $out[(int)$r['lead_id']][] = (string)$r['tag'];
        return $out;
    }
    private function writeTags(int $leadId, array $tags): array
    {
        $clean = array_values(array_unique(array_filter(array_map(fn($t) => self::normTag((string)$t), $tags), fn($t) => $t !== '')));
        if (count($clean) > 20) throw new InvalidArgumentException('al massimo 20 etichette per lead');
        $this->q('DELETE FROM ' . $this->t('tags') . ' WHERE lead_id=?', [$leadId]);
        foreach ($clean as $t) $this->q('INSERT INTO ' . $this->t('tags') . ' (lead_id, tag) VALUES (?,?)', [$leadId, $t]);
        return $clean;
    }
    public function setTags(int $leadId, array $tags, ?int $by): array
    {
        $l = $this->leadRow($leadId);
        $clean = $this->writeTags($leadId, $tags);
        $this->activity($leadId, (int)$l['contact_id'], 'system', 'Etichette: ' . ($clean ? implode(', ', $clean) : 'nessuna'), '', $by);
        $this->touch($leadId);
        return $clean;
    }
    /** @return array<string,int> etichetta => numero di lead */
    public function allTags(): array
    {
        $out = [];
        foreach ($this->rows('SELECT tag, COUNT(*) n FROM ' . $this->t('tags') . ' GROUP BY tag ORDER BY tag') as $r) $out[(string)$r['tag']] = (int)$r['n'];
        return $out;
    }

    // ------------------------------------------------------------------ import ed export CSV (0.3)

    /** Colonne riconosciute nell'import (intestazioni in italiano o in inglese, maiuscole e spazi ignorati). */
    public const CSV_COLUMNS = [
        'azienda' => 'company', 'ragione_sociale' => 'company', 'company' => 'company', 'piva' => 'vat', 'partita_iva' => 'vat', 'vat' => 'vat',
        'settore' => 'sector', 'sector' => 'sector', 'citta' => 'city', 'città' => 'city', 'city' => 'city', 'provincia' => 'province', 'province' => 'province',
        'indirizzo' => 'address', 'address' => 'address', 'telefono_azienda' => 'company_phone', 'email_azienda' => 'company_email', 'sito' => 'website', 'website' => 'website',
        'nome' => 'name', 'referente' => 'name', 'name' => 'name', 'ruolo' => 'job_title', 'job_title' => 'job_title', 'email' => 'email', 'telefono' => 'phone', 'cellulare' => 'phone', 'phone' => 'phone',
        'fonte' => 'source', 'source' => 'source', 'dettaglio_fonte' => 'source_detail', 'etichette' => 'tags', 'tag' => 'tags', 'tags' => 'tags',
        'valore' => 'value', 'value' => 'value', 'chiusura_prevista' => 'expected_close', 'note' => 'note', 'notes' => 'note', 'lingua' => 'lang', 'paese' => 'country', 'country' => 'country',
    ];

    /**
     * Importa lead da CSV (separatore ; o , rilevato dalla prima riga, UTF-8 con o senza BOM). Nessun consenso presunto.
     * @return array{created:int, merged:int, errors:list<string>, rows:int}
     */
    public function importCsv(string $csv, string $defaultSource, array $extraTags, ?int $agentId, ?int $by): array
    {
        if (strlen($csv) > 2_097_152) throw new InvalidArgumentException('file troppo grande (massimo 2 MB)');
        if (!isset($this->sources(false)[$defaultSource])) throw new InvalidArgumentException('fonte predefinita non valida');
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? '';
        if (!mb_check_encoding($csv, 'UTF-8')) $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
        $lines = preg_split('/\r\n|\n|\r/', trim($csv)) ?: [];
        if (count($lines) < 2) throw new InvalidArgumentException('il file non ha righe da importare');
        if (count($lines) > 2001) throw new InvalidArgumentException('al massimo 2000 righe per import');
        $sep = substr_count($lines[0], ';') >= substr_count($lines[0], ',') ? ';' : ',';
        $head = array_map(fn($h) => self::CSV_COLUMNS[str_replace([' ', '-', '.'], ['_', '_', ''], mb_strtolower(trim((string)$h)))] ?? null, str_getcsv($lines[0], $sep, '"', ''));
        if (!array_filter($head)) throw new InvalidArgumentException('intestazioni non riconosciute: usa per esempio azienda;piva;citta;nome;ruolo;email;telefono;fonte;etichette;valore;note');
        $res = ['created' => 0, 'merged' => 0, 'errors' => [], 'rows' => 0];
        $this->quiet = true;
        try {
        $sources = $this->sources(false);
        $byLabel = array_change_key_case(array_flip(array_map('mb_strtolower', $sources)));
        for ($i = 1; $i < count($lines); $i++) {
            $cells = str_getcsv($lines[$i], $sep, '"', '');
            if (implode('', array_map('trim', array_map('strval', $cells))) === '') continue;
            $res['rows']++;
            $row = [];
            foreach ($head as $j => $k) if ($k !== null && isset($cells[$j])) $row[$k] = trim((string)$cells[$j]);
            try {
                $src = $row['source'] ?? '';
                $src = isset($sources[$src]) ? $src : ($byLabel[mb_strtolower($src)] ?? $defaultSource);
                $in = ['source' => $src, 'source_detail' => $row['source_detail'] ?? 'Import CSV', 'name' => $row['name'] ?? '', 'job_title' => $row['job_title'] ?? '',
                    'email' => $row['email'] ?? '', 'phone' => $row['phone'] ?? '', 'lang' => $row['lang'] ?? '', 'country' => $row['country'] ?? '', 'note' => $row['note'] ?? '',
                    'tags' => array_merge($extraTags, preg_split('/[,|]/', (string)($row['tags'] ?? '')) ?: []), 'agent_id' => $agentId];
                if (($row['value'] ?? '') !== '') $in['value'] = $row['value'];
                if (($row['expected_close'] ?? '') !== '') $in['expected_close'] = $row['expected_close'];
                if (($row['company'] ?? '') !== '') $in['company'] = ['name' => $row['company'], 'vat' => $row['vat'] ?? '', 'sector' => $row['sector'] ?? '', 'city' => $row['city'] ?? '',
                    'province' => $row['province'] ?? '', 'address' => $row['address'] ?? '', 'phone' => $row['company_phone'] ?? '', 'email' => $row['company_email'] ?? '', 'website' => $row['website'] ?? ''];
                $r = $this->upsertLead($in, $by);
                $res[$r['created'] ? 'created' : 'merged']++;
            } catch (Throwable $e) {
                if (count($res['errors']) < 20) $res['errors'][] = 'riga ' . ($i + 1) . ': ' . $e->getMessage();
            }
        }
        } finally { $this->quiet = false; }
        if ($res['created'] + $res['merged'] > 0) $this->enqueue('import', null, '', '', $by, $res['created'] . ' nuovi, ' . $res['merged'] . ' uniti, ' . count($res['errors']) . ' righe scartate');
        if ($by !== null) $this->logAccess($by, 'import', 'crm:csv', $res['created'] . ' creati, ' . $res['merged'] . ' uniti, ' . count($res['errors']) . ' errori su ' . $res['rows'] . ' righe');
        return $res;
    }

    /** Cella CSV sicura per i fogli di calcolo (niente formule). */
    private static function csvCell(string $v): string
    {
        // un numero (anche telefono "+39 …" o importo "-12,50") resta com'è; tutto il resto che inizia come una formula viene neutralizzato
        if ($v !== '' && strpbrk($v[0], "=+-@\t\r") !== false && !preg_match('/^[+-]?[0-9][0-9 .,]*$/D', $v)) $v = "'" . $v;
        return '"' . str_replace('"', '""', $v) . '"';
    }

    /** Export CSV dei lead (dati in chiaro): solo con crm.export, motivo obbligatorio, registrato. */
    public function exportCsv(array $filter, int $by, string $reason): string
    {
        $reason = self::clip($reason, 200);
        if (mb_strlen($reason) < 5) throw new InvalidArgumentException('indica il motivo dell\'export');
        $meta = $this->stagesMeta(); $src = $this->sources(false);
        $out = "\xEF\xBB\xBF" . implode(';', array_map([self::class, 'csvCell'], ['azienda', 'piva', 'citta', 'provincia', 'settore', 'nome', 'ruolo', 'email', 'telefono', 'fase', 'fonte', 'dettaglio_fonte', 'agente', 'valore', 'chiusura_prevista', 'giorni_in_fase', 'etichette', 'creato'])) . "\r\n";
        $n = 0;
        foreach ($this->leads($filter, 1000) as $r) {
            $l = $this->lead((int)$r['id']); $co = $l['company']; $c = $l['contact'];
            $out .= implode(';', array_map([self::class, 'csvCell'], [$co['name'] ?? '', $co['vat'] ?? '', $co['city'] ?? '', $co['province'] ?? '', $co['sector'] ?? '', $c['anonymized_at'] ? '' : $c['name'], $c['job_title'], $c['email'], $c['phone'],
                $meta[$l['stage']]['label'] ?? $l['stage'], $src[$l['source']] ?? $l['source'], (string)$l['source_detail'], $l['agent_id'] !== null ? $this->staffName((int)$l['agent_id']) : '',
                number_format((int)$l['value_cents'] / 100, 2, ',', ''), (string)($l['expected_close'] ?? ''), (string)$l['days_in_stage'], implode(', ', $l['tags']), (string)$l['created_at']])) . "\r\n";
            $n++;
        }
        $this->logAccess($by, 'export', 'crm:csv', $n . ' lead · ' . $reason);
        return $out;
    }

    // ------------------------------------------------------------------ agente e appuntamenti

    public function setAgent(int $leadId, ?int $agentId, ?int $by): void
    {
        $l = $this->leadRow($leadId);
        $agentId = $this->staffId($agentId);
        $this->q('UPDATE ' . $this->t('leads') . ' SET agent_id=? WHERE id=?', [$agentId, $leadId]);
        $this->activity($leadId, (int)$l['contact_id'], 'system', $agentId === null ? 'Agente tolto' : 'Agente assegnato: ' . $this->staffName($agentId), json_encode(['agent' => $agentId]), $by);
        if ($agentId !== null && $l['stage'] === 'new' && isset($this->stages()['assigned'])) $this->setStage($leadId, 'assigned', $by);
        else $this->touch($leadId);
    }

    /** Fissa un appuntamento (ora di Roma). La fase passa ad "Appuntamento fissato" se il lead era più indietro. */
    public function addAppointment(int $leadId, string $atLocal, string $mode, string $place, ?int $agentId, string $note, ?int $by): int
    {
        $l = $this->leadRow($leadId);
        if (!isset(self::APPOINTMENT_MODES[$mode])) throw new InvalidArgumentException('modalità dell\'appuntamento non valida');
        $d = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $atLocal, new DateTimeZone('Europe/Rome'));
        if (!$d) throw new InvalidArgumentException('data e ora dell\'appuntamento non valide');
        $at = $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $agentId = $this->staffId($agentId) ?? ($l['agent_id'] !== null ? (int)$l['agent_id'] : null);
        $now = $this->now();
        $this->q('INSERT INTO ' . $this->t('appointments') . ' (lead_id, at, mode, place, agent_id, outcome, note_enc, created_by, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)', [
            $leadId, $at, $mode, self::clip($place, 160), $agentId, 'planned', $this->seal(self::clip($note, 1000)), $by, $now, $now]);
        $id = (int)$this->pdo->lastInsertId();
        $this->activity($leadId, (int)$l['contact_id'], 'appointment', self::APPOINTMENT_MODES[$mode] . ($place !== '' ? ' · ' . self::clip($place, 160) : ''), json_encode(['appointment' => $id, 'at' => $at, 'agent' => $agentId]), $by);
        if ($agentId !== null && $l['agent_id'] === null) $this->q('UPDATE ' . $this->t('leads') . ' SET agent_id=? WHERE id=?', [$agentId, $leadId]);
        $order = array_keys($this->stages(false));
        $pos = array_search($l['stage'], $order, true); $target = array_search('appointment', $order, true);
        if ($target !== false && isset($this->stages()['appointment']) && $pos !== false && $pos < $target) $this->setStage($leadId, 'appointment', $by);
        else $this->touch($leadId);
        return $id;
    }

    public function setAppointmentOutcome(int $id, string $outcome, ?int $by): int
    {
        if (!isset(self::APPOINTMENT_OUTCOMES[$outcome])) throw new InvalidArgumentException('esito non valido');
        $a = $this->row('SELECT id, lead_id FROM ' . $this->t('appointments') . ' WHERE id=?', [$id]) ?? throw new InvalidArgumentException('appuntamento non trovato');
        $this->q('UPDATE ' . $this->t('appointments') . ' SET outcome=?, updated_at=? WHERE id=?', [$outcome, $this->now(), $id]);
        $l = $this->leadRow((int)$a['lead_id']);
        $this->activity((int)$a['lead_id'], (int)$l['contact_id'], 'appointment', 'Esito: ' . self::APPOINTMENT_OUTCOMES[$outcome], json_encode(['appointment' => $id, 'outcome' => $outcome]), $by);
        $this->touch((int)$a['lead_id']);
        return (int)$a['lead_id'];
    }

    /** Appuntamenti da oggi in poi (di un agente/utente se indicato). */
    public function appointments(?int $forUser = null, int $limit = 200): array
    {
        $from = gmdate('Y-m-d 00:00:00', ($this->clock)() - 86400);
        $sql = 'SELECT a.id, a.lead_id, a.at, a.mode, a.place, a.agent_id, a.outcome, l.owner_id, co.name company FROM ' . $this->t('appointments') . ' a JOIN ' . $this->t('leads') . ' l ON l.id = a.lead_id LEFT JOIN ' . $this->t('companies') . ' co ON co.id = l.company_id'
            . ' WHERE a.at >= ?' . ($forUser !== null ? ' AND (a.agent_id = ? OR l.owner_id = ? OR l.agent_id = ?)' : '') . ' ORDER BY a.at LIMIT ' . max(1, min(1000, $limit));
        return $this->rows($sql, $forUser !== null ? [$from, $forUser, $forUser, $forUser] : [$from]);
    }
    public function appointmentLead(int $id): ?int { $v = $this->q('SELECT lead_id FROM ' . $this->t('appointments') . ' WHERE id=?', [$id])->fetchColumn(); return $v === false ? null : (int)$v; }
    private function upcomingAppointmentsCount(): int
    {
        try { return (int)$this->q('SELECT COUNT(*) FROM ' . $this->t('appointments') . " WHERE outcome='planned' AND at >= ?", [$this->now()])->fetchColumn(); } catch (PDOException) { return 0; }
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
     *      consents? [purpose => bool], consent_version?, store_id?, seller_id?, note?,
     *      company? [name, vat?, tax_code?, sector?, website?, phone?, email?, address?, zip?, city?, province?, country?] (lead di un'azienda),
     *      job_title? (ruolo del referente), source_detail?, stage? (fase iniziale), agent_id? e owner_id? (utenti del Core),
     *      appointment? [at (Y-m-d\TH:i, ora di Roma), mode, place?, agent_id?, note?]
     * @return array{lead:string, contact:string, lead_id:int, created:bool}
     */
    public function upsertLead(array $in, ?int $byUser = null): array
    {
        $source = (string)($in['source'] ?? '');
        if (!isset($this->sources(false)[$source])) throw new InvalidArgumentException('fonte del lead non valida');
        $email = isset($in['email']) && $in['email'] !== '' ? self::normEmail((string)$in['email']) : null;
        $phone = isset($in['phone']) && $in['phone'] !== '' ? self::normPhone((string)$in['phone']) : null;
        if (isset($in['email']) && $in['email'] !== '' && $email === null) throw new InvalidArgumentException('email non valida');
        if (isset($in['phone']) && $in['phone'] !== '' && $phone === null) throw new InvalidArgumentException('telefono non valido');
        $company = is_array($in['company'] ?? null) && trim((string)($in['company']['name'] ?? '')) !== '' ? $in['company'] : null;
        if ($email === null && $phone === null && $company === null) throw new InvalidArgumentException('serve almeno email o telefono, oppure un\'azienda');
        $ext = isset($in['external_id']) && $in['external_id'] !== '' ? self::clip($in['external_id'], 120) : null;
        $now = $this->now();

        $this->pdo->beginTransaction();
        try {
            if ($ext !== null) {
                $dup = $this->row('SELECT l.id, l.uuid, c.uuid cuuid FROM ' . $this->t('leads') . ' l JOIN ' . $this->t('contacts') . ' c ON c.id=l.contact_id WHERE l.source=? AND l.external_id=?', [$source, $ext]);
                if ($dup) { $this->pdo->commit(); return ['lead' => $dup['uuid'], 'contact' => $dup['cuuid'], 'lead_id' => (int)$dup['id'], 'created' => false]; }
            }
            $companyId = $company !== null ? $this->findOrCreateCompany($company, $byUser) : null;
            $job = self::clip($in['job_title'] ?? '', 80);
            $contact = $this->findContactRow($email, $phone);
            if ($contact === null && $companyId !== null) $contact = $this->findReferentByName($companyId, (string)($in['name'] ?? ''));
            if ($contact === null) {
                $cuuid = self::uuid();
                $this->q('INSERT INTO ' . $this->t('contacts') . ' (uuid, email_hash, phone_hash, name_enc, email_enc, phone_enc, lang, country, store_id, seller_id, created_at, updated_at, company_id, job_title, is_primary) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [
                    $cuuid, $email ? $this->lookupHash('email', $email) : null, $phone ? $this->lookupHash('phone', $phone) : null,
                    $this->seal(self::clip($in['name'] ?? '', 120)), $this->seal($email), $this->seal($phone),
                    self::clip(strtolower((string)($in['lang'] ?? '')), 8), self::clip(strtoupper((string)($in['country'] ?? '')), 2),
                    (int)($in['store_id'] ?? 0), (int)($in['seller_id'] ?? 0), $now, $now, $companyId, $job,
                    $companyId !== null && !$this->companyHasPrimary($companyId) ? 1 : 0,
                ]);
                $contactId = (int)$this->pdo->lastInsertId();
            } else {
                if ($companyId !== null && $contact['company_id'] === null) $this->q('UPDATE ' . $this->t('contacts') . ' SET company_id=?, job_title=CASE WHEN job_title=\'\' THEN ? ELSE job_title END WHERE id=?', [$companyId, $job, (int)$contact['id']]);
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

            $open = $this->row('SELECT id, uuid FROM ' . $this->t('leads') . " WHERE contact_id=? AND stage NOT IN ('customer','lost') ORDER BY id DESC LIMIT 1", [$contactId]);
            if ($open === null && $companyId !== null) $open = $this->row('SELECT id, uuid FROM ' . $this->t('leads') . " WHERE company_id=? AND stage NOT IN ('customer','lost') ORDER BY id DESC LIMIT 1", [$companyId]);
            $srcLabel = $this->sources(false)[$source];
            $meta = json_encode(array_filter(['source' => $source, 'detail' => self::clip($in['source_detail'] ?? '', 120), 'campaign' => self::clip($in['campaign'] ?? '', 120), 'utm_campaign' => self::clip($in['utm_campaign'] ?? '', 80), 'external_id' => $ext]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $agent = $this->staffId($in['agent_id'] ?? null);
            $owner = $this->staffId($in['owner_id'] ?? null);
            if ($open !== null && $ext === null) {
                $leadId = (int)$open['id'];
                $this->q('UPDATE ' . $this->t('leads') . ' SET last_activity_at=?, updated_at=? WHERE id=?', [$now, $now, $leadId]);
                $this->activity($leadId, $contactId, 'system', 'Nuova richiesta: ' . $srcLabel, $meta, $byUser);
                if ($agent !== null && $this->leadRow($leadId)['agent_id'] === null) $this->setAgent($leadId, $agent, $byUser);
                if (!empty($in['tags'])) $this->writeTags($leadId, array_merge($this->tagsOf($leadId), (array)$in['tags']));
                if (!empty($in['note'])) $this->activity($leadId, $contactId, 'message', self::clip($in['note'], 2000), '', $byUser);
                if (!$this->quiet) $this->enqueue('request', $leadId, '', '', $byUser, $source);
                $this->pdo->commit();
                return ['lead' => (string)$open['uuid'], 'contact' => $cuuid, 'lead_id' => $leadId, 'created' => false];
            }
            $stage = (string)($in['stage'] ?? 'new');
            if (!isset($this->stages(false)[$stage]) || $stage === 'lost') $stage = 'new';
            if ($stage === 'new' && $agent !== null && isset($this->stages()['assigned'])) $stage = 'assigned';
            $luuid = self::uuid();
            $this->q('INSERT INTO ' . $this->t('leads') . ' (uuid, contact_id, source, external_id, channel, campaign, utm_source, utm_medium, utm_campaign, stage, store_id, seller_id, created_at, updated_at, last_activity_at, company_id, agent_id, owner_id, source_detail, closed_at, stage_changed_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [
                $luuid, $contactId, $source, $ext, self::clip($in['channel'] ?? '', 20), self::clip($in['campaign'] ?? '', 120),
                self::clip($in['utm_source'] ?? '', 80), self::clip($in['utm_medium'] ?? '', 80), self::clip($in['utm_campaign'] ?? '', 80),
                $stage, (int)($in['store_id'] ?? 0), (int)($in['seller_id'] ?? 0), $now, $now, $now, $companyId, $agent, $owner, self::clip($in['source_detail'] ?? '', 120), $stage === 'customer' ? $now : null, $now,
            ]);
            $leadIdNew = (int)$this->pdo->lastInsertId();
            if (isset($in['value']) || isset($in['expected_close'])) $this->applyDeal($leadIdNew, $in['value'] ?? null, $in['expected_close'] ?? null);
            if (!empty($in['tags'])) $this->writeTags($leadIdNew, (array)$in['tags']);
            $leadId = $leadIdNew;
            $this->activity($leadId, $contactId, 'system', 'Lead creato: ' . $srcLabel . ($agent !== null ? ' · agente ' . $this->staffName($agent) : ''), $meta, $byUser);
            if (!empty($in['note'])) $this->activity($leadId, $contactId, 'message', self::clip($in['note'], 2000), '', $byUser);
            if (is_array($in['appointment'] ?? null) && !empty($in['appointment']['at'])) {
                $ap = $in['appointment'];
                $wasQuiet = $this->quiet; $this->quiet = true; // la fase iniziale fa parte del "nuovo lead"
                try { $this->addAppointment($leadId, (string)$ap['at'], (string)($ap['mode'] ?? 'office'), (string)($ap['place'] ?? ''), $this->staffId($ap['agent_id'] ?? null) ?? $agent, (string)($ap['note'] ?? ''), $byUser); } finally { $this->quiet = $wasQuiet; };
            }
            if (!$this->quiet) $this->enqueue('lead', $leadId, '', '', $byUser);
            $this->pdo->commit();
            return ['lead' => $luuid, 'contact' => $cuuid, 'lead_id' => $leadId, 'created' => true];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    private function findContactRow(?string $email, ?string $phone): ?array
    {
        $c = 'id, uuid, email_hash, phone_hash, name_enc, lang, country, company_id';
        if ($email !== null && ($r = $this->row("SELECT $c FROM " . $this->t('contacts') . ' WHERE email_hash=? AND anonymized_at IS NULL ORDER BY id LIMIT 1', [$this->lookupHash('email', $email)]))) return $r;
        if ($phone !== null && ($r = $this->row("SELECT $c FROM " . $this->t('contacts') . ' WHERE phone_hash=? AND anonymized_at IS NULL ORDER BY id LIMIT 1', [$this->lookupHash('phone', $phone)]))) return $r;
        return null;
    }

    /** Referente già presente nell'azienda con lo stesso nome (per gli inserimenti senza recapiti, es. cold call). */
    private function findReferentByName(int $companyId, string $name): ?array
    {
        $n = mb_strtolower(trim((string)preg_replace('/\s+/', ' ', $name)));
        if ($n === '') return null;
        foreach ($this->rows('SELECT id, uuid, email_hash, phone_hash, name_enc, lang, country, company_id FROM ' . $this->t('contacts') . ' WHERE company_id=? AND anonymized_at IS NULL ORDER BY id', [$companyId]) as $r)
            if (mb_strtolower(trim((string)preg_replace('/\s+/', ' ', $this->unseal($r['name_enc'])))) === $n) return $r;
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
        $me = (int)($user['id'] ?? 0);
        return $can('crm.leads') && $me > 0 && ((int)($lead['owner_id'] ?? 0) === $me || (int)($lead['agent_id'] ?? 0) === $me);
    }

    public function setStage(int $leadId, string $stage, ?int $by, string $reason = ''): void
    {
        if (!isset($this->stages(false)[$stage])) throw new InvalidArgumentException('fase non valida');
        $l = $this->leadRow($leadId);
        if ($l['stage'] === $stage) return;
        $closed = in_array($stage, ['customer', 'lost'], true) ? $this->now() : null;
        $this->q('UPDATE ' . $this->t('leads') . " SET stage=?, closed_at=?, lost_reason=?, stage_changed_at=?, stale_notified='' WHERE id=?", [$stage, $closed, $stage === 'lost' ? self::clip($reason, 120) : '', $this->now(), $leadId]);
        $this->activity($leadId, (int)$l['contact_id'], 'stage', null, json_encode(['from' => $l['stage'], 'to' => $stage, 'reason' => self::clip($reason, 120)], JSON_UNESCAPED_UNICODE), $by);
        if (!$this->quiet) $this->enqueue('stage', $leadId, (string)$l['stage'], $stage, $by, self::clip($reason, 120));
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
        if (!empty($filter['stage']) && isset($this->stages(false)[$filter['stage']])) { $w[] = 'l.stage = ?'; $p[] = $filter['stage']; }
        if (($filter['stage'] ?? '') === 'open') $w[] = "l.stage NOT IN ('customer','lost')";
        if (!empty($filter['source']) && isset($this->sources(false)[$filter['source']])) { $w[] = 'l.source = ?'; $p[] = $filter['source']; }
        if (isset($filter['owner'])) { $w[] = 'l.owner_id = ?'; $p[] = (int)$filter['owner']; }
        if (isset($filter['agent'])) { $w[] = 'l.agent_id = ?'; $p[] = (int)$filter['agent']; }
        if (isset($filter['mine'])) { $w[] = '(l.owner_id = ? OR l.agent_id = ?)'; $p[] = (int)$filter['mine']; $p[] = (int)$filter['mine']; }
        if (isset($filter['company'])) { $w[] = 'l.company_id = ?'; $p[] = (int)$filter['company']; }
        if (!empty($filter['tag'])) { $w[] = 'EXISTS (SELECT 1 FROM ' . $this->t('tags') . ' tg WHERE tg.lead_id = l.id AND tg.tag = ?)'; $p[] = self::normTag((string)$filter['tag']); }
        if (!empty($filter['q'])) {
            $e = self::normEmail((string)$filter['q']); $ph = $e === null ? self::normPhone((string)$filter['q']) : null;
            if ($e !== null || $ph !== null) {
                $w[] = $e !== null ? 'c.email_hash = ?' : 'c.phone_hash = ?';
                $p[] = $e !== null ? $this->lookupHash('email', $e) : $this->lookupHash('phone', $ph);
            } else { $w[] = '(LOWER(co.name) LIKE ? OR co.vat = ?)'; $p[] = '%' . mb_strtolower(trim((string)$filter['q'])) . '%'; $p[] = trim((string)$filter['q']); }
        }
        $sql = 'SELECT l.id, l.uuid, l.source, l.channel, l.campaign, l.stage, l.owner_id, l.agent_id, l.company_id, l.created_at, l.last_activity_at, l.value_cents, l.expected_close, l.stage_changed_at, c.name_enc, c.email_enc, c.phone_enc, c.country, c.lang, c.anonymized_at, c.job_title, co.name company_name, co.city company_city,'
            . ' (SELECT MIN(a.at) FROM ' . $this->t('appointments') . " a WHERE a.lead_id = l.id AND a.outcome = 'planned') next_appointment"
            . ' FROM ' . $this->t('leads') . ' l JOIN ' . $this->t('contacts') . ' c ON c.id = l.contact_id LEFT JOIN ' . $this->t('companies') . ' co ON co.id = l.company_id'
            . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY l.last_activity_at DESC, l.id DESC LIMIT ' . max(1, min(1000, $limit));
        $out = [];
        $meta = $this->stagesMeta();
        $rows = $this->rows($sql, $p);
        $tags = $this->tagsFor(array_map(fn($r) => (int)$r['id'], $rows));
        foreach ($rows as $r) {
            $name = $this->unseal($r['name_enc']);
            $days = $this->daysSince((string)($r['stage_changed_at'] ?? $r['created_at']));
            $rot = $meta[$r['stage']]['rot'] ?? 0;
            $out[] = ['id' => (int)$r['id'], 'uuid' => $r['uuid'], 'source' => $r['source'], 'channel' => $r['channel'], 'campaign' => $r['campaign'], 'stage' => $r['stage'],
                'owner_id' => $r['owner_id'] === null ? null : (int)$r['owner_id'], 'agent_id' => $r['agent_id'] === null ? null : (int)$r['agent_id'], 'created_at' => $r['created_at'], 'last_activity_at' => $r['last_activity_at'],
                'value_cents' => (int)$r['value_cents'], 'expected_close' => $r['expected_close'], 'days_in_stage' => $days, 'stale' => $rot > 0 && $days > $rot && !in_array($r['stage'], self::CLOSED_STAGES, true),
                'tags' => $tags[(int)$r['id']] ?? [], 'company_id' => $r['company_id'] === null ? null : (int)$r['company_id'], 'company' => (string)($r['company_name'] ?? ''), 'company_city' => (string)($r['company_city'] ?? ''), 'job_title' => (string)$r['job_title'], 'next_appointment' => $r['next_appointment'],
                'name' => $r['anonymized_at'] ? 'Contatto anonimo' : ($name !== '' ? $name : '—'),
                'email' => self::maskEmail($this->unseal($r['email_enc'])), 'phone' => self::maskPhone($this->unseal($r['phone_enc'])), 'country' => $r['country'], 'lang' => $r['lang']];
        }
        if (!empty($filter['stale'])) $out = array_values(array_filter($out, fn($r) => $r['stale']));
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
        $l['contact']['job_title'] = (string)($c['job_title'] ?? '');
        $l['company'] = $l['company_id'] !== null ? $this->company((int)$l['company_id']) : null;
        $l['tags'] = $this->tagsOf($leadId);
        $l['days_in_stage'] = $this->daysSince((string)($l['stage_changed_at'] ?? $l['created_at']));
        $rot = $this->stagesMeta()[$l['stage']]['rot'] ?? 0;
        $l['stale'] = $rot > 0 && $l['days_in_stage'] > $rot && !in_array($l['stage'], self::CLOSED_STAGES, true);
        $l['appointments'] = $this->rows('SELECT id, at, mode, place, agent_id, outcome, note_enc FROM ' . $this->t('appointments') . ' WHERE lead_id=? ORDER BY at DESC', [$leadId]);
        foreach ($l['appointments'] as &$ap) { $ap['note'] = $this->unseal($ap['note_enc']); unset($ap['note_enc']); } unset($ap);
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
        $stages = array_fill_keys(array_keys($this->stages(false)), 0);
        foreach ($this->rows('SELECT stage, COUNT(*) n FROM ' . $this->t('leads') . ' GROUP BY stage') as $r) $stages[$r['stage']] = (int)$r['n'];
        $open = 0; foreach ($stages as $k => $n) if (!in_array($k, self::CLOSED_STAGES, true)) $open += $n;
        $sources = [];
        foreach ($this->rows('SELECT source, COUNT(*) n FROM ' . $this->t('leads') . ' WHERE created_at >= ? GROUP BY source ORDER BY n DESC', [$since]) as $r) $sources[$r['source']] = (int)$r['n'];
        $won = (int)$this->q('SELECT COUNT(*) FROM ' . $this->t('leads') . " WHERE stage='customer' AND closed_at >= ?", [$since])->fetchColumn();
        return ['stages' => $stages, 'open' => $open, 'appointments_next' => $this->upcomingAppointmentsCount(), 'new_last_days' => array_sum($sources), 'sources_last_days' => $sources,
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
        $this->q('UPDATE ' . $this->t('leads') . " SET external_id=NULL, campaign='', lost_reason=CASE WHEN stage NOT IN ('customer','lost') THEN 'anonimizzato' ELSE lost_reason END, stage=CASE WHEN stage NOT IN ('customer','lost') THEN 'lost' ELSE stage END WHERE contact_id=?", [$contactId]);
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
