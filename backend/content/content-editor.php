<?php
declare(strict_types=1);
/**
 * TPS Core — editor dei contenuti (Decap CMS) sull'archivio del Core.
 *
 * Decap CMS (open source, MIT) è l'interfaccia: lo serve il Core da /backend/editor/ con un backend proprio
 * (backend/editor/tps-editor.js) che parla con questa classe tramite ./?editor_api=1. Niente GitHub, niente account
 * esterni: utenti, password, TOTP, sessioni e ruoli sono quelli del pannello operativo del Core.
 *
 * Formato di un contenuto per Decap (i18n "single_file", un file JSON per contenuto con tutte le lingue):
 *   path  "<tipo>/<slug>.json"
 *   raw   {"it": {<campi>, "body": "...", "_stato": "draft|published|scheduled", "_pubblica_il": "AAAA-MM-GG HH:mm",
 *                 "_slug": "<slug>", "_rev": <revisione>},
 *          "en": {<campi traducibili>, "body": "..."}, "pl": {...}}
 * Lo stato di bozza (`draft`) del contratto deriva da `_stato`. Le traduzioni salvate da una persona diventano
 * "rivista" e "non automatica"; una lingua lasciata vuota resta mancante; una lingua non toccata resta com'era.
 *
 * Ruoli (catalogo del Core), come nel plugin 1.0:
 *   Amministratore operativo  posts.manage, pages.manage, media.manage  tutto, script compresi
 *   Responsabile editoriale   posts.review, media.manage                 scrive, traduce, pubblica gli articoli
 *   Editor                    posts.draft, media.upload                  scrive e traduce bozze, carica foto e video
 *   Autore                    posts.own.draft                            scrive e traduce solo le proprie bozze
 */
final class TpsContentEditor
{
    private const TR_FIXED = ['kind', 'lang', 'source', 'source_hash', 'machine', 'reviewed'];
    private const META = ['_stato', '_pubblica_il', '_slug', '_rev'];
    private const RESERVED_AUTHORS = ['claude', 'autopilot', 'import', 'scheduler'];
    public const TIMEZONE = 'Europe/Rome';
    private const LABELS = [
        'slug' => 'Indirizzo in questa lingua (solo traduzioni)', 'title' => 'Titolo', 'description' => 'Descrizione (Google e anteprime)', 'published' => 'Data di pubblicazione', 'updated' => 'Aggiornato il',
        'author' => 'Autore', 'social' => 'Testo per i social', 'blocks' => 'Blocchi della pagina', 'scripts' => 'Script aggiuntivi', 'foto' => 'Foto',
        'photo' => 'Foto', 'tipo' => 'Tipo', 'zona' => 'Zona', 'stagione' => 'Stagione', 'persone' => 'Persone', 'difficolta' => 'Difficoltà',
        'ammollo_ore' => 'Ammollo (ore)', 'preparazione_min' => 'Preparazione (minuti)', 'cottura_min' => 'Cottura (minuti)', 'ingredienti' => 'Ingredienti',
        'nome' => 'Nome', 'qta' => 'Quantità', 'dispensa' => 'Prodotto della dispensa (indirizzo)', 'da_casa' => 'Da avere in casa', 'passi' => 'Procedimento',
        'correlate' => 'Contenuti correlati (indirizzi)', 'chef' => 'Chef', 'sezione' => 'Sezione', 'verificato' => 'Verificato il', 'categoria' => 'Categoria',
        'conservazione' => 'Conservazione', 'ordine' => 'Ordine nell\'elenco', 'h1' => 'Titolo nella pagina (H1)', 'noindex' => 'Non indicizzare su Google',
        'caption' => 'Didascalia', 'wide' => 'A tutta larghezza', 'photos' => 'Foto', 'id' => 'Video (indirizzo o codice)', 'start' => 'Inizio (secondi)', 'src' => 'File o indirizzo',
        'poster' => 'Foto di copertina', 'md' => 'Testo', 'code' => 'Codice', 'placement' => 'Posizione', 'async' => 'async', 'defer' => 'defer', 'module' => 'Modulo ES',
        'summary' => 'Sommario', 'payoff' => 'Payoff', 'cover_alt' => 'Testo alternativo della copertina',
    ];
    private const BLOCK_LABELS = ['text' => 'Testo', 'photo' => 'Foto', 'gallery' => 'Galleria di foto', 'youtube' => 'Video YouTube', 'vimeo' => 'Video Vimeo', 'video' => 'Video caricato',
        'src' => 'Script esterno', 'inline' => 'Script nella pagina'];

    /**
     * @param array{types:list<string>,languages:array{source:string,targets:list<string>},labels:array<string,string>} $cfg
     * @param array{id:int,username:string,can:callable(string):bool} $user
     * @param list<array{id:string,alt:string,src:string}> $photos foto del manifesto del sito (content-schemas/photos.json)
     * @param ?TpsPagePublisher $pages scrittore delle pagine del Core (fase 2): i tipi che gestisce vanno online al salvataggio
     */
    public function __construct(private readonly TpsContentStore $store, private readonly array $cfg, private readonly TpsContentMedia $media,
        private readonly array $user, private readonly string $privateDir, private readonly array $photos = [], private readonly ?Closure $clock = null,
        private readonly ?TpsPagePublisher $pages = null, private readonly ?TpsPreview $preview = null) {}

    // ------------------------------------------------------------------ permessi

    private function can(string ...$perms): bool
    {
        foreach ($perms as $p) if (($this->user['can'])($p)) return true;
        return false;
    }
    public function canUse(): bool { return $this->can('posts.manage', 'posts.publish', 'posts.review', 'posts.draft', 'posts.own.draft', 'pages.manage'); }
    private function canPublish(string $type): bool { return $type === 'pages' ? $this->can('pages.manage') : $this->can('posts.manage', 'posts.publish', 'posts.review'); }
    private function canScripts(): bool { return $this->can('posts.manage', 'pages.manage'); }
    /** Eliminare un contenuto: solo gli amministratori (decisione del titolare del 04/12/2026). */
    private function canDelete(string $type): bool { return $type === 'pages' ? $this->can('pages.manage') : $this->can('posts.manage'); }
    private function canUpload(): bool { return $this->can('media.manage', 'media.upload', 'posts.manage', 'pages.manage'); }
    /** Può modificare questo contenuto (null = nuovo)? Chi non pubblica modifica solo bozze; l'Autore solo le proprie. */
    private function canEdit(string $type, ?array $item): bool
    {
        if ($this->canPublish($type)) return true;
        if ($type === 'pages') return false;
        if ($item && $item['status'] !== 'draft') return false;
        if ($this->can('posts.draft')) return true;
        return $this->can('posts.own.draft') && (!$item || $item['created_by'] === $this->author());
    }
    private function visibleTypes(): array
    {
        return array_values(array_filter($this->cfg['types'], fn($t) => $t === 'pages' ? $this->can('pages.manage') : $this->can('posts.manage', 'posts.publish', 'posts.review', 'posts.draft', 'posts.own.draft')));
    }
    public function author(): string
    {
        $n = preg_replace('/[^A-Za-z0-9_.@-]/', '', (string)$this->user['username']) ?? '';
        if (strlen($n) < 2) $n = 'utente-' . (int)$this->user['id'];
        return in_array(strtolower($n), self::RESERVED_AUTHORS, true) ? 'op.' . $n : substr($n, 0, 80);
    }

    // ------------------------------------------------------------------ API (chiamata da backend/editor/tps-editor.js)

    /** @return array<string,mixed> risposta JSON */
    public function handle(array $req, array $files = []): array
    {
        if (!$this->canUse()) throw new TpsContentDenied('non hai i permessi per l\'editor');
        $op = (string)($req['op'] ?? '');
        return match ($op) {
            'me' => ['name' => (string)$this->user['username'], 'login' => $this->author()],
            'config' => ['config' => $this->config()],
            'entries' => ['entries' => $this->entries($this->type((string)($req['type'] ?? '')))],
            'entry' => $this->entry((string)($req['path'] ?? '')),
            'save' => $this->save((string)($req['path'] ?? ''), (string)($req['raw'] ?? ''), (string)($req['newPath'] ?? '')),
            'media' => ['media' => $this->mediaList()],
            'photos' => ['photos' => $this->photoList()],
            'upload' => $this->upload($req, $files),
            'media_delete' => $this->mediaDelete((string)($req['id'] ?? ''), (string)($req['path'] ?? '')),
            'history' => $this->history((string)($req['path'] ?? '')),
            'delete' => $this->delete((string)($req['path'] ?? ''), isset($req['redirect']) && is_string($req['redirect']) && trim($req['redirect']) !== '' ? (string)$req['redirect'] : null),
            'preview' => $this->preview((string)($req['type'] ?? ''), (string)($req['slug'] ?? ''), (string)($req['raw'] ?? ''), (string)($req['lang'] ?? '')),
            default => throw new InvalidArgumentException('operazione sconosciuta'),
        };
    }

    private function type(string $type): string
    {
        if (!in_array($type, $this->visibleTypes(), true)) throw new InvalidArgumentException('tipo non valido o non autorizzato');
        return $type;
    }

    /** "<tipo>/<slug>.json" → [tipo, slug] */
    private function parsePath(string $path): array
    {
        if (!preg_match('~^([a-z][a-z0-9_-]{1,39})/([a-z0-9]+(?:-[a-z0-9]+)*)\.json$~D', $path, $m)) throw new InvalidArgumentException('percorso non valido');
        return [$this->type($m[1]), $m[2]];
    }

    private function translatable(string $type): array
    {
        $tr = $this->store->schema('translations');
        $own = $this->store->schema($type);
        return array_values(array_filter(array_keys($tr->properties()), fn($k) => !in_array($k, self::TR_FIXED, true) && $k !== '$schema'
            && ($own->has($k) || ($k === 'h1' && $type === 'pages') || ($k === 'slug' && $this->translatedSlugs($type)))));
    }

    /** Il tipo ha l'indirizzo tradotto per lingua (types.json, translated_slugs). */
    private function translatedSlugs(string $type): bool { return in_array($type, $this->cfg['translated_slugs'] ?? [], true); }

    /**
     * Indirizzo di un contenuto ricavato dal titolo: minuscole, senza accenti né segni (anche polacchi), parole unite da
     * trattini, al più 70 caratteri tagliando fra le parole.
     */
    public static function slugify(string $title): string
    {
        $t = strtr(mb_strtolower(trim($title)), ['ł' => 'l', 'ß' => 'ss', 'æ' => 'ae', 'ø' => 'o', 'œ' => 'oe', 'đ' => 'd', 'ð' => 'd', 'þ' => 'th', '\'' => '', '’' => '', 'ʼ' => '']);
        if (class_exists(Normalizer::class)) $t = preg_replace('/\p{Mn}+/u', '', (string)Normalizer::normalize($t, Normalizer::FORM_D)) ?? $t;
        else { $x = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t); if (is_string($x)) $t = strtolower($x); }
        $t = trim((string)preg_replace('/[^a-z0-9]+/', '-', $t), '-');
        if (strlen($t) > 70) { $t = substr($t, 0, 71); $t = str_contains($t, '-') ? substr($t, 0, (int)strrpos($t, '-')) : substr($t, 0, 70); }
        return trim($t, '-');
    }

    /**
     * Testo da cui ricavare l'indirizzo: il nome del prodotto (dispensa) se c'è, altrimenti il titolo senza il sottotitolo
     * dopo i due punti o il trattino ("Dried Calabrian beans: varieties, soaking…" → "Dried Calabrian beans").
     */
    public static function slugSource(array $data): string
    {
        $t = trim((string)($data['nome'] ?? ''));
        if ($t === '') $t = trim((string)($data['title'] ?? ''));
        $t = preg_split('/\s*(?::|\s[–—-]\s|\|)\s*/u', $t)[0] ?? $t;
        return trim($t);
    }

    /**
     * Indirizzi tradotti mancanti (traduzioni già pubblicate senza indirizzo nella lingua): elenco proposto e, con $apply,
     * salvataggio con i redirect 301 dal vecchio indirizzo. Comando: content-run.php slugs [--apply].
     * @return list<array{type:string,slug:string,lang:string,title:string,proposed:string}>
     */
    public function fillTranslatedSlugs(bool $apply, array $overrides = []): array
    {
        $out = [];
        foreach ($this->cfg['types'] as $type) {
            if (!$this->translatedSlugs($type)) continue;
            foreach ($this->store->list($type) as $c) foreach ($this->cfg['languages']['targets'] as $lang) {
                $tr = $this->store->translation($type, $c['slug'], $lang);
                if (!$tr || (is_string($tr['data']['slug'] ?? null) && $tr['data']['slug'] !== '')) continue;
                $data = array_diff_key($tr['data'], array_flip(self::TR_FIXED));
                // correzione scritta dal titolare ("tipo/slug/lingua=indirizzo"): vale come indirizzo scritto a mano
                $in = $data;
                if (isset($overrides["$type/{$c['slug']}/$lang"])) $in['slug'] = $overrides["$type/{$c['slug']}/$lang"];
                [$new, $from] = $this->translationSlug($type, $c['slug'], $lang, $in, $data);
                $proposed = (string)($new['slug'] ?? $c['slug']);
                $out[] = ['type' => $type, 'slug' => $c['slug'], 'lang' => $lang, 'title' => (string)($tr['data']['title'] ?? ''), 'proposed' => $proposed];
                if (!$apply || $proposed === $c['slug']) continue;
                $this->store->transaction(function () use ($type, $c, $lang, $tr, $new, $from) {
                    $this->store->saveTranslation($type, $c['slug'], $lang, array_intersect_key($tr['data'], array_flip(self::TR_FIXED)) + $new, $tr['body'], $this->author());
                    if ($from !== null) $this->store->addRedirect($type, $lang, $from, $c['slug']);
                });
            }
        }
        if ($apply && array_filter($out, fn($x) => $x['proposed'] !== $x['slug'])) contentRequestPublish($this->privateDir, $this->author(), true);
        return $out;
    }

    /** Indirizzo effettivo di ogni contenuto del tipo nella lingua (tradotto o italiano). @return array<string,string> slug italiano → indirizzo */
    private function effectiveSlugs(string $type, string $lang): array
    {
        $out = [];
        foreach ($this->store->list($type) as $c) {
            $tr = $this->store->translation($type, $c['slug'], $lang);
            $ts = is_string($tr['data']['slug'] ?? null) && $tr['data']['slug'] !== '' ? $tr['data']['slug'] : $c['slug'];
            $out[$c['slug']] = $ts;
        }
        return $out;
    }

    /** Campi del contratto mostrati nell'editor (lo stato di bozza deriva da _stato; gli script solo agli amministratori). */
    private function fieldNames(string $type): array
    {
        return array_values(array_filter(array_keys($this->store->schema($type)->properties()), fn($n) => $n !== 'draft' && $n !== '$schema' && ($n !== 'scripts' || $this->canScripts())));
    }

    private function localTime(?string $utc): string
    {
        if (!$utc) return '';
        $d = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
        return $d->setTimezone(new DateTimeZone(self::TIMEZONE))->format('Y-m-d H:i');
    }

    private function entryRaw(array $item): string
    {
        $type = $item['type'];
        $src = $this->cfg['languages']['source'];
        $it = $item['data'];
        unset($it['draft']);
        $it['body'] = $item['body'];
        $it['_stato'] = $item['status'];
        $it['_pubblica_il'] = $this->localTime($item['publish_at']);
        $it['_slug'] = $item['slug'];
        $it['_rev'] = $item['revision'];
        $out = [$src => $it];
        foreach ($this->cfg['languages']['targets'] as $lang) {
            $tr = $this->store->translation($type, $item['slug'], $lang);
            // Decap vuole tutte le lingue nel file: una traduzione mancante è un oggetto vuoto (salvato vuoto, resta mancante).
            if (!$tr) { $out[$lang] = new stdClass(); continue; }
            $d = array_intersect_key($tr['data'], array_flip($this->translatable($type)));
            $d['body'] = $tr['body'];
            $out[$lang] = $d;
        }
        return json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /** @return list<array{path:string,raw:string}> */
    public function entries(string $type): array
    {
        return array_map(fn($i) => ['path' => "$type/{$i['slug']}.json", 'raw' => $this->entryRaw($i)], $this->store->list($type));
    }

    /** Contenuto per Decap. Inesistente = {missing: true}: Decap lo chiede per sapere se un indirizzo nuovo è libero. */
    public function entry(string $path): array
    {
        [$type, $slug] = $this->parsePath($path);
        $item = $this->store->get($type, $slug);
        if (!$item) return ['path' => $path, 'missing' => true];
        return ['path' => $path, 'raw' => $this->entryRaw($item)];
    }

    /** Toglie i valori vuoti scritti dall'interfaccia (stringhe vuote, null, liste vuote non obbligatorie) e converte i numeri. */
    private function clean(TpsContentSchema $schema, array $node, mixed $v): mixed
    {
        $node = $schema->deref($node);
        if (isset($node['anyOf']) && is_array($v)) {
            foreach ($node['anyOf'] as $alt) {
                $alt = $schema->deref($alt);
                $disc = null;
                foreach (['type', 'kind'] as $k) if (isset($alt['properties'][$k]['enum']) && ($v[$k] ?? null) === $alt['properties'][$k]['enum'][0]) $disc = $alt;
                if ($disc) return $this->clean($schema, $disc, $v);
            }
            return $v;
        }
        $t = $node['type'] ?? null;
        if ($t === 'object' && is_array($v)) {
            $out = [];
            foreach ($v as $k => $x) {
                if (!isset($node['properties'][$k])) { if (($node['additionalProperties'] ?? true) !== false) $out[$k] = $x; continue; }
                $c = $this->clean($schema, $node['properties'][$k], $x);
                if ($c === null || $c === '' || ($c === [] && !in_array($k, (array)($node['required'] ?? []), true))) continue;
                $out[$k] = $c;
            }
            return $out;
        }
        if ($t === 'array' && is_array($v)) {
            $items = $node['items'] ?? [];
            $out = [];
            foreach (array_values($v) as $x) { $c = $this->clean($schema, is_array($items) ? $items : [], $x); if ($c !== null && $c !== '') $out[] = $c; }
            return $out;
        }
        if (($t === 'integer' || $t === 'number') && is_string($v)) return $v === '' ? null : (is_numeric($v) ? ($t === 'integer' ? (int)$v : $v + 0) : $v);
        if ($t === 'string' && is_string($v)) return trim($v) === '' ? null : str_replace("\r\n", "\n", $v);
        return $v;
    }

    /** Blocchi YouTube e Vimeo: si può incollare l'indirizzo completo del video, si salva solo il codice. */
    public static function videoIds(array $blocks): array
    {
        foreach ($blocks as $i => $b) {
            if (!is_array($b) || !is_string($b['id'] ?? null)) continue;
            $id = trim($b['id']);
            if (($b['type'] ?? '') === 'youtube' && preg_match('~(?:youtu\.be/|[?&]v=|/embed/|/shorts/|/live/)([A-Za-z0-9_-]{11})~', $id, $m)) $id = $m[1];
            if (($b['type'] ?? '') === 'vimeo' && preg_match('~vimeo\.com/(?:video/)?(\d{6,12})~', $id, $m)) $id = $m[1];
            $blocks[$i]['id'] = $id;
        }
        return $blocks;
    }

    /** Dati del contratto dal modulo: parte dai dati salvati e cambia solo i campi mostrati nell'editor. */
    private function merge(string $schemaName, array $names, array $current, array $sent): array
    {
        if (isset($sent['blocks']) && is_array($sent['blocks'])) $sent['blocks'] = self::videoIds($sent['blocks']);
        $schema = $this->store->schema($schemaName);
        $out = $current;
        foreach ($names as $n) {
            $node = $schema->properties()[$n] ?? null;
            if ($node === null) continue;
            $v = array_key_exists($n, $sent) ? $this->clean($schema, $node, $sent[$n]) : null;
            if ($v === null || $v === '' || ($v === [] && !array_key_exists($n, $current))) { unset($out[$n]); continue; }
            // Un booleano spento che prima mancava resta assente (stessi dati, stessa pagina).
            if ($v === false && !array_key_exists($n, $current) && !in_array($n, $schema->required(), true)) continue;
            $out[$n] = $v;
        }
        return $out;
    }

    public function save(string $path, string $raw, string $newPath = ''): array
    {
        [$type, $slug] = $this->parsePath($path);
        if ($newPath !== '' && $newPath !== $path) throw new InvalidArgumentException('per cambiare indirizzo usa il campo "Indirizzo"');
        $doc = json_decode($raw, true, 64);
        $src = $this->cfg['languages']['source'];
        if (!is_array($doc) || !is_array($doc[$src] ?? null)) throw new InvalidArgumentException('contenuto non valido');
        $it = $doc[$src];
        $cur = $this->store->get($type, $slug);
        if (!$this->canEdit($type, $cur)) throw new TpsContentDenied('non hai il permesso di modificare questo contenuto');
        if ($cur && (int)($it['_rev'] ?? -1) !== $cur['revision']) throw new RuntimeException('il contenuto è stato modificato da un altro salvataggio (revisione ' . $cur['revision'] . '): ricarica la pagina, le tue modifiche restano nel backup locale dell\'editor');
        $schema = $this->store->schema($type);
        $data = $this->merge($type, $this->fieldNames($type), $cur['data'] ?? [], $it);
        if (!$this->canScripts() && isset($cur['data']['scripts'])) $data['scripts'] = $cur['data']['scripts'];

        $status = (string)($it['_stato'] ?? 'draft');
        if (!in_array($status, ['draft', 'published', 'scheduled'], true)) throw new TpsContentInvalid(['stato: non valido']);
        if (!$this->canPublish($type)) $status = 'draft';
        $at = null;
        if ($status === 'scheduled') {
            $local = trim((string)($it['_pubblica_il'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}$/D', $local)) throw new TpsContentInvalid(['programmazione: indica data e ora di pubblicazione']);
            $at = (new DateTimeImmutable(str_replace('T', ' ', $local), new DateTimeZone(self::TIMEZONE)))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i');
            if ($at <= gmdate('Y-m-d H:i', $this->clock ? ($this->clock)() : time())) $status = 'published';
        }
        if ($schema->has('draft')) $data['draft'] = $status === 'draft';
        $body = str_replace("\r\n", "\n", (string)($it['body'] ?? ''));

        // Cambio di indirizzo (solo contenuti esistenti, chi gestisce): redirect 301 dal vecchio indirizzo.
        $to = strtolower(trim((string)($it['_slug'] ?? $slug)));
        $renamed = null;
        if ($cur && $to !== '' && $to !== $slug) {
            if (!$this->canPublish($type)) throw new TpsContentDenied('solo chi pubblica può cambiare l\'indirizzo');
            if (!TpsContentStore::renameAvailable($type)) throw new TpsContentInvalid([TpsContentStore::RENAME_PENDING]);
            $renamed = $to;
        }

        // Pagine scritte dal Core: un contenuto nuovo o con l'indirizzo cambiato non può prendere l'indirizzo di un'altra pagina.
        if ($this->pages?->handles($type) && (!$cur || $renamed !== null)) {
            try { $clash = $this->pages->conflict($type, $renamed ?? $slug); } catch (InvalidArgumentException $e) { throw new TpsContentInvalid(['indirizzo: ' . $e->getMessage()]); }
            if ($clash !== null) throw new TpsContentInvalid(["indirizzo: $clash è già usato da un'altra pagina del sito, scegline un altro"]);
        }

        $author = $this->author();
        $notes = [];
        $from = $slug;
        $result = $this->store->transaction(function () use ($type, &$slug, $data, $body, $author, $status, $at, $cur, $doc, $src, $renamed, &$notes) {
            if ($renamed !== null) { $this->store->rename($type, $slug, $renamed, $author); $slug = $renamed; $notes[] = 'indirizzo cambiato con redirect 301'; }
            $r = $this->store->save($type, $slug, $data, $body, $author, $status, $at);
            foreach ($this->cfg['languages']['targets'] as $lang) {
                $t = $doc[$lang] ?? null;
                if (!is_array($t)) continue;
                $tr = $this->saveTranslation($type, $slug, $lang, $t);
                if ($tr !== null && $tr !== 'unchanged') $notes[] = 'traduzione ' . strtoupper($lang) . ' salvata';
            }
            return $r;
        });
        $changed = $result !== 'unchanged' || $notes;
        $item = $this->store->get($type, $slug);
        // SEO: l'indirizzo dovrebbe contenere le parole del titolo (avviso, non blocca: gli indirizzi già indicizzati non si cambiano a cuor leggero)
        $words = array_filter(explode('-', self::slugify((string)($item['data']['title'] ?? ''))), fn($w) => strlen($w) > 3);
        if ($words && !array_intersect($words, explode('-', $slug))) $notes[] = 'attenzione: l\'indirizzo "' . $slug . '" non contiene parole del titolo; per Google conviene che le contenga';
        $done = 'Salvato: il sito si aggiorna entro pochi minuti.';
        if ($changed) {
            // Pagine scritte dal Core (fase 2): online subito, nell'ambiente in cui si edita. Se la scrittura fallisce resta la
            // pubblicazione via GitHub, così il salvataggio non va mai perso.
            if ($this->pages?->handles($type)) {
                try {
                    $this->pages->publish($type, $slug, $renamed !== null ? [$from] : []);
                    $done = 'Salvato: la pagina è già aggiornata sul sito.';
                } catch (Throwable $e) {
                    error_log('TPS pagine ' . $type . '/' . $slug . ': ' . get_class($e) . ' ' . $e->getMessage());
                    contentRequestPublish($this->privateDir, $author, true);
                    $done = 'Salvato, ma la pagina non è stata scritta dal Core (' . mb_substr($e->getMessage(), 0, 120) . '): il sito si aggiorna con la pubblicazione entro pochi minuti.';
                }
            } else contentRequestPublish($this->privateDir, $author, $status !== 'draft' || ($cur && $cur['status'] !== 'draft'));
        }
        return ['result' => $result, 'path' => "$type/$slug.json", 'raw' => $this->entryRaw($item), 'renamed' => $renamed,
            'notice' => ($changed ? ($status === 'draft' ? 'Bozza salvata.' : ($status === 'scheduled' ? 'Programmato: va online il ' . $this->localTime($item['publish_at']) . '.' : $done)) : 'Nessuna modifica.')
                . ($notes ? ' (' . implode(', ', $notes) . ')' : '')];
    }

    /**
     * Elimina un contenuto con le traduzioni (solo amministratori). Le pagine scritte dal Core si tolgono subito; per gli altri
     * tipi la pubblicazione toglie le pagine (anche dalla sitemap e dalla ricerca) e il ponte dai Markdown non le ripesca.
     */
    public function delete(string $path, ?string $redirect = null): array
    {
        [$type, $slug] = $this->parsePath($path);
        if (!$this->canDelete($type)) throw new TpsContentDenied('solo gli amministratori possono eliminare un contenuto');
        $cur = $this->store->get($type, $slug) ?? throw new TpsContentNotFound('contenuto inesistente');
        if ($redirect !== null) {
            // "reindirizza a": indirizzo (o percorso/URL incollato) del contenuto che resta, dello stesso tipo
            $redirect = strtolower(trim($redirect));
            if (preg_match('~([a-z0-9]+(?:-[a-z0-9]+)*)/?(?:[?#].*)?$~', $redirect, $m)) $redirect = $m[1];
            if ($redirect === $slug || !$this->store->get($type, $redirect)) throw new TpsContentInvalid(["reindirizza a: \"$redirect\" non è un contenuto di questa sezione (scrivi l'indirizzo della pagina che resta)"]);
            if (!TpsContentStore::renameAvailable($type)) throw new TpsContentInvalid([TpsContentStore::RENAME_PENDING]);
        }
        $this->store->delete($type, $slug, $this->author(), $redirect);
        $online = $cur['status'] !== 'draft';
        if ($this->pages?->handles($type)) {
            try { $this->pages->publish($type, $slug); return ['ok' => true, 'notice' => $redirect ? "Eliminato: il vecchio indirizzo porta a \"$redirect\" con un redirect 301." : 'Eliminato: la pagina è già stata tolta dal sito.']; }
            catch (Throwable $e) { error_log("TPS pagine $type/$slug (eliminazione): " . $e->getMessage()); }
        }
        contentRequestPublish($this->privateDir, $this->author(), $online);
        return ['ok' => true, 'notice' => $redirect ? "Eliminato: con la pubblicazione, entro pochi minuti, il vecchio indirizzo porterà a \"$redirect\" con un redirect 301." : 'Eliminato: la pagina sparisce dal sito con la pubblicazione, entro pochi minuti.'];
    }

    /**
     * Anteprima vera: la pagina del sito con i dati del modulo, anche non salvati (TpsPreview). Scrive l'HTML nella cartella
     * privata (uno per utente, sostituito a ogni anteprima) e torna l'indirizzo del pannello che lo mostra.
     */
    public function preview(string $type, string $slug, string $raw, string $lang): array
    {
        $type = $this->type($type);
        if (!$this->preview) throw new RuntimeException('anteprima non disponibile: serve una pubblicazione del sito');
        if ($slug !== '' && !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) $slug = '';
        $doc = json_decode($raw, true, 64);
        $src = $this->cfg['languages']['source'];
        if (!is_array($doc) || !is_array($doc[$src] ?? null)) throw new InvalidArgumentException('contenuto non valido');
        $langs = array_values(array_unique([$src, ...$this->cfg['languages']['targets']]));
        if (!in_array($lang, $langs, true)) $lang = $src;
        $values = $doc[$src];
        $body = (string)($values['body'] ?? '');
        $t = $lang !== $src && is_array($doc[$lang] ?? null) ? $doc[$lang] : [];
        $translated = (bool)array_filter($t, fn($v) => $v !== null && $v !== '' && $v !== []);
        if ($translated) {
            foreach ($t as $k => $v) {
                if ($v === null || $v === '' || $v === [] || $k === 'body') continue;
                if ($k === 'ingredienti' && is_array($v) && is_array($values['ingredienti'] ?? null)) {
                    foreach ($v as $i => $x) if (is_array($x) && is_array($values['ingredienti'][$i] ?? null)) $values['ingredienti'][$i] = array_merge($values['ingredienti'][$i], array_filter($x, fn($y) => $y !== null && $y !== ''));
                    continue;
                }
                $values[$k] = $v;
            }
            if (trim((string)($t['body'] ?? '')) !== '') $body = (string)$t['body'];
        }
        if ($type === 'pages' && trim((string)($values['h1'] ?? '')) === '') $values['h1'] = $values['title'] ?? '';
        if (isset($values['blocks']) && is_array($values['blocks'])) $values['blocks'] = self::videoIds($values['blocks']);
        $slug = $slug !== '' ? $slug : (string)($values['_slug'] ?? '');
        $html = $this->preview->render($type, $slug !== '' ? $slug : 'anteprima', $lang, $values, str_replace("\r\n", "\n", $body));
        $dir = contentDataDir($this->privateDir) . '/preview';
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('cartella dell\'anteprima non disponibile');
        $me = 'u' . (int)$this->user['id'];
        foreach (glob($dir . '/*.html') ?: [] as $f) if (str_starts_with(basename($f), $me . '-') || filemtime($f) < time() - 3600) @unlink($f);
        $name = $me . '-' . bin2hex(random_bytes(12));
        TpsPagePublisher::atomic($dir . '/' . $name . '.html', $html);
        @chmod($dir . '/' . $name . '.html', 0600);
        return ['url' => './?editor_preview=' . $name, 'lang' => $lang, 'langs' => $langs, 'translated' => $lang === $src || $translated];
    }

    /** HTML di un'anteprima dell'utente (null se non esiste o non è sua). */
    public static function previewFile(string $privateDir, int $userId, string $name): ?string
    {
        if (!preg_match('/^u(\d+)-[a-f0-9]{24}$/D', $name, $m) || (int)$m[1] !== $userId) return null;
        $f = rtrim($privateDir, '/') . '/content/preview/' . $name . '.html';
        return is_file($f) && !is_link($f) ? (string)file_get_contents($f) : null;
    }

    /** null = lingua lasciata vuota (resta mancante). */
    private function saveTranslation(string $type, string $slug, string $lang, array $t): ?string
    {
        $names = $this->translatable($type);
        $cur = $this->store->translation($type, $slug, $lang);
        $curData = array_diff_key($cur['data'] ?? [], array_flip(self::TR_FIXED));
        // Ingredienti: nelle traduzioni solo nome e quantità.
        if (isset($t['ingredienti']) && is_array($t['ingredienti'])) $t['ingredienti'] = array_map(fn($x) => is_array($x) ? array_intersect_key($x, ['nome' => 1, 'qta' => 1]) : $x, $t['ingredienti']);
        $data = $this->merge('translations', $names, $curData, $t);
        $body = str_replace("\r\n", "\n", (string)($t['body'] ?? ''));
        if (!$cur && !array_diff_key($data, ['slug' => 1]) && trim($body) === '') return null;
        $redirectFrom = null;
        if ($this->translatedSlugs($type)) [$data, $redirectFrom] = $this->translationSlug($type, $slug, $lang, $data, $curData);
        if ($cur && $data == $curData && $body === $cur['body']) return 'unchanged';
        $data = ['kind' => $type, 'lang' => $lang, 'source' => $slug, 'source_hash' => $this->store->sourceHash($type, $slug), 'machine' => false, 'reviewed' => true] + $data;
        $r = $this->store->saveTranslation($type, $slug, $lang, $data, $body, $this->author());
        // l'indirizzo nella lingua è cambiato: 301 dal vecchio (scritto dalla build del sito)
        if ($redirectFrom !== null) $this->store->addRedirect($type, $lang, $redirectFrom, $slug);
        return $r;
    }

    /**
     * Indirizzo tradotto: quello scritto, altrimenti quello già salvato, altrimenti ricavato dal titolo tradotto (così ogni
     * pagina tradotta ha l'indirizzo della sua lingua). Uguale all'italiano → nessun indirizzo proprio. Un indirizzo scritto a
     * mano già usato da un'altra pagina nella stessa lingua è rifiutato; quello ricavato dal titolo prende -2, -3…
     * @return array{0:array,1:?string} dati, indirizzo vecchio da reindirizzare (o null)
     */
    private function translationSlug(string $type, string $slug, string $lang, array $data, array $curData): array
    {
        $prev = is_string($curData['slug'] ?? null) ? $curData['slug'] : '';
        $typed = strtolower(trim((string)($data['slug'] ?? '')));
        $manual = $typed !== '' && $typed !== $prev;
        $want = $typed !== '' ? self::slugify($typed) : ($prev !== '' ? $prev : self::slugify(self::slugSource($data + $curData)));
        if ($manual && $want !== $typed) throw new TpsContentInvalid(["indirizzo " . strtoupper($lang) . ": solo lettere minuscole senza accenti, numeri e trattini (per esempio \"$want\")"]);
        if ($want === '' || $want === $slug) { unset($data['slug']); $want = $slug; }
        else {
            $taken = array_flip(array_values(array_diff_key($this->effectiveSlugs($type, $lang), [$slug => 1])));
            if (isset($taken[$want])) {
                if ($manual) throw new TpsContentInvalid(["indirizzo " . strtoupper($lang) . ": \"$want\" è già usato da un'altra pagina in questa lingua, scegline un altro"]);
                $base = $want; for ($i = 2; isset($taken[$want]) || $want === $slug; $i++) $want = "$base-$i";
            }
            $data['slug'] = $want;
        }
        $old = $prev !== '' ? $prev : $slug;
        return [$data, $old !== $want ? $old : null];
    }

    public function history(string $path): array
    {
        [$type, $slug] = $this->parsePath($path);
        return ['history' => array_slice($this->store->history($type, $slug), 0, 30)];
    }

    // ------------------------------------------------------------------ media

    public function mediaList(): array
    {
        return array_map(fn($m) => ['id' => $m['id'], 'name' => basename($m['src']), 'path' => ltrim($m['src'], '/'), 'url' => $m['src'], 'kind' => $m['kind'],
            'alt' => $m['alt'], 'size' => $m['bytes'], 'width' => $m['width'], 'height' => $m['height']], $this->store->listMedia());
    }

    /** Foto scelte per id: manifesto del sito + foto caricate. */
    public function photoList(): array
    {
        $out = [];
        foreach ($this->store->listMedia() as $m) if ($m['kind'] === 'image') $out[$m['id']] = ['id' => $m['id'], 'alt' => $m['alt'], 'src' => $m['src'], 'own' => true];
        foreach ($this->photos as $p) if (is_array($p) && is_string($p['id'] ?? null) && !isset($out[$p['id']])) $out[$p['id']] = ['id' => $p['id'], 'alt' => (string)($p['alt'] ?? ''), 'src' => (string)($p['src'] ?? ''), 'own' => false];
        ksort($out);
        return array_values($out);
    }

    public function upload(array $req, array $files): array
    {
        if (!$this->canUpload()) throw new TpsContentDenied('non puoi caricare file');
        if (($req['rights'] ?? '') !== '1') throw new TpsContentInvalid(['conferma di avere i diritti sul file']);
        $f = $files['file'] ?? null;
        if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $code = is_array($f) ? (int)($f['error'] ?? 4) : 4;
            throw new RuntimeException(in_array($code, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'file troppo grande per il server (limite ' . ini_get('upload_max_filesize') . ')' : 'file non ricevuto (errore ' . $code . ')');
        }
        $tmp = (string)$f['tmp_name'];
        $uploaded = is_uploaded_file($tmp);
        if (!$uploaded && !defined('TPS_CONTENT_TEST')) throw new RuntimeException('caricamento non valido');
        $name = (string)($f['name'] ?? 'file');
        $id = strtolower(trim((string)($req['id'] ?? '')));
        if ($id === '') {
            $base = TpsContentMedia::idFromName($name);
            $id = $base;
            $taken = array_column($this->store->listMedia(), 'id');
            for ($i = 2; in_array($id, $taken, true) || in_array($id, array_column($this->photos, 'id'), true); $i++) $id = $base . '-' . $i;
        }
        $m = $this->media->store($tmp, $name, (int)$f['size'], ['id' => $id, 'alt' => (string)($req['alt'] ?? ''), 'author' => (string)($req['author'] ?? ''), 'license' => (string)($req['license'] ?? '')], $this->author(), $uploaded);
        contentRequestPublish($this->privateDir, $this->author(), false);
        return ['media' => ['id' => $m['id'], 'name' => basename($m['src']), 'path' => ltrim($m['src'], '/'), 'url' => $m['src'], 'kind' => $m['kind'], 'alt' => (string)($req['alt'] ?? ''),
            'size' => (int)$f['size'], 'width' => $m['width'], 'height' => $m['height']]];
    }

    public function mediaDelete(string $id, string $path): array
    {
        if (!$this->can('media.manage')) throw new TpsContentDenied('solo chi gestisce i media può eliminare file');
        if ($id === '' && $path !== '') foreach ($this->store->listMedia() as $m) if (ltrim($m['src'], '/') === ltrim($path, '/')) $id = $m['id'];
        $this->media->delete($id);
        return ['ok' => true];
    }

    // ------------------------------------------------------------------ configurazione di Decap CMS

    private function label(string $name): string { return self::LABELS[$name] ?? ucfirst(str_replace('_', ' ', $name)); }

    private static function isDate(array $node): bool
    {
        foreach ((array)($node['anyOf'] ?? []) as $a) if (($a['format'] ?? '') === 'date' || ($a['format'] ?? '') === 'date-time') return true;
        return in_array($node['format'] ?? '', ['date', 'date-time'], true);
    }
    private static function isPhoto(string $name, array $node): bool
    {
        return in_array($name, ['foto', 'photo', 'poster'], true) || ($node['pattern'] ?? '') === '^[a-z0-9][a-z0-9-]{1,80}$' && $name !== 'dispensa';
    }

    /** Campo di Decap dal nodo dello schema. */
    private function field(TpsContentSchema $schema, string $name, array $node, bool $required, bool $i18n): array
    {
        $node = $schema->deref($node);
        // Obbligatorio per Decap solo se il campo non si traduce: per i campi traducibili Decap lo pretenderebbe in ogni
        // lingua e una traduzione mancante bloccherebbe il salvataggio. Il Core controlla comunque tutto con lo schema.
        $f = ['name' => $name, 'label' => $this->label($name), 'required' => $required && !$i18n, 'i18n' => $i18n];
        if ($required && $i18n) $f['hint'] = 'Obbligatorio in italiano';
        if (self::isDate($node)) return $f + ['widget' => 'datetime', 'format' => 'YYYY-MM-DD', 'date_format' => 'DD/MM/YYYY', 'time_format' => false, 'picker_utc' => true];
        if (isset($node['anyOf'])) {
            $key = null; $types = [];
            foreach ($node['anyOf'] as $alt) {
                $alt = $schema->deref($alt);
                foreach (['type', 'kind'] as $k) if (isset($alt['properties'][$k]['enum'])) $key = $k;
                if (!$key) continue;
                $tname = (string)$alt['properties'][$key]['enum'][0];
                $sub = [];
                foreach ($alt['properties'] as $pn => $pv) if ($pn !== $key) $sub[] = $this->field($schema, $pn, $pv, in_array($pn, (array)($alt['required'] ?? []), true), $i18n);
                $types[] = ['name' => $tname, 'label' => self::BLOCK_LABELS[$tname] ?? $tname, 'widget' => 'object', 'fields' => $sub];
            }
            return $key ? $f + ['widget' => 'list', 'types' => $types, 'typeKey' => $key] : $f + ['widget' => 'string'];
        }
        $t = $node['type'] ?? 'string';
        if ($t === 'array') {
            $items = $schema->deref((array)($node['items'] ?? []));
            if (isset($items['anyOf'])) return $this->field($schema, $name, ['anyOf' => $items['anyOf']], $required, $i18n);
            if (($items['type'] ?? '') === 'object') {
                $sub = [];
                foreach ((array)($items['properties'] ?? []) as $pn => $pv) $sub[] = $this->field($schema, $pn, $pv, in_array($pn, (array)($items['required'] ?? []), true), $i18n);
                return $f + ['widget' => 'list', 'fields' => $sub, 'summary' => '{{fields.' . ($sub[0]['name'] ?? 'nome') . '}}'];
            }
            if (self::isPhoto($name === 'photos' ? 'photo' : $name, $items)) return $f + ['widget' => 'list', 'field' => ['name' => 'photo', 'label' => 'Foto', 'widget' => 'tps-photo']];
            return $f + ['widget' => 'list', 'field' => ['name' => $name, 'label' => $this->label($name), 'widget' => $name === 'passi' ? 'text' : 'string']];
        }
        if ($t === 'object') {
            $sub = [];
            foreach ((array)($node['properties'] ?? []) as $pn => $pv) $sub[] = $this->field($schema, $pn, $pv, in_array($pn, (array)($node['required'] ?? []), true), $i18n);
            return $f + ['widget' => 'object', 'fields' => $sub];
        }
        if ($t === 'boolean') return $f + ['widget' => 'boolean', 'default' => (bool)($node['default'] ?? false)];
        if ($t === 'integer' || $t === 'number') return $f + ['widget' => 'number', 'value_type' => $t === 'integer' ? 'int' : 'float'] + (isset($node['minimum']) ? ['min' => $node['minimum']] : []) + (isset($node['maximum']) ? ['max' => $node['maximum']] : []);
        if (isset($node['enum'])) return $f + ['widget' => 'select', 'options' => array_values($node['enum'])];
        if (self::isPhoto($name, $node)) return $f + ['widget' => 'tps-photo'];
        if ($name === 'md' || $name === 'body') return $f + ['widget' => 'markdown', 'buttons' => ['bold', 'italic', 'link', 'heading-two', 'heading-three', 'quote', 'bulleted-list', 'numbered-list'], 'editor_components' => [], 'modes' => ['rich_text', 'raw']];
        if ($name === 'src' && str_contains((string)($node['pattern'] ?? ''), 'mp4')) return $f + ['widget' => 'file', 'hint' => 'Video MP4 o WebM caricato, oppure indirizzo https', 'media_library' => ['allow_multiple' => false]];
        if ($name === 'code') return $f + ['widget' => 'text'];
        if ($name === 'id') { unset($f['hint']); return $f + ['widget' => 'string', 'hint' => 'Incolla l\'indirizzo del video: si salva solo il codice']; }
        $max = (int)($node['maxLength'] ?? 0);
        if ($max > 0) $f['hint'] = trim(($f['hint'] ?? '') . ' · massimo ' . $max . ' caratteri', ' ·');
        return $f + ['widget' => ($max > 200 || in_array($name, ['description', 'social', 'caption'], true)) ? 'text' : 'string'];
    }

    /** Configurazione di Decap CMS per questo utente (collezioni, campi e lingue dagli schemi del progetto). */
    public function config(): array
    {
        $langs = $this->cfg['languages'];
        $collections = [];
        foreach ($this->visibleTypes() as $type) {
            $schema = $this->store->schema($type);
            $tr = $this->translatable($type);
            $req = $schema->required();
            $fields = [];
            foreach ($this->fieldNames($type) as $n) $fields[] = $this->field($schema, $n, $schema->properties()[$n], in_array($n, $req, true), in_array($n, $tr, true));
            if ($this->translatedSlugs($type)) $fields[] = ['name' => 'slug', 'label' => $this->label('slug'), 'widget' => 'string', 'required' => false, 'i18n' => true,
                'hint' => 'Solo nelle traduzioni (in italiano vale «Indirizzo della pagina»). Vuoto: si ricava dal titolo tradotto. Cambiarlo crea un redirect 301 dal vecchio indirizzo.'];
            $fields[] = ['name' => 'body', 'label' => 'Testo', 'widget' => 'markdown', 'required' => false, 'i18n' => true,
                'buttons' => ['bold', 'italic', 'link', 'heading-two', 'heading-three', 'quote', 'bulleted-list', 'numbered-list'], 'editor_components' => [], 'modes' => ['rich_text', 'raw']];
            $states = [['label' => 'Bozza (visibile solo nell\'anteprima)', 'value' => 'draft']];
            if ($this->canPublish($type)) { $states[] = ['label' => 'Pubblicato', 'value' => 'published']; $states[] = ['label' => 'Programmato', 'value' => 'scheduled']; }
            $fields[] = ['name' => '_stato', 'label' => 'Stato', 'widget' => 'select', 'options' => $states, 'default' => 'draft', 'i18n' => false];
            if ($this->canPublish($type)) $fields[] = ['name' => '_pubblica_il', 'label' => 'Pubblica il (solo se Programmato, ora italiana)', 'widget' => 'datetime', 'format' => 'YYYY-MM-DD HH:mm', 'date_format' => 'DD/MM/YYYY', 'time_format' => 'HH:mm', 'picker_utc' => true, 'required' => false, 'i18n' => false];
            $fields[] = ['name' => '_slug', 'label' => 'Indirizzo della pagina', 'widget' => 'string', 'required' => false, 'i18n' => false,
                'hint' => TpsContentStore::renameAvailable($type) ? 'Per un contenuto nuovo si ricava dal titolo. Cambiarlo su un contenuto pubblicato crea un redirect 301 dal vecchio indirizzo.'
                    : 'Per un contenuto nuovo si ricava dal titolo. Il cambio di indirizzo di un contenuto esistente arriva con la pubblicazione dal Core.'];
            $fields[] = ['name' => '_rev', 'label' => 'Revisione', 'widget' => 'hidden', 'required' => false, 'i18n' => false];
            $collections[] = ['name' => $type, 'label' => $this->cfg['labels'][$type] ?? ucfirst($type), 'label_singular' => $this->cfg['labels'][$type] ?? ucfirst($type),
                'folder' => $type, 'extension' => 'json', 'format' => 'json', 'create' => $this->canEdit($type, null), 'delete' => $this->canDelete($type),
                'identifier_field' => 'title', 'slug' => '{{slug}}', 'summary' => '{{title}}', 'sortable_fields' => array_values(array_intersect(['published', 'title', 'ordine'], $this->fieldNames($type))),
                'i18n' => true, 'fields' => $fields];
        }
        return ['backend' => ['name' => 'tps'], 'load_config_file' => false, 'locale' => 'it', 'publish_mode' => 'simple',
            'media_folder' => 'media', 'public_folder' => '/media', 'site_url' => '/', 'display_url' => '/', 'show_preview_links' => false,
            'slug' => ['encoding' => 'ascii', 'clean_accents' => true, 'sanitize_replacement' => '-'],
            'i18n' => ['structure' => 'single_file', 'locales' => array_values(array_unique([$langs['source'], ...$langs['targets']])), 'default_locale' => $langs['source']],
            'collections' => $collections];
    }
}

final class TpsContentDenied extends RuntimeException {}
final class TpsContentNotFound extends RuntimeException {}
