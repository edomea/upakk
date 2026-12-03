<?php
declare(strict_types=1);
/**
 * TPS Content Editor 1.0 — redazione nel pannello operativo del Core (Runtime 1.1).
 *
 * Sezioni: Post (articoli di ogni tipo del progetto tranne le pagine), Pagine (pagine libere multilingua), Media (foto e video).
 * Moduli generati dagli schemi del progetto (backend/content-schemas/), traduzioni per lingua, blocchi (testo, foto, galleria,
 * YouTube, Vimeo, video) e script aggiuntivi, stato bozza/pubblicato/programmato, revisioni con ripristino, cambio di indirizzo
 * con redirect 301. Ogni salvataggio chiede la ripubblicazione del sito (publish-request.json, letto dal workflow del progetto).
 *
 * Ruoli (catalogo del Core):
 *   Amministratore operativo  posts.manage, pages.manage, media.manage  tutto, script compresi
 *   Responsabile editoriale   posts.review, media.manage                 scrive, traduce, pubblica gli articoli
 *   Editor                    posts.draft, media.upload                  scrive e traduce bozze, carica foto e video
 *   Autore                    posts.own.draft                            scrive e traduce solo le proprie bozze
 */
final class TpsCeEditor
{
    private const MAX_IMAGE = 10 * 1024 * 1024;
    private const MAX_VIDEO = 200 * 1024 * 1024;
    private const IMAGE_EDGE = 2400;
    private const TR_FIXED = ['kind', 'lang', 'source', 'source_hash', 'machine', 'reviewed'];
    private const RESERVED_AUTHORS = ['claude', 'autopilot', 'import', 'scheduler'];

    /**
     * @param array<string,string> $labels etichette dei tipi
     * @param string $mediaDir cartella pubblica dei file caricati (es. <sito>/media), $mediaUrl il suo indirizzo (/media)
     * @param string $dataDir cartella privata del plugin (richieste di pubblicazione)
     */
    public function __construct(private readonly TpsCeStore $store, private readonly array $types, private readonly array $labels,
        private readonly string $mediaDir, private readonly string $mediaUrl, private readonly string $dataDir) {}

    // ------------------------------------------------------------------ permessi

    private static function can(array $u, string ...$perms): bool
    {
        foreach ($perms as $p) if (($u['can'])($p)) return true;
        return false;
    }
    public function sectionTypes(string $section): array
    {
        return array_values(array_filter($this->types, fn($t) => $section === 'pages' ? $t === 'pages' : $t !== 'pages'));
    }
    private static function sectionOf(string $type): string { return $type === 'pages' ? 'pages' : 'posts'; }
    private function canPublish(array $u, string $type): bool
    {
        return $type === 'pages' ? self::can($u, 'pages.manage') : self::can($u, 'posts.manage', 'posts.publish', 'posts.review');
    }
    private function canManage(array $u, string $type): bool
    {
        return $type === 'pages' ? self::can($u, 'pages.manage') : self::can($u, 'posts.manage', 'posts.publish', 'posts.review');
    }
    private static function canScripts(array $u): bool { return self::can($u, 'posts.manage', 'pages.manage'); }
    private static function canUpload(array $u): bool { return self::can($u, 'media.manage', 'media.upload', 'posts.manage', 'pages.manage'); }
    /** Può modificare questo contenuto (null = nuovo)? Chi non pubblica modifica solo bozze; l'Autore solo le proprie. */
    private function canEdit(array $u, string $type, ?array $item): bool
    {
        if ($this->canPublish($u, $type)) return true;
        if ($type === 'pages') return false;
        if ($item && $item['status'] !== 'draft') return false;
        if (self::can($u, 'posts.draft')) return true;
        return self::can($u, 'posts.own.draft') && (!$item || $item['created_by'] === self::author($u));
    }
    private static function author(array $u): string
    {
        $n = preg_replace('/[^A-Za-z0-9_.@-]/', '', (string)$u['username']) ?? '';
        if (strlen($n) < 2) $n = 'utente-' . (int)$u['id'];
        return in_array(strtolower($n), self::RESERVED_AUTHORS, true) ? 'op.' . $n : substr($n, 0, 80);
    }

    // ------------------------------------------------------------------ pagine del pannello

    private static function h(mixed $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    private static function assets(): string
    {
        return '<link rel="stylesheet" href="./?plugin_asset=tps-content-editor/editor.css"><script defer src="./?plugin_asset=tps-content-editor/editor.js"></script>';
    }
    private function label(string $type): string { return $this->labels[$type] ?? ucfirst($type); }
    private function title(array $item): string
    {
        $d = $item['data'];
        return (string)($d['title'] ?? $d['nome'] ?? $item['slug']);
    }
    private static function hidden(array $u, string $section, array $extra = []): string
    {
        $h = '<input type="hidden" name="csrf" value="' . self::h($u['csrf']) . '"><input type="hidden" name="section" value="' . self::h($section) . '">';
        foreach ($extra as $k => $v) $h .= '<input type="hidden" name="' . self::h($k) . '" value="' . self::h($v) . '">';
        return $h;
    }

    public function render(string $section, array $q, array $u): string
    {
        if ($section === 'media') return $this->mediaPage($q, $u);
        $types = $this->sectionTypes($section);
        if (!$types) return '<section class="panel"><p>Nessun tipo di contenuto configurato per questa sezione.</p></section>';
        $type = in_array($q['type'] ?? '', $types, true) ? (string)$q['type'] : $types[0];
        if (isset($q['new']) || isset($q['edit'])) return $this->editPage($section, $type, $q, $u);
        return $this->listPage($section, $type, $types, $u);
    }

    private function pendingNote(): string
    {
        $r = $this->publishRequest();
        if (!$r) return '';
        return '<p class="ce-note" role="status">Pubblicazione del sito in corso: le modifiche del ' . self::h(substr((string)$r['at'], 0, 16)) . ' UTC compaiono online entro circa 15 minuti' . (!empty($r['live']) ? '' : ' (anteprima sullo staging)') . '.</p>';
    }

    private function listPage(string $section, string $type, array $types, array $u): string
    {
        $tabs = '';
        foreach ($types as $t) $tabs .= '<a href="?section=' . $section . '&amp;type=' . self::h($t) . '"' . ($t === $type ? ' aria-current="page"' : '') . '>' . self::h($this->label($t)) . '</a>';
        $langs = $this->store->languages()['targets'];
        $cov = [];
        foreach ($this->store->translationStatus($type) as $r) $cov[$r['slug']][$r['lang']] = $r['state'];
        $rows = '';
        $items = $this->store->list($type);
        usort($items, fn($a, $b) => strcmp($b['updated_at'], $a['updated_at']));
        foreach ($items as $c) {
            $st = ['draft' => 'Bozza', 'published' => 'Pubblicato', 'scheduled' => 'Programmato ' . substr((string)$c['publish_at'], 0, 16)][$c['status']] ?? $c['status'];
            $lc = '';
            foreach ($langs as $l) {
                $s = $cov[$c['slug']][$l] ?? 'mancante';
                $lc .= '<span class="ce-lang ce-' . ($s === 'aggiornata' ? 'ok' : ($s === 'mancante' ? 'no' : 'old')) . '" title="' . self::h(strtoupper($l) . ': ' . $s) . '">' . self::h(strtoupper($l)) . '</span>';
            }
            $edit = $this->canEdit($u, $type, $c) ? '<a href="?section=' . $section . '&amp;type=' . self::h($type) . '&amp;edit=' . self::h($c['slug']) . '">Modifica</a>' : '<a href="?section=' . $section . '&amp;type=' . self::h($type) . '&amp;edit=' . self::h($c['slug']) . '">Apri</a>';
            $rows .= '<tr><td>' . self::h($this->title($c)) . '<br><small>/' . self::h($c['slug']) . '/</small></td><td>' . self::h($st) . '</td><td>' . $lc . '</td><td>' . self::h(substr($c['updated_at'], 0, 16)) . '<br><small>' . self::h($c['updated_by']) . '</small></td><td>' . $edit . '</td></tr>';
        }
        $new = $this->canEdit($u, $type, null) ? '<p><a class="staff-link" href="?section=' . $section . '&amp;type=' . self::h($type) . '&amp;new=1">+ Nuovo: ' . self::h($this->label($type)) . '</a></p>' : '';
        return self::assets() . '<section class="panel ce"><h2>' . ($section === 'pages' ? 'Pagine' : 'Post') . '</h2>' . $this->pendingNote()
            . '<nav class="ce-tabs" aria-label="Tipi di contenuto">' . $tabs . '</nav>' . $new
            . ($rows ? '<div class="audit-scroll"><table><thead><tr><th>Titolo</th><th>Stato</th><th>Traduzioni</th><th>Ultima modifica (UTC)</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table></div>'
                : '<p>Nessun contenuto di questo tipo.</p>')
            . '<p><small>Traduzioni: verde = aggiornata, giallo = l\'originale è cambiato dopo la traduzione, grigio = mancante.</small></p></section>';
    }

    private function editPage(string $section, string $type, array $q, array $u): string
    {
        $slug = (string)($q['edit'] ?? '');
        $item = $slug !== '' ? $this->store->get($type, $slug) : null;
        if ($slug !== '' && !$item) return '<section class="panel"><p role="alert">Contenuto inesistente.</p></section>';
        $langs = $this->store->languages();
        $lang = $item && in_array($q['lang'] ?? '', $langs['targets'], true) ? (string)$q['lang'] : '';
        $editable = $this->canEdit($u, $type, $item);
        $back = '<p><a href="?section=' . $section . '&amp;type=' . self::h($type) . '">← ' . self::h($this->label($type)) . '</a></p>';
        $tabs = '';
        if ($item) {
            $st = [];
            foreach ($this->store->translationStatus($type) as $r) if ($r['slug'] === $item['slug']) $st[$r['lang']] = $r['state'];
            $tabs = '<nav class="ce-tabs" aria-label="Lingue"><a href="?section=' . $section . '&amp;type=' . self::h($type) . '&amp;edit=' . self::h($item['slug']) . '"' . ($lang === '' ? ' aria-current="page"' : '') . '>Originale (' . self::h(strtoupper($langs['source'])) . ')</a>';
            foreach ($langs['targets'] as $l) $tabs .= '<a href="?section=' . $section . '&amp;type=' . self::h($type) . '&amp;edit=' . self::h($item['slug']) . '&amp;lang=' . self::h($l) . '"' . ($lang === $l ? ' aria-current="page"' : '') . '>' . self::h(strtoupper($l)) . ' <small>(' . self::h($st[$l] ?? 'mancante') . ')</small></a>';
            $tabs .= '</nav>';
        }
        $title = $item ? self::h($this->title($item)) : 'Nuovo: ' . self::h($this->label($type));
        $form = $lang === '' ? $this->originalForm($section, $type, $item, $u, $editable) : $this->translationForm($section, $type, $item, $lang, $u, $editable);
        $extra = $item ? $this->historyPanel($section, $type, $item, $lang, $u) . ($lang === '' && $this->canManage($u, $type) ? $this->renamePanel($section, $type, $item, $u) : '') : '';
        return self::assets() . $this->mediaDatalist() . '<section class="panel ce profile-forms">' . $back . '<h2>' . $title . '</h2>' . $this->pendingNote() . $tabs
            . (!$editable ? '<p class="ce-note">Sola lettura: questo contenuto lo può modificare chi ha il permesso di pubblicare.</p>' : '') . $form . '</section>' . $extra;
    }

    /** Elenco dei file caricati per i campi foto e video (completamento automatico). */
    private function mediaDatalist(): string
    {
        $o = $v = '';
        foreach ($this->store->listMedia() as $m) {
            if ($m['kind'] === 'image') $o .= '<option value="' . self::h($m['id']) . '">' . self::h($m['alt']) . '</option>';
            else $v .= '<option value="' . self::h($m['src']) . '">' . self::h($m['id']) . '</option>';
        }
        return '<datalist id="ce-photos">' . $o . '</datalist><datalist id="ce-videos">' . $v . '</datalist>';
    }

    private function originalForm(string $section, string $type, ?array $item, array $u, bool $editable): string
    {
        $schema = $this->store->schema($type);
        $data = $item['data'] ?? ['published' => gmdate('Y-m-d')];
        $req = $schema->required();
        $fields = '';
        foreach (array_keys($schema->properties()) as $name) {
            if ($name === 'draft') continue;
            if ($name === 'scripts' && !self::canScripts($u)) {
                $n = count((array)($data['scripts'] ?? []));
                $fields .= '<p class="ce-note">Script aggiuntivi: ' . $n . ' (li gestisce l\'amministratore).</p>';
                continue;
            }
            $fields .= $this->field($schema, $name, $data[$name] ?? null, in_array($name, $req, true), 'f');
        }
        $hasDraft = $schema->has('draft');
        $status = $item['status'] ?? 'draft';
        $pub = $this->canPublish($u, $type);
        $opts = '<label><input type="radio" name="status" value="draft"' . ($status === 'draft' ? ' checked' : '') . '> Bozza <small>(visibile solo nell\'anteprima dello staging)</small></label>';
        if ($pub) {
            $opts .= '<label><input type="radio" name="status" value="published"' . ($status === 'published' ? ' checked' : '') . '> Pubblicato</label>'
                . '<label><input type="radio" name="status" value="scheduled"' . ($status === 'scheduled' ? ' checked' : '') . '> Programmato il '
                . '<input type="datetime-local" name="publish_at" value="' . self::h($item && $item['publish_at'] ? str_replace(' ', 'T', substr((string)$item['publish_at'], 0, 16)) : '') . '"> <small>(ora UTC)</small></label>';
        } elseif (!$hasDraft) {
            $opts .= '<p class="ce-note">La pubblicazione la fa chi ha il permesso di pubblicare.</p>';
        }
        $slug = $item ? '<p>Indirizzo: <code>/' . self::h($item['slug']) . '/</code></p>'
            : '<label>Indirizzo (slug) <input name="slug" required pattern="[a-z0-9]+(-[a-z0-9]+)*" maxlength="120" data-ce-slug autocomplete="off"><small>lettere minuscole, numeri e trattini; diventa /slug/ nell\'indirizzo</small></label>';
        $body = '<label>Testo (Markdown) <textarea name="body" rows="18" class="ce-md">' . self::h($item['body'] ?? '') . '</textarea>'
            . '<small>## Titolo, **grassetto**, *corsivo*, [collegamento](https://...), elenchi con -. Niente HTML: foto, video e script si aggiungono con i blocchi.</small></label>';
        return '<form method="post" class="ce-form"' . ($editable ? '' : ' inert') . '>' . self::hidden($u, $section, ['action' => 'p_ce_save', 'type' => $type, 'rev' => (string)($item['revision'] ?? 0), 'edit' => $item['slug'] ?? ''])
            . $slug . $fields . $body . '<fieldset><legend>Stato</legend>' . $opts . '</fieldset>'
            . ($editable ? '<button type="submit">Salva</button>' : '') . '</form>';
    }

    /** Campi traducibili di un tipo: quelli dello schema delle traduzioni che esistono anche nel tipo. */
    private function translatable(string $type): array
    {
        $tr = $this->store->schema('translations');
        $own = $this->store->schema($type);
        return array_values(array_filter(array_keys($tr->properties()), fn($k) => !in_array($k, self::TR_FIXED, true) && ($own->has($k) || ($k === 'h1' && $type === 'pages'))));
    }

    private function translationForm(string $section, string $type, array $item, string $lang, array $u, bool $editable): string
    {
        $tr = $this->store->translation($type, $item['slug'], $lang);
        $schema = $this->store->schema('translations');
        // Senza traduzione: si parte dal testo originale da tradurre.
        $data = $tr['data'] ?? $item['data'];
        $fields = '';
        foreach ($this->translatable($type) as $name) $fields .= $this->field($schema, $name, $data[$name] ?? null, $name === 'title', 'f');
        $machine = (bool)($tr['data']['machine'] ?? false); $reviewed = (bool)($tr['data']['reviewed'] ?? true);
        return '<form method="post" class="ce-form"' . ($editable ? '' : ' inert') . '>' . self::hidden($u, $section, ['action' => 'p_ce_translation', 'type' => $type, 'edit' => $item['slug'], 'lang' => $lang])
            . (!$tr ? '<p class="ce-note">Traduzione mancante: i campi contengono il testo originale da tradurre.</p>' : '')
            . $fields . '<label>Testo (Markdown) <textarea name="body" rows="18" class="ce-md">' . self::h($tr['body'] ?? $item['body']) . '</textarea></label>'
            . '<label class="staff-check"><input type="checkbox" name="machine" value="1"' . ($machine ? ' checked' : '') . '> Traduzione automatica</label>'
            . '<label class="staff-check"><input type="checkbox" name="reviewed" value="1"' . ($reviewed ? ' checked' : '') . '> Rivista da una persona (senza, il sito mostra l\'avviso di traduzione automatica)</label>'
            . ($editable ? '<button type="submit">Salva traduzione ' . self::h(strtoupper($lang)) . '</button>' : '') . '</form>';
    }

    /** Campo del modulo generato dallo schema. Nome HTML: f[<campo>]. */
    private function field(TpsCeSchema $schema, string $name, mixed $value, bool $required, string $prefix): string
    {
        $node = $schema->prop($name);
        $kind = $this->kind($schema, $node, $name);
        $label = self::h(ucfirst(str_replace('_', ' ', $name))) . ($required ? ' *' : '');
        $n = $prefix . '[' . self::h($name) . ']';
        $max = isset($node['maxLength']) ? ' maxlength="' . (int)$node['maxLength'] . '"' : '';
        $req = $required ? ' required' : '';
        $hint = match ($name) {
            'title' => '<small>Titolo per Google e per la scheda del browser.</small>',
            'description' => '<small>Riassunto per Google e per la condivisione (140-160 caratteri).</small>',
            'h1' => '<small>Titolo in pagina, se diverso dal titolo SEO.</small>',
            'noindex' => '<small>Esclusa da Google e dalla sitemap (pagine di servizio).</small>',
            default => ''
        };
        return match ($kind) {
            'blocks' => '<fieldset class="ce-json"><legend>Blocchi: testo, foto, galleria, video</legend><textarea name="' . $n . '" rows="8" data-ce-json="blocks">' . self::h(json_encode($value ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '</textarea><small>Si aggiungono sotto il testo, nell\'ordine indicato.</small></fieldset>',
            'scripts' => '<fieldset class="ce-json"><legend>Script aggiuntivi</legend><textarea name="' . $n . '" rows="6" data-ce-json="scripts">' . self::h(json_encode($value ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '</textarea><small>Solo indirizzi https o codice fidato: uno script gira con i privilegi del sito.</small></fieldset>',
            'boolean' => '<label class="staff-check"><input type="checkbox" name="' . $n . '" value="1"' . ($value ? ' checked' : '') . '> ' . $label . '</label>' . $hint,
            'enum' => '<label>' . $label . ' <select name="' . $n . '"' . $req . '>' . ($required ? '' : '<option value=""></option>') . implode('', array_map(fn($o) => '<option' . ((string)$value === (string)$o ? ' selected' : '') . '>' . self::h($o) . '</option>', (array)$node['enum'])) . '</select></label>',
            'date' => '<label>' . $label . ' <input type="date" name="' . $n . '" value="' . self::h(is_string($value) ? substr($value, 0, 10) : '') . '"' . $req . '></label>',
            'number', 'integer' => '<label>' . $label . ' <input type="number" name="' . $n . '" value="' . self::h(is_scalar($value) ? (string)$value : '') . '"' . ($kind === 'integer' ? ' step="1"' : ' step="any"') . (isset($node['minimum']) ? ' min="' . self::h($node['minimum']) . '"' : '') . (isset($node['maximum']) ? ' max="' . self::h($node['maximum']) . '"' : '') . $req . '></label>',
            'photo' => '<label>' . $label . ' <input name="' . $n . '" value="' . self::h(is_string($value) ? $value : '') . '" list="ce-photos" pattern="[a-z0-9][a-z0-9-]{1,80}"' . $req . '><small>Id della foto (sezione Media o manifesto del sito).</small></label>',
            'lines' => '<label>' . $label . ' <textarea name="' . $n . '" rows="5">' . self::h(implode("\n", array_map('strval', (array)($value ?? [])))) . '</textarea><small>Uno per riga.</small></label>',
            'text' => '<label>' . $label . ' <textarea name="' . $n . '" rows="3"' . $max . $req . '>' . self::h(is_string($value) ? $value : '') . '</textarea>' . $hint . '</label>',
            'string' => '<label>' . $label . ' <input name="' . $n . '" value="' . self::h(is_string($value) ? $value : '') . '"' . $max . $req . ' data-ce-count>' . $hint . '</label>',
            default => '<label>' . $label . ' <textarea name="' . $n . '" rows="6" class="ce-code" data-ce-raw>' . self::h($value === null ? '' : json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '</textarea><small>Formato JSON.</small></label>',
        };
    }

    private function kind(TpsCeSchema $schema, array $node, string $name): string
    {
        if ($name === 'blocks' || $name === 'scripts') return $name;
        if (isset($node['anyOf'])) {
            foreach ($node['anyOf'] as $a) if (in_array($a['format'] ?? '', ['date', 'date-time'], true)) return 'date';
            return 'json';
        }
        $t = $node['type'] ?? null;
        if ($t === 'boolean') return 'boolean';
        if ($t === 'integer' || $t === 'number') return $t;
        if ($t === 'string') {
            if (isset($node['enum'])) return 'enum';
            if (($node['pattern'] ?? '') === '^[a-z0-9][a-z0-9-]{1,80}$' || in_array($name, ['foto', 'photo', 'poster'], true)) return 'photo';
            return isset($node['maxLength']) && $node['maxLength'] <= 200 ? 'string' : 'text';
        }
        if ($t === 'array') {
            $it = $schema->deref((array)($node['items'] ?? []));
            if (($it['type'] ?? '') === 'string' && !isset($it['enum'])) return 'lines';
        }
        return 'json';
    }

    /** Valore dal modulo secondo lo schema; null = campo vuoto. */
    private function fromPost(TpsCeSchema $schema, string $name, mixed $raw, bool $present): mixed
    {
        $node = $schema->prop($name);
        $kind = $this->kind($schema, $node, $name);
        if ($kind === 'boolean') return $present && $raw === '1';
        if (!$present || $raw === null) return null;
        $raw = str_replace("\r\n", "\n", (string)$raw);
        if ($kind !== 'text' && $kind !== 'string') $raw = trim($raw);
        if ($raw === '') return null;
        return match ($kind) {
            'integer' => preg_match('/^-?\d+$/', $raw) ? (int)$raw : throw new TpsCeInvalid(["$name: numero intero richiesto"]),
            'number' => is_numeric($raw) ? $raw + 0 : throw new TpsCeInvalid(["$name: numero richiesto"]),
            'lines' => array_values(array_filter(array_map('trim', explode("\n", $raw)), 'strlen')),
            'blocks', 'scripts', 'json' => (static function () use ($raw, $name) {
                try { return json_decode($raw, true, 32, JSON_THROW_ON_ERROR); } catch (JsonException) { throw new TpsCeInvalid(["$name: formato non valido"]); }
            })(),
            default => $raw,
        };
    }

    /**
     * Applica i campi del modulo ai dati attuali. Un campo vuoto si toglie; false e liste vuote restano solo se c'erano
     * già (così aprire e salvare senza cambiare nulla non modifica il contenuto).
     */
    private function merge(TpsCeSchema $schema, array $names, array $current, array $post): array
    {
        $data = $current;
        $f = is_array($post['f'] ?? null) ? $post['f'] : [];
        foreach ($names as $name) {
            $v = $this->fromPost($schema, $name, $f[$name] ?? null, array_key_exists($name, $f));
            if ($v === null) unset($data[$name]);
            elseif ($v === false || $v === []) { if (array_key_exists($name, $current)) $data[$name] = $v; else unset($data[$name]); }
            else $data[$name] = $v;
        }
        return $data;
    }

    // ------------------------------------------------------------------ azioni

    public function save(array $post, array $u): array
    {
        $type = (string)($post['type'] ?? '');
        if (!in_array($type, $this->types, true)) throw new InvalidArgumentException('tipo non valido');
        $section = self::sectionOf($type);
        $slug = (string)($post['edit'] ?? '') !== '' ? (string)$post['edit'] : strtolower(trim((string)($post['slug'] ?? '')));
        $cur = $this->store->get($type, $slug);
        if ((string)($post['edit'] ?? '') !== '' && !$cur) throw new InvalidArgumentException('contenuto inesistente');
        if (!$cur && (string)($post['edit'] ?? '') === '' && $this->store->get($type, $slug)) throw new TpsCeInvalid(['slug: già usato']);
        if (!$this->canEdit($u, $type, $cur)) throw new InvalidArgumentException('non hai il permesso di modificare questo contenuto');
        if ($cur && (int)($post['rev'] ?? -1) !== $cur['revision']) throw new RuntimeException('il contenuto è stato modificato da un altro salvataggio: ricarica la pagina');
        $schema = $this->store->schema($type);
        $names = array_values(array_filter(array_keys($schema->properties()), fn($n) => $n !== 'draft' && ($n !== 'scripts' || self::canScripts($u))));
        $data = $this->merge($schema, $names, $cur['data'] ?? [], $post);
        $status = (string)($post['status'] ?? 'draft');
        if (!$this->canPublish($u, $type)) $status = 'draft';
        if (!in_array($status, ['draft', 'published', 'scheduled'], true)) throw new InvalidArgumentException('stato non valido');
        $at = null;
        if ($status === 'scheduled') {
            $at = str_replace('T', ' ', (string)($post['publish_at'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/D', $at)) throw new TpsCeInvalid(['programmazione: indica data e ora']);
        }
        if ($schema->has('draft')) $data['draft'] = $status === 'draft';
        $r = $this->store->save($type, $slug, $data, str_replace("\r\n", "\n", (string)($post['body'] ?? '')), self::author($u), $status, $at);
        if ($r !== 'unchanged') $this->requestPublish($u, $status !== 'draft' || ($cur && $cur['status'] !== 'draft'));
        $what = ['created' => 'Creato', 'updated' => 'Salvato', 'unchanged' => 'Nessuna modifica'][$r] ?? $r;
        return ['notice' => $what . ($r === 'unchanged' ? '.' : ($status === 'draft' ? ': bozza visibile nell\'anteprima dello staging tra pochi minuti.' : ': il sito si aggiorna entro circa 15 minuti.')),
            'query' => 'type=' . rawurlencode($type) . '&edit=' . rawurlencode($slug)];
    }

    public function saveTranslation(array $post, array $u): array
    {
        $type = (string)($post['type'] ?? ''); $slug = (string)($post['edit'] ?? ''); $lang = (string)($post['lang'] ?? '');
        if (!in_array($type, $this->types, true) || !in_array($lang, $this->store->languages()['targets'], true)) throw new InvalidArgumentException('tipo o lingua non validi');
        $item = $this->store->get($type, $slug) ?? throw new InvalidArgumentException('contenuto inesistente');
        if (!$this->canEdit($u, $type, $item)) throw new InvalidArgumentException('non hai il permesso di modificare questo contenuto');
        $schema = $this->store->schema('translations');
        $cur = $this->store->translation($type, $slug, $lang);
        $data = $this->merge($schema, $this->translatable($type), array_diff_key($cur['data'] ?? [], array_flip(self::TR_FIXED)), $post);
        $data = ['kind' => $type, 'lang' => $lang, 'source' => $slug, 'source_hash' => $this->store->sourceHash($type, $slug),
            'machine' => ($post['machine'] ?? '') === '1', 'reviewed' => ($post['reviewed'] ?? '') === '1'] + $data;
        $r = $this->store->saveTranslation($type, $slug, $lang, $data, str_replace("\r\n", "\n", (string)($post['body'] ?? '')), self::author($u));
        if ($r !== 'unchanged') $this->requestPublish($u, $item['status'] !== 'draft');
        return ['notice' => ($r === 'unchanged' ? 'Nessuna modifica.' : 'Traduzione ' . strtoupper($lang) . ' salvata.'), 'query' => 'type=' . rawurlencode($type) . '&edit=' . rawurlencode($slug) . '&lang=' . $lang];
    }

    public function rename(array $post, array $u): array
    {
        $type = (string)($post['type'] ?? ''); $from = (string)($post['edit'] ?? ''); $to = strtolower(trim((string)($post['to'] ?? '')));
        if (!in_array($type, $this->types, true) || !$this->canManage($u, $type)) throw new InvalidArgumentException('non autorizzato');
        $this->store->rename($type, $from, $to, self::author($u));
        $this->requestPublish($u, true);
        return ['notice' => "Indirizzo cambiato: /$from/ porta ora a /$to/ (redirect 301).", 'query' => 'type=' . rawurlencode($type) . '&edit=' . rawurlencode($to)];
    }

    public function rollback(array $post, array $u): array
    {
        $type = (string)($post['type'] ?? ''); $slug = (string)($post['edit'] ?? ''); $lang = (string)($post['lang'] ?? '');
        if (!in_array($type, $this->types, true) || !$this->canManage($u, $type)) throw new InvalidArgumentException('non autorizzato');
        $r = $this->store->rollback($type, $slug, (int)($post['revision'] ?? 0), self::author($u), $lang);
        $this->requestPublish($u, true);
        return ['notice' => 'Versione ripristinata (' . $r . ').', 'query' => 'type=' . rawurlencode($type) . '&edit=' . rawurlencode($slug) . ($lang !== '' ? '&lang=' . $lang : '')];
    }

    private function historyPanel(string $section, string $type, array $item, string $lang, array $u): string
    {
        $rows = '';
        $manage = $this->canManage($u, $type);
        foreach (array_slice($this->store->history($type, $item['slug'], $lang), 0, 30) as $i => $r) {
            $btn = $manage && $i > 0 ? '<form method="post">' . self::hidden($u, $section, ['action' => 'p_ce_rollback', 'type' => $type, 'edit' => $item['slug'], 'lang' => $lang, 'revision' => (string)$r['revision']]) . '<button type="submit">Ripristina</button></form>' : ($i === 0 ? 'attuale' : '');
            $rows .= '<tr><td>' . (int)$r['revision'] . '</td><td>' . self::h(substr($r['created_at'], 0, 16)) . '</td><td>' . self::h($r['author']) . '</td><td>' . self::h($r['action']) . '</td><td>' . $btn . '</td></tr>';
        }
        return '<section class="panel ce"><h2>Versioni' . ($lang !== '' ? ' ' . self::h(strtoupper($lang)) : '') . '</h2><div class="audit-scroll"><table><thead><tr><th>N.</th><th>Data (UTC)</th><th>Autore</th><th>Azione</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table></div></section>';
    }

    private function renamePanel(string $section, string $type, array $item, array $u): string
    {
        return '<section class="panel ce profile-forms"><h2>Cambia indirizzo</h2><p>Il vecchio indirizzo resta valido e porta al nuovo (redirect 301): Google non perde la pagina.</p><form method="post">'
            . self::hidden($u, $section, ['action' => 'p_ce_rename', 'type' => $type, 'edit' => $item['slug']])
            . '<label>Nuovo slug <input name="to" required pattern="[a-z0-9]+(-[a-z0-9]+)*" maxlength="120"></label><button type="submit">Cambia indirizzo</button></form></section>';
    }

    // ------------------------------------------------------------------ media

    private function mediaPage(array $q, array $u): string
    {
        $rows = '';
        foreach ($this->store->listMedia() as $m) {
            $prev = $m['kind'] === 'image' ? '<img src="' . self::h($m['src']) . '" alt="" width="96" loading="lazy" class="ce-thumb">' : '🎬';
            $del = self::can($u, 'media.manage') ? '<form method="post">' . self::hidden($u, 'media', ['action' => 'p_ce_media_delete', 'id' => $m['id']]) . '<button type="submit">Elimina</button></form>' : '';
            $rows .= '<tr><td>' . $prev . '</td><td><code>' . self::h($m['id']) . '</code><br><small>' . self::h($m['src']) . '</small></td><td>' . self::h($m['alt']) . '</td><td>'
                . ($m['width'] ? (int)$m['width'] . '×' . (int)$m['height'] . '<br>' : '') . self::h(number_format($m['bytes'] / 1048576, 1, ',', '.')) . ' MB</td><td>' . self::h(trim($m['author'] . ' · ' . $m['license'], ' ·')) . '</td><td>' . $del . '</td></tr>';
        }
        $upload = self::canUpload($u) ? '<section class="panel ce profile-forms"><h2>Carica foto o video</h2><form method="post" enctype="multipart/form-data">' . self::hidden($u, 'media', ['action' => 'p_ce_media_upload'])
            . '<label>File <input type="file" name="file" required accept="image/jpeg,image/png,image/webp,video/mp4,video/webm"><small>Foto JPG, PNG o WebP fino a 10 MB (ridotte a 2400 px, dati di posizione e fotocamera rimossi). Video MP4 o WebM fino a 200 MB, se il server lo consente; per video lunghi meglio YouTube o Vimeo.</small></label>'
            . '<label>Id <input name="id" pattern="[a-z0-9][a-z0-9-]{1,80}" maxlength="81" placeholder="es. tramonto-punta-alice"><small>Vuoto = dal nome del file. È il codice da usare nei blocchi foto.</small></label>'
            . '<label>Testo alternativo * <input name="alt" maxlength="200"><small>Descrive la foto a chi non la vede (obbligatorio per le foto).</small></label>'
            . '<label>Autore <input name="author" maxlength="300"></label><label>Licenza <input name="license" maxlength="120" placeholder="es. Tutti i diritti riservati, CC BY 4.0"></label>'
            . '<label class="staff-check"><input type="checkbox" name="rights" value="1" required> Ho il diritto di pubblicare questo file e le persone riconoscibili hanno dato il consenso.</label>'
            . '<button type="submit">Carica</button></form></section>' : '';
        return self::assets() . $upload . '<section class="panel ce"><h2>Media</h2>' . ($rows ? '<div class="audit-scroll"><table><thead><tr><th></th><th>Id</th><th>Testo alternativo</th><th>Dimensioni</th><th>Autore e licenza</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table></div>' : '<p>Nessun file caricato.</p>') . '</section>';
    }

    public function upload(array $post, array $files, array $u): array
    {
        if (!self::canUpload($u)) throw new InvalidArgumentException('non autorizzato');
        if (($post['rights'] ?? '') !== '1') throw new TpsCeInvalid(['conferma di avere i diritti sul file']);
        $f = $files['file'] ?? null;
        if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $code = is_array($f) ? (int)($f['error'] ?? 4) : 4;
            throw new RuntimeException(in_array($code, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'file troppo grande per il server (limite ' . ini_get('upload_max_filesize') . ')' : 'file non ricevuto (errore ' . $code . ')');
        }
        $tmp = (string)$f['tmp_name'];
        if (!is_uploaded_file($tmp) && !defined('TPS_CE_TEST')) throw new RuntimeException('caricamento non valido');
        return ['notice' => $this->storeFile($tmp, (string)($f['name'] ?? 'file'), (int)$f['size'], $post, self::author($u))];
    }

    /** Salva il file in /media/AAAA/MM/ (foto ridotte e ripulite dai metadati se il server ha GD) e lo registra. */
    public function storeFile(string $tmp, string $name, int $size, array $post, string $by): string
    {
        $head = (string)file_get_contents($tmp, false, null, 0, 16);
        $img = @getimagesize($tmp);
        $kind = $img && in_array($img[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) ? 'image'
            : (substr($head, 4, 4) === 'ftyp' ? 'mp4' : (str_starts_with($head, "\x1A\x45\xDF\xA3") ? 'webm' : ''));
        if ($kind === '') throw new TpsCeInvalid(['tipo di file non ammesso (JPG, PNG, WebP, MP4, WebM)']);
        if ($kind === 'image' && $size > self::MAX_IMAGE) throw new TpsCeInvalid(['foto oltre 10 MB']);
        if ($kind !== 'image' && $size > self::MAX_VIDEO) throw new TpsCeInvalid(['video oltre 200 MB']);
        $id = strtolower(trim((string)($post['id'] ?? '')));
        if ($id === '') $id = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower(pathinfo($name, PATHINFO_FILENAME))), '-');
        if (!preg_match(TpsCeStore::MEDIA_ID, $id)) throw new TpsCeInvalid(['id: solo lettere minuscole, numeri e trattini (almeno 2 caratteri)']);
        $sub = gmdate('Y/m');
        $dir = $this->mediaDir . '/' . $sub;
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) throw new RuntimeException('cartella dei media non scrivibile');
        $this->protectMediaDir();
        $w = $h = 0; $mime = '';
        if ($kind === 'image') {
            [$w, $h] = [$img[0], $img[1]];
            $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$img[2]];
            $mime = (string)$img['mime'];
            $file = $id . '-' . bin2hex(random_bytes(3)) . '.' . $ext;
            $dest = $dir . '/' . $file;
            if (!$this->reencode($tmp, $img[2], $dest, $w, $h) && !copy($tmp, $dest)) throw new RuntimeException('salvataggio del file non riuscito');
        } else {
            $mime = $kind === 'mp4' ? 'video/mp4' : 'video/webm';
            $file = $id . '-' . bin2hex(random_bytes(3)) . '.' . $kind;
            $dest = $dir . '/' . $file;
            if (!(defined('TPS_CE_TEST') ? copy($tmp, $dest) : move_uploaded_file($tmp, $dest))) throw new RuntimeException('salvataggio del file non riuscito');
        }
        @chmod($dest, 0644);
        $src = rtrim($this->mediaUrl, '/') . '/' . $sub . '/' . $file;
        try {
            $this->store->addMedia($id, $kind === 'image' ? 'image' : 'video', $src, (string)($post['alt'] ?? ''), (string)($post['author'] ?? ''), (string)($post['license'] ?? ''), $by);
        } catch (Throwable $e) { @unlink($dest); throw $e; }
        return $kind === 'image' ? "Foto caricata: usa l'id \"$id\" nei blocchi foto ({$w}×{$h})." : "Video caricato: indirizzo $src (blocco Video).";
    }

    /** Ridimensiona e ricodifica (toglie EXIF e posizione GPS). false = GD non disponibile: si salva il file così com'è. */
    private function reencode(string $src, int $type, string $dest, int &$w, int &$h): bool
    {
        $open = [IMAGETYPE_JPEG => 'imagecreatefromjpeg', IMAGETYPE_PNG => 'imagecreatefrompng', IMAGETYPE_WEBP => 'imagecreatefromwebp'][$type];
        if (!function_exists($open) || !function_exists('imagecreatetruecolor')) return false;
        $im = @$open($src);
        if (!$im) throw new TpsCeInvalid(['immagine non leggibile']);
        if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $o = (int)(@exif_read_data($src)['Orientation'] ?? 1);
            $rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
            if ($rot) { $r = imagerotate($im, $rot, 0); if ($r) { imagedestroy($im); $im = $r; } }
        }
        $w = imagesx($im); $h = imagesy($im);
        $k = min(1, self::IMAGE_EDGE / max($w, $h));
        if ($k < 1) {
            $nw = (int)round($w * $k); $nh = (int)round($h * $k);
            $out = imagecreatetruecolor($nw, $nh);
            imagealphablending($out, false); imagesavealpha($out, true);
            imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($im); $im = $out; $w = $nw; $h = $nh;
        }
        $ok = match ($type) { IMAGETYPE_JPEG => imagejpeg($im, $dest, 85), IMAGETYPE_PNG => imagepng($im, $dest, 6), IMAGETYPE_WEBP => imagewebp($im, $dest, 85) };
        imagedestroy($im);
        return $ok;
    }

    /** Nella cartella dei media non si esegue nulla: solo file statici. */
    private function protectMediaDir(): void
    {
        $f = $this->mediaDir . '/.htaccess';
        if (is_file($f)) return;
        @file_put_contents($f, "# TPS Content Editor: solo foto e video, nessuno script.\nOptions -Indexes -ExecCGI\nRemoveHandler .php .phtml .php3 .php4 .php5 .php7 .php8 .phar .cgi .pl .py\nRemoveType .php .phtml .phar\n<FilesMatch \"(?i)\\.(php[0-9]?|phtml|phar|cgi|pl|py|sh|html?|svg|js)$\">\n  Require all denied\n</FilesMatch>\nHeader set X-Content-Type-Options nosniff\n");
    }

    public function deleteMedia(array $post, array $u): array
    {
        if (!self::can($u, 'media.manage')) throw new InvalidArgumentException('non autorizzato');
        $src = $this->store->deleteMedia((string)($post['id'] ?? ''));
        $path = $this->mediaDir . substr($src, strlen(rtrim($this->mediaUrl, '/')));
        if (str_starts_with($src, rtrim($this->mediaUrl, '/') . '/') && !str_contains($src, '..') && is_file($path)) @unlink($path);
        return ['notice' => 'File eliminato.'];
    }

    // ------------------------------------------------------------------ pubblicazione del sito

    /**
     * Chiede la ripubblicazione: <dati del plugin>/publish-request.json. Il workflow del progetto lo legge ogni pochi minuti,
     * lo cancella e avvia la pubblicazione (live = www, altrimenti solo l'anteprima sullo staging).
     */
    public function requestPublish(array $u, bool $live): void
    {
        $f = $this->dataDir . '/publish-request.json';
        $old = $this->publishRequest() ?? [];
        $req = ['at' => gmdate('Y-m-d H:i:s'), 'by' => self::author($u), 'live' => $live || !empty($old['live'])];
        $tmp = $f . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($tmp, json_encode($req)) !== false) { @chmod($tmp, 0600); @rename($tmp, $f); }
    }
    public function publishRequest(): ?array
    {
        $f = $this->dataDir . '/publish-request.json';
        if (!is_file($f) || is_link($f)) return null;
        $r = json_decode((string)file_get_contents($f), true);
        return is_array($r) ? $r : null;
    }
}
