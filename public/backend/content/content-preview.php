<?php
declare(strict_types=1);
/**
 * TPS Core — anteprima vera nell'editor: la pagina del sito (testata, menu, stili, piè di pagina) con il contenuto che si
 * sta scrivendo, anche non salvato. Richiesta del titolare del 04/12/2026.
 *
 * Come funziona: si prende una pagina già pubblicata dello stesso tipo e della stessa lingua (la pagina stessa se esiste,
 * altrimenti un'altra dello stesso tipo) e se ne sostituiscono le parti marcate dalle viste del tema e del progetto:
 *   data-tps-content="tipo/slug"  radice del contenuto (serve anche all'indice delle pagine, scripts/editor-pages.mjs)
 *   data-tps-f="campo"            testo del campo ("a.b" per i sottocampi, "." per l'elemento di una lista)
 *     data-tps-fmt="min|pattern|map" con data-tps-pattern ("{n} min") o data-tps-map (JSON valore → etichetta)
 *     data-tps-join=", "          liste come testo; data-tps-empty="…" testo se il campo è vuoto
 *   data-tps-if="campo"           l'elemento resta solo se il campo ha un valore
 *   data-tps-md="body"            testo Markdown (TpsMarkdown, lo stesso del Core)
 *   data-tps-list="campo"         lista: il primo figlio è il modello di un elemento
 *   data-tps-photo="campo"        foto (img dentro l'elemento)
 *   data-tps-blocks="blocks"      blocchi della pagina (testo, foto, galleria, video)
 *   data-tps-preview="hide"       nascosto nell'anteprima (avviso dei cookie e simili)
 * Indice delle pagine pubblicate: backend/content-schemas/pages-index.json, scritto in pubblicazione.
 * L'anteprima non si salva da nessuna parte del sito: la serve il pannello (sessione) con noindex.
 */
require_once __DIR__ . '/content-markdown.php';

final class TpsPreview
{
    /**
     * @param array<string,array<string,array<string,string>>> $pages tipo → slug → lingua → percorso
     * @param array<string,array{src:string,alt:string}> $photos foto per id (sito + caricate)
     */
    public function __construct(private readonly string $siteRoot, private readonly array $pages, private readonly array $photos, private readonly string $sourceLang) {}

    /** Pagina pubblicata su cui disegnare l'anteprima, o null. */
    public function basePath(string $type, string $slug, string $lang): ?string
    {
        $all = $this->pages[$type] ?? [];
        $ok = fn(?string $p): bool => is_string($p) && preg_match('~^/(?:[a-z0-9][a-z0-9-]*/)*$~D', $p) === 1 && is_file($this->siteRoot . $p . 'index.html');
        if ($ok($all[$slug][$lang] ?? null)) return $all[$slug][$lang];
        foreach ($all as $langs) if ($ok($langs[$lang] ?? null)) return $langs[$lang];
        foreach ($all as $langs) foreach ($langs as $p) if ($ok($p)) return $p;
        return null;
    }

    /** Lingue in cui il tipo ha pagine pubblicate. @return list<string> */
    public function languages(string $type): array
    {
        $out = [];
        foreach ($this->pages[$type] ?? [] as $langs) foreach (array_keys($langs) as $l) $out[$l] = true;
        return array_keys($out);
    }

    /**
     * @param array $values campi del contenuto nella lingua (originale + traduzione)
     * @return string HTML completo della pagina d'anteprima
     */
    public function render(string $type, string $slug, string $lang, array $values, string $body): string
    {
        $path = $this->basePath($type, $slug, $lang) ?? throw new RuntimeException('nessuna pagina pubblicata di questo tipo su cui mostrare l\'anteprima: salva e pubblica il primo contenuto');
        $html = (string)file_get_contents($this->siteRoot . $path . 'index.html');
        $doc = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_HTML_NODEFDTD | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $doc->encoding = 'UTF-8';
        $x = new DOMXPath($doc);
        $root = $x->query('//*[@data-tps-content]')->item(0);
        if (!$root instanceof DOMElement) throw new RuntimeException('la pagina pubblicata non ha i segni dell\'anteprima: serve una pubblicazione del sito');
        $root->setAttribute('data-tps-content', "$type/$slug");
        $values['body'] = $body;

        foreach (iterator_to_array($x->query('.//*[@data-tps-list]', $root)) as $list) $this->fillList($x, $list, $values);
        foreach (iterator_to_array($x->query('.//*[@data-tps-blocks]', $root)) as $el) $this->fillBlocks($doc, $el, (array)($values[$el->getAttribute('data-tps-blocks')] ?? []));
        $this->fillFields($x, $root, $values);

        // titolo della scheda del browser: titolo del contenuto + suffisso del sito
        $t = $x->query('//title')->item(0);
        if ($t && is_string($values['title'] ?? null)) {
            $suffix = str_contains($t->textContent, ' | ') ? substr($t->textContent, strrpos($t->textContent, ' | ')) : '';
            $t->textContent = $values['title'] . $suffix;
        }
        $head = $x->query('//head')->item(0);
        if ($head) {
            $m = $doc->createElement('meta'); $m->setAttribute('name', 'robots'); $m->setAttribute('content', 'noindex, nofollow'); $head->appendChild($m);
            $st = $doc->createElement('style'); $st->textContent = '[data-tps-preview="hide"]{display:none!important}'; $head->appendChild($st);
        }
        $bodyEl = $x->query('//body')->item(0);
        if ($bodyEl) {
            $b = $doc->createElement('div');
            $b->setAttribute('style', 'position:fixed;bottom:8px;right:8px;z-index:2147483647;background:#1f2937;color:#fff;font:600 12px/1.2 system-ui,sans-serif;padding:6px 10px;border-radius:999px;box-shadow:0 2px 8px rgba(0,0,0,.3);pointer-events:none');
            $b->textContent = 'Anteprima · ' . strtoupper($lang);
            $bodyEl->insertBefore($b, $bodyEl->firstChild);
        }
        $out = '';
        foreach ($doc->childNodes as $n) $out .= $doc->saveHTML($n); // nodo per nodo: UTF-8 com'è, senza entità
        return "<!DOCTYPE html>\n" . ltrim((string)preg_replace(['/<\?xml[^>]*>/', '/<!DOCTYPE[^>]*>/i'], '', $out));
    }

    private static function get(array $values, string $name): mixed
    {
        if ($name === '.') return $values['.'] ?? null;
        $v = $values;
        foreach (explode('.', $name) as $k) { if (!is_array($v) || !array_key_exists($k, $v)) return null; $v = $v[$k]; }
        return $v;
    }

    private static function blank(mixed $v): bool { return $v === null || $v === '' || $v === [] || $v === false || $v === 0 || $v === 0.0; }

    private function fillFields(DOMXPath $x, DOMElement $scope, array $values): void
    {
        foreach (iterator_to_array($x->query('.//*[@data-tps-if]', $scope)) as $el) {
            if (!$el->parentNode) continue;
            if (self::blank(self::get($values, $el->getAttribute('data-tps-if')))) $el->parentNode->removeChild($el);
        }
        foreach (iterator_to_array($x->query('.//*[@data-tps-md]', $scope)) as $el) {
            if (!$el->parentNode) continue;
            self::setHtml($el, TpsMarkdown::render((string)(self::get($values, $el->getAttribute('data-tps-md')) ?? '')));
        }
        foreach (iterator_to_array($x->query('.//*[@data-tps-photo]', $scope)) as $el) {
            if (!$el->parentNode) continue;
            $this->fillPhoto($el, (string)(self::get($values, $el->getAttribute('data-tps-photo')) ?? ''));
        }
        foreach (iterator_to_array($x->query('.//*[@data-tps-f]', $scope)) as $el) {
            if (!$el->parentNode) continue;
            $v = self::get($values, $el->getAttribute('data-tps-f'));
            if (self::blank($v) && $el->hasAttribute('data-tps-empty')) { $el->textContent = $el->getAttribute('data-tps-empty'); continue; }
            $el->textContent = self::format($el, $v);
        }
    }

    private static function format(DOMElement $el, mixed $v): string
    {
        if (is_array($v)) return implode($el->hasAttribute('data-tps-join') ? $el->getAttribute('data-tps-join') : ', ', array_map(fn($x) => is_scalar($x) ? (string)$x : '', $v));
        if ($v === null) return '';
        $s = is_bool($v) ? ($v ? '1' : '') : (string)$v;
        switch ($el->getAttribute('data-tps-fmt')) {
            case 'min':
                $m = (int)$v;
                if ($m >= 60) return intdiv($m, 60) . ' h' . ($m % 60 ? ' ' . ($m % 60) . ' min' : '');
                return str_replace('{n}', (string)$m, $el->getAttribute('data-tps-pattern') ?: '{n} min');
            case 'pattern':
                return str_replace('{n}', $s, $el->getAttribute('data-tps-pattern') ?: '{n}');
            case 'map':
                $map = json_decode($el->getAttribute('data-tps-map'), true);
                return is_array($map) && is_string($map[$s] ?? null) ? $map[$s] : $s;
        }
        return $s;
    }

    private function fillList(DOMXPath $x, DOMElement $list, array $values): void
    {
        if (!$list->parentNode) return;
        $items = self::get($values, $list->getAttribute('data-tps-list'));
        $tpl = null;
        foreach ($list->childNodes as $c) if ($c instanceof DOMElement) { $tpl = $c; break; }
        if (!$tpl) return;
        $tpl = $tpl->cloneNode(true);
        while ($list->firstChild) $list->removeChild($list->firstChild);
        foreach (is_array($items) ? array_values($items) : [] as $i => $item) {
            $el = $tpl->cloneNode(true);
            $list->appendChild($el);
            $scope = is_array($item) ? $item + ['.' => null] : ['.' => $item];
            if ($el->hasAttribute('id') && preg_match('/^(.*?)(\d+)$/', $el->getAttribute('id'), $m)) $el->setAttribute('id', $m[1] . ($i + 1));
            if ($el->hasAttribute('data-tps-f')) $el->textContent = self::format($el, self::get($scope, $el->getAttribute('data-tps-f')));
            $this->fillFields($x, $el, $scope);
            // segni già usati: il giro sui campi della pagina non deve ritoccare gli elementi della lista
            foreach ([$el, ...iterator_to_array($x->query('.//*', $el))] as $n) foreach (['data-tps-f', 'data-tps-if', 'data-tps-md', 'data-tps-photo'] as $a) if ($n instanceof DOMElement) $n->removeAttribute($a);
        }
    }

    private function photo(string $id): ?array
    {
        if ($id === '') return null;
        if (isset($this->photos[$id])) return $this->photos[$id];
        return preg_match('~^/media/~', $id) ? ['src' => $id, 'alt' => ''] : null;
    }

    private function fillPhoto(DOMElement $el, string $id): void
    {
        $p = $this->photo($id);
        $img = $el->getElementsByTagName('img')->item(0);
        if (!$img) return;
        foreach (iterator_to_array($el->getElementsByTagName('source')) as $s) $s->parentNode?->removeChild($s);
        foreach (iterator_to_array($el->getElementsByTagName('figcaption')) as $f) $f->parentNode?->removeChild($f);
        foreach (['srcset', 'sizes', 'width', 'height'] as $a) $img->removeAttribute($a);
        if (!$p || $p['src'] === '') { $img->setAttribute('alt', ''); $img->setAttribute('src', 'data:image/svg+xml,' . rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 4 3"><rect width="4" height="3" fill="#e9e2d4"/></svg>')); return; }
        $img->setAttribute('src', $p['src']);
        $img->setAttribute('alt', $p['alt']);
        $img->removeAttribute('class');
    }

    private function photoFigure(DOMDocument $doc, string $id, string $ratio): DOMElement
    {
        $fig = $doc->createElement('figure');
        $fig->setAttribute('class', 'up-photo');
        $fig->setAttribute('style', "--ratio: $ratio");
        $img = $doc->createElement('img');
        $img->setAttribute('loading', 'lazy');
        $fig->appendChild($img);
        $this->fillPhoto($fig, $id);
        return $fig;
    }

    private function fillBlocks(DOMDocument $doc, DOMElement $el, array $blocks): void
    {
        while ($el->firstChild) $el->removeChild($el->firstChild);
        if (!$blocks) return;
        $wrap = $doc->createElement('div');
        $wrap->setAttribute('class', 'tps-blocks');
        foreach ($blocks as $b) {
            if (!is_array($b)) continue;
            $type = (string)($b['type'] ?? '');
            $div = $doc->createElement('div');
            switch ($type) {
                case 'text':
                    $div->setAttribute('class', 'tps-block-text');
                    self::setHtml($div, TpsMarkdown::render((string)($b['md'] ?? '')));
                    break;
                case 'photo':
                    $div->setAttribute('class', 'tps-block-photo' . (!empty($b['wide']) ? ' tps-wide' : ''));
                    $div->appendChild($this->photoFigure($doc, (string)($b['photo'] ?? ''), 'auto'));
                    break;
                case 'gallery':
                    $div->setAttribute('class', 'tps-gallery');
                    foreach ((array)($b['photos'] ?? []) as $p) $div->appendChild($this->photoFigure($doc, is_array($p) ? (string)($p['photo'] ?? '') : (string)$p, '4 / 3'));
                    break;
                case 'youtube':
                case 'vimeo':
                    $id = (string)($b['id'] ?? '');
                    if (preg_match('~(?:youtu\.be/|[?&]v=|/embed/|/shorts/)([A-Za-z0-9_-]{11})~', $id, $m)) $id = $m[1];
                    if (preg_match('~vimeo\.com/(?:video/)?(\d{6,12})~', $id, $m)) $id = $m[1];
                    if (!preg_match('/^[A-Za-z0-9_-]{6,20}$/D', $id)) continue 2;
                    $div->setAttribute('class', 'tps-video');
                    $f = $doc->createElement('iframe');
                    $f->setAttribute('src', $type === 'youtube' ? "https://www.youtube-nocookie.com/embed/$id" : "https://player.vimeo.com/video/$id");
                    $f->setAttribute('title', (string)($b['title'] ?? ''));
                    $f->setAttribute('style', 'width:100%;aspect-ratio:16/9;border:0');
                    $f->setAttribute('allowfullscreen', '');
                    $div->appendChild($f);
                    break;
                case 'video':
                    $v = $doc->createElement('video');
                    $v->setAttribute('controls', '');
                    $v->setAttribute('style', 'width:100%');
                    $v->setAttribute('src', (string)($b['src'] ?? ''));
                    $div->appendChild($v);
                    break;
                default:
                    continue 2;
            }
            if (is_string($b['caption'] ?? null) && $b['caption'] !== '') { $c = $doc->createElement('p'); $c->setAttribute('class', 'tps-caption'); $c->textContent = $b['caption']; $div->appendChild($c); }
            $wrap->appendChild($div);
        }
        $el->appendChild($wrap);
    }

    private static function setHtml(DOMElement $el, string $html): void
    {
        while ($el->firstChild) $el->removeChild($el->firstChild);
        if (trim($html) === '') return;
        $tmp = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $tmp->loadHTML('<?xml encoding="UTF-8"><div id="tps-root">' . $html . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $root = $tmp->getElementById('tps-root');
        if (!$root) return;
        foreach (iterator_to_array($root->childNodes) as $n) $el->appendChild($el->ownerDocument->importNode($n, true));
    }
}
