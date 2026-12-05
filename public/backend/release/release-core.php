<?php
declare(strict_types=1);
/**
 * TPS Core — Pubblicazione in produzione ("TPS Release"). Handover "TPS First Deploy & Production Release" del 04/12/2026.
 *
 * Il pannello tecnico dello STAGING (sezione "Pubblicazione", permesso updates.manage) avvia il workflow comune
 * .github/workflows/tps-release.yml del repository del progetto, con il commit che gira sullo staging, e ne segue lo stato.
 *   update   pubblica il commit collaudato sullo staging in produzione (backup, build, deploy, migrazioni, verifica)
 *   install  prima installazione della produzione (ambiente, Core, verifica); l'indicizzazione resta spenta fino all'esito
 * Il Core non tocca mai cPanel né la produzione: tutto passa da GitHub Actions (segreti nei GitHub Secrets).
 * Token GitHub: fine-grained, un solo repository, "Actions: read and write" + "Contents: read"; cifrato con la chiave
 * d'istanza in <privato>/release/github-token.enc, mai mostrato di nuovo.
 * Configurazione del progetto: backend/site.php, chiave "release" (repository, branch, workflow) e "host" degli ambienti.
 * Stato: <privato>/release/state.json (una pubblicazione alla volta) e history.json (ultime 30).
 */
require_once __DIR__ . '/../backup/backup-core.php';

final class TpsRelease
{
    public const STATES = ['configure' => 'Da configurare', 'ready' => 'Pronto', 'authorized' => 'Autorizzato', 'building' => 'In compilazione',
        'deploying' => 'In pubblicazione', 'verifying' => 'In verifica', 'done' => 'Pubblicato', 'error' => 'Errore', 'restored' => 'Ripristinato'];
    private const ACTIVE = ['authorized', 'building', 'deploying', 'verifying'];
    private const API = 'https://api.github.com';

    /** @param ?Closure(string,string,?array):array $http chiamata a GitHub (prove): metodo, percorso, corpo → [codice, json] */
    public function __construct(private readonly array $site, private readonly string $privateDir, private readonly string $siteRoot,
        private readonly ?Closure $http = null, private readonly ?Closure $fetch = null, private readonly ?Closure $clock = null) {}

    // ------------------------------------------------------------------ configurazione

    /** @return array{repository:string,branch:string,workflow:string} */
    public function config(): array
    {
        $r = is_array($this->site['release'] ?? null) ? $this->site['release'] : [];
        $repo = (string)($r['repository'] ?? '');
        $branch = (string)($r['branch'] ?? 'main');
        $wf = (string)($r['workflow'] ?? 'tps-release.yml');
        if (!preg_match('~^[A-Za-z0-9_.-]{1,39}/[A-Za-z0-9_.-]{1,100}$~D', $repo) || !preg_match('~^[A-Za-z0-9._/-]{1,100}$~D', $branch) || !preg_match('/^[a-z0-9_.-]{1,80}\.ya?ml$/D', $wf))
            throw new RuntimeException('configurazione della pubblicazione mancante in backend/site.php (release: repository, branch, workflow)');
        return ['repository' => $repo, 'branch' => $branch, 'workflow' => $wf];
    }

    public function productionUrl(): string
    {
        $h = (string)($this->site['environments']['production']['host'] ?? '');
        if ($h === '') throw new RuntimeException('dominio di produzione mancante in backend/site.php');
        return 'https://' . $h;
    }

    private function dir(): string
    {
        $d = rtrim($this->privateDir, '/') . '/release';
        if (!is_dir($d) && !@mkdir($d, 0700, true) && !is_dir($d)) throw new RuntimeException('cartella privata della pubblicazione non disponibile');
        return $d;
    }

    private function now(): int { return $this->clock ? ($this->clock)() : time(); }

    // ------------------------------------------------------------------ token GitHub (cifrato)

    public function saveToken(string $token): void
    {
        $token = trim($token);
        if (!preg_match('/^(github_pat_[A-Za-z0-9_]{40,255}|gh[pousr]_[A-Za-z0-9]{30,255})$/D', $token)) throw new InvalidArgumentException('token GitHub non valido: incolla il token intero (inizia con github_pat_)');
        $f = $this->dir() . '/github-token.enc';
        $tmp = $f . '.' . bin2hex(random_bytes(4));
        file_put_contents($tmp, bkpSeal($token, bkpKey($this->privateDir)));
        chmod($tmp, 0600);
        rename($tmp, $f);
    }

    public function removeToken(): void { $f = $this->dir() . '/github-token.enc'; if (is_file($f)) unlink($f); }

    public function hasToken(): bool { return is_file(rtrim($this->privateDir, '/') . '/release/github-token.enc'); }

    private function token(): string
    {
        $f = rtrim($this->privateDir, '/') . '/release/github-token.enc';
        if (!is_file($f)) throw new RuntimeException('token GitHub non impostato');
        return bkpUnseal(bkpPrivate($f), bkpKey($this->privateDir));
    }

    // ------------------------------------------------------------------ GitHub

    /** @return array{0:int,1:array} */
    private function gh(string $method, string $path, ?array $body = null): array
    {
        if ($this->http) return ($this->http)($method, $path, $body);
        $ch = curl_init(self::API . $path);
        $h = ['Accept: application/vnd.github+json', 'X-GitHub-Api-Version: 2022-11-28', 'User-Agent: TPS-Core-Release', 'Authorization: Bearer ' . $this->token()];
        if ($body !== null) $h[] = 'Content-Type: application/json';
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false] + ($body !== null ? [CURLOPT_POSTFIELDS => json_encode($body, JSON_THROW_ON_ERROR)] : []));
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($res === false) throw new RuntimeException("GitHub non raggiungibile ($err)");
        $j = $res === '' ? [] : json_decode((string)$res, true);
        return [$code, is_array($j) ? $j : []];
    }

    private function ghOk(string $method, string $path, ?array $body = null): array
    {
        [$code, $j] = $this->gh($method, $path, $body);
        if ($code === 401) throw new RuntimeException('GitHub: token non valido o scaduto (rigeneralo e incollalo di nuovo)');
        if ($code === 403 || $code === 404) throw new RuntimeException("GitHub: accesso negato a $path (il token deve valere per il repository, con \"Actions: read and write\" e \"Contents: read\")");
        if ($code >= 400) throw new RuntimeException("GitHub: errore $code " . mb_substr((string)($j['message'] ?? ''), 0, 160));
        return $j;
    }

    /** Ultimo commit del branch di sviluppo. */
    public function branchHead(): string
    {
        $c = $this->config();
        $j = $this->ghOk('GET', "/repos/{$c['repository']}/commits/" . rawurlencode($c['branch']));
        return (string)($j['sha'] ?? '');
    }

    /** Modifiche fra la versione in produzione e quella candidata. @return list<array{sha:string,message:string}> */
    public function changes(string $from, string $to): array
    {
        if (!self::isSha($from) || !self::isSha($to) || $from === $to) return [];
        $c = $this->config();
        $j = $this->ghOk('GET', "/repos/{$c['repository']}/compare/$from...$to");
        $out = [];
        foreach (array_reverse((array)($j['commits'] ?? [])) as $x) {
            $msg = strtok((string)($x['commit']['message'] ?? ''), "\n");
            if (str_starts_with((string)$msg, 'Merge ')) continue;
            $out[] = ['sha' => substr((string)$x['sha'], 0, 7), 'message' => mb_substr((string)$msg, 0, 140)];
        }
        return array_slice($out, 0, 40);
    }

    // ------------------------------------------------------------------ versioni

    public static function isSha(?string $s): bool { return is_string($s) && preg_match('/^[a-f0-9]{40}$/D', $s) === 1; }

    /** Commit che gira sullo staging (version.txt scritto dal deploy). */
    public function stagingVersion(): ?string
    {
        $f = rtrim($this->siteRoot, '/') . '/version.txt';
        $v = is_file($f) ? trim((string)file_get_contents($f)) : '';
        return self::isSha($v) ? $v : null;
    }

    /** Commit in produzione: null = produzione non installata (o non raggiungibile). */
    public function productionVersion(): ?string
    {
        $url = $this->productionUrl() . '/version.txt';
        if ($this->fetch) $v = ($this->fetch)($url);
        else {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false]);
            $v = curl_exec($ch);
            $ok = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 200;
            curl_close($ch);
            if (!$ok) $v = '';
        }
        $v = trim((string)$v);
        return self::isSha($v) ? $v : null;
    }

    // ------------------------------------------------------------------ stato

    public function state(): array
    {
        $f = rtrim($this->privateDir, '/') . '/release/state.json';
        $s = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
        return is_array($s) ? $s : ['status' => $this->hasToken() ? 'ready' : 'configure'];
    }

    private function saveState(array $s): void
    {
        $f = $this->dir() . '/state.json';
        $tmp = $f . '.' . bin2hex(random_bytes(4));
        file_put_contents($tmp, json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        chmod($tmp, 0600);
        rename($tmp, $f);
    }

    public function history(): array
    {
        $f = rtrim($this->privateDir, '/') . '/release/history.json';
        $h = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
        return is_array($h) ? $h : [];
    }

    private function remember(array $s): void
    {
        $h = $this->history();
        array_unshift($h, array_intersect_key($s, array_flip(['request', 'mode', 'sha', 'from', 'by', 'at', 'finished_at', 'status', 'run_url', 'error'])));
        $f = $this->dir() . '/history.json';
        file_put_contents($f, json_encode(array_slice($h, 0, 30), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        @chmod($f, 0600);
    }

    public function busy(): bool
    {
        $s = $this->state();
        return in_array($s['status'] ?? '', self::ACTIVE, true) && ($this->now() - (int)($s['at_ts'] ?? 0)) < 3 * 3600;
    }

    /**
     * Controllo preliminare (solo lettura): cosa si pubblicherebbe e perché si può o non si può.
     * @return array{mode:string,candidate:?string,production:?string,staging:?string,head:?string,problems:list<string>,changes:list<array>}
     */
    public function preflight(): array
    {
        $problems = [];
        try { $this->config(); } catch (Throwable $e) { $problems[] = $e->getMessage(); }
        if (!$this->hasToken()) $problems[] = 'token GitHub non impostato';
        $staging = $this->stagingVersion();
        $prod = $this->productionVersion();
        $head = null;
        if (!$problems) { try { $head = $this->branchHead(); } catch (Throwable $e) { $problems[] = $e->getMessage(); } }
        if ($staging === null) $problems[] = 'versione dello staging non leggibile (version.txt): pubblica prima lo staging';
        elseif ($head !== null && $head !== $staging) $problems[] = 'lo staging non gira sull\'ultimo commit del branch ' . ($this->config()['branch'] ?? '') . ': aspetta che la pubblicazione dello staging finisca e collaudalo';
        if ($staging !== null && $prod === $staging) $problems[] = 'la produzione ha già questa versione';
        if ($this->busy()) $problems[] = 'una pubblicazione è già in corso';
        $changes = [];
        if (!$problems && $prod !== null && $staging !== null) { try { $changes = $this->changes($prod, $staging); } catch (Throwable) {} }
        return ['mode' => $prod === null ? 'install' : 'update', 'candidate' => $staging, 'production' => $prod, 'staging' => $staging, 'head' => $head, 'problems' => $problems, 'changes' => $changes];
    }

    /**
     * Avvia la pubblicazione del commit $sha (deve essere quello del controllo preliminare mostrato).
     * $install: per la prima installazione le impronte SHA-256 (64 esadecimali) del token di attivazione ("attivazione")
     * e della chiave del collegamento con lo staging ("collegamento"): i segreti veri non lasciano mai lo staging.
     */
    public function start(string $sha, string $by, array $install = []): array
    {
        $p = $this->preflight();
        if ($p['problems']) throw new RuntimeException(implode('; ', $p['problems']));
        if ($sha !== $p['candidate']) throw new RuntimeException('la versione dello staging è cambiata: ricarica la pagina e controlla di nuovo');
        $extra = [];
        if ($p['mode'] === 'install') {
            foreach (['attivazione', 'collegamento'] as $k) {
                $v = (string)($install[$k] ?? '');
                if (!preg_match('/^[a-f0-9]{64}$/D', $v)) throw new RuntimeException('prima installazione: impronta "' . $k . '" mancante');
                $extra[$k] = $v;
            }
        }
        $c = $this->config();
        $request = gmdate('YmdHis', $this->now()) . '-' . bin2hex(random_bytes(4));
        $s = ['status' => 'authorized', 'request' => $request, 'mode' => $p['mode'], 'sha' => $sha, 'from' => $p['production'], 'by' => $by,
            'at' => gmdate('Y-m-d H:i:s', $this->now()), 'at_ts' => $this->now(), 'run_id' => null, 'run_url' => null, 'step' => null, 'error' => null];
        $this->saveState($s);
        try {
            [$code, $j] = $this->gh('POST', "/repos/{$c['repository']}/actions/workflows/" . rawurlencode($c['workflow']) . '/dispatches',
                ['ref' => $c['branch'], 'inputs' => ['mode' => $p['mode'], 'sha' => $sha, 'request' => $request] + $extra]);
            if ($code !== 204) throw new RuntimeException("GitHub ha rifiutato l'avvio del workflow (errore $code " . mb_substr((string)($j['message'] ?? ''), 0, 120) . ')');
        } catch (Throwable $e) {
            $s['status'] = 'error'; $s['error'] = $e->getMessage(); $s['finished_at'] = gmdate('Y-m-d H:i:s', $this->now());
            $this->saveState($s); $this->remember($s);
            throw $e;
        }
        return $s;
    }

    /** Aggiorna lo stato dal workflow su GitHub. */
    public function refresh(): array
    {
        $s = $this->state();
        if (!in_array($s['status'] ?? '', self::ACTIVE, true)) return $s;
        $c = $this->config();
        if (empty($s['run_id'])) {
            $j = $this->ghOk('GET', "/repos/{$c['repository']}/actions/workflows/" . rawurlencode($c['workflow']) . '/runs?event=workflow_dispatch&per_page=15');
            foreach ((array)($j['workflow_runs'] ?? []) as $r) {
                if (str_contains((string)($r['display_title'] ?? ''), '[' . $s['request'] . ']')) { $s['run_id'] = (int)$r['id']; $s['run_url'] = (string)$r['html_url']; break; }
            }
            if (empty($s['run_id'])) {
                if ($this->now() - (int)$s['at_ts'] > 900) { $s['status'] = 'error'; $s['error'] = 'il workflow non è partito entro 15 minuti'; $s['finished_at'] = gmdate('Y-m-d H:i:s', $this->now()); $this->remember($s); }
                $this->saveState($s);
                return $s;
            }
        }
        $run = $this->ghOk('GET', "/repos/{$c['repository']}/actions/runs/" . (int)$s['run_id']);
        $jobs = (array)($this->ghOk('GET', "/repos/{$c['repository']}/actions/runs/" . (int)$s['run_id'] . '/jobs?per_page=50')['jobs'] ?? []);
        $s['status'] = self::statusFrom($run, $jobs);
        $s['step'] = null;
        foreach ($jobs as $job) if (($job['status'] ?? '') === 'in_progress') { $s['step'] = (string)$job['name']; break; }
        if (!in_array($s['status'], self::ACTIVE, true)) {
            $failed = array_values(array_filter($jobs, fn($j) => in_array($j['conclusion'] ?? '', ['failure', 'timed_out', 'cancelled'], true)));
            $s['error'] = $s['status'] === 'done' ? null : ($failed ? 'non riuscito: ' . implode(', ', array_map(fn($j) => (string)$j['name'], $failed)) : 'workflow ' . ($run['conclusion'] ?? 'interrotto'));
            $s['finished_at'] = gmdate('Y-m-d H:i:s', $this->now());
            $this->remember($s);
        }
        $this->saveState($s);
        return $s;
    }

    /** Stato del pannello dal workflow e dai suoi job (nomi dei job: Controllo, Compilazione, Pubblicazione, Verifica, Ripristino). */
    public static function statusFrom(array $run, array $jobs): string
    {
        // job dei workflow chiamati: "Pubblicazione / build" → conta la parte dopo l'ultima "/"
        $name = function (array $j): string { $n = mb_strtolower((string)($j['name'] ?? '')); $p = strrpos($n, ' / '); return $p === false ? $n : substr($n, $p + 3); };
        if (($run['status'] ?? '') === 'completed') {
            if (($run['conclusion'] ?? '') === 'success') return 'done';
            foreach ($jobs as $j) if (str_contains($name($j), 'ripristino') && ($j['conclusion'] ?? '') === 'success') return 'restored';
            return 'error';
        }
        $phase = 'authorized';
        foreach ($jobs as $j) {
            if (!in_array($j['status'] ?? '', ['in_progress', 'completed'], true)) continue;
            $n = $name($j);
            if (str_contains($n, 'verifica')) $phase = 'verifying';
            elseif (str_contains($n, 'cpanel') || str_contains($n, 'pubblicazione') || str_contains($n, 'installazione')) { if ($phase !== 'verifying') $phase = 'deploying'; }
            elseif (str_contains($n, 'build') || str_contains($n, 'contenuti') || str_contains($n, 'compilazione')) { if (!in_array($phase, ['verifying', 'deploying'], true)) $phase = 'building'; }
        }
        return $phase;
    }
}

/** Pubblicazione dell'ambiente corrente (il pannello tecnico dello staging la avvia). */
function tpsRelease(string $privateDir): TpsRelease
{
    return new TpsRelease(webCoreSiteDefinition(), $privateDir, dirname(__DIR__, 2));
}
