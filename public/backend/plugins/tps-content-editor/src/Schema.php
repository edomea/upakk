<?php
declare(strict_types=1);
/**
 * TPS Content Editor — validazione dei dati con gli schemi JSON che Astro genera dal contratto dei contenuti
 * (.astro/collections/<tipo>.schema.json, copiati dal progetto in backend/content-schemas/).
 * Lo stesso schema Zod valida Markdown, editor ed export: qui si applica il sottoinsieme JSON Schema (draft-07) che Astro
 * produce: type, properties, required, additionalProperties, enum, minLength/maxLength (unità UTF-16 come JavaScript),
 * minimum/maximum, minItems/maxItems, items, pattern, anyOf, format date/date-time/unix-time, $ref locali.
 * Parole chiave sconosciute → errore di caricamento (meglio fermarsi che validare male).
 */
final class TpsCeSchema
{
    private const KNOWN = ['$ref', '$schema', 'definitions', 'type', 'properties', 'required', 'additionalProperties', 'enum', 'minLength', 'maxLength',
        'minimum', 'maximum', 'exclusiveMinimum', 'exclusiveMaximum', 'minItems', 'maxItems', 'items', 'pattern', 'anyOf', 'format', 'default', 'errorMessage', 'description'];

    /** @param array<string,mixed> $schema */
    private function __construct(public readonly string $name, private readonly array $schema, private readonly array $root) {}

    public static function fromFile(string $file): self
    {
        if (!is_file($file) || is_link($file)) throw new RuntimeException('schema mancante: ' . basename($file));
        $root = json_decode((string)file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
        $name = basename($file, '.schema.json');
        return self::fromArray($name, $root);
    }

    public static function fromArray(string $name, array $root): self
    {
        $schema = $root;
        if (isset($root['$ref'])) $schema = self::resolve($root, (string)$root['$ref']);
        self::check($root);
        if (($schema['type'] ?? null) !== 'object') throw new RuntimeException("schema $name: la radice deve essere un oggetto");
        return new self($name, $schema, $root);
    }

    private static function resolve(array $root, string $ref): array
    {
        if (!preg_match('~^#/definitions/([A-Za-z0-9_-]+)$~D', $ref, $m) || !is_array($root['definitions'][$m[1]] ?? null)) throw new RuntimeException('riferimento non supportato: ' . $ref);
        return $root['definitions'][$m[1]];
    }

    private static function check(mixed $node): void
    {
        if (!is_array($node)) return;
        if (!array_is_list($node)) {
            foreach (array_keys($node) as $k) if (!in_array($k, self::KNOWN, true)) throw new RuntimeException('parola chiave dello schema non supportata: ' . $k);
            foreach (['properties', 'definitions'] as $map) foreach ((array)($node[$map] ?? []) as $sub) self::check($sub);
            foreach (['items', 'additionalProperties'] as $k) if (is_array($node[$k] ?? null)) self::check($node[$k]);
            foreach ((array)($node['anyOf'] ?? []) as $sub) self::check($sub);
        }
    }

    /** Proprietà di primo livello (per i moduli dell'editor). */
    public function properties(): array { return $this->schema['properties'] ?? []; }
    public function has(string $property): bool { return isset($this->schema['properties'][$property]); }

    /** @return list<string> errori ("campo: motivo"); vuoto = valido */
    public function validate(mixed $data): array
    {
        $errors = [];
        $this->node($this->schema, $data, '', $errors);
        return $errors;
    }

    private function node(array $s, mixed $v, string $path, array &$errors): void
    {
        $at = $path === '' ? '(radice)' : $path;
        if (isset($s['$ref'])) { $this->node(self::resolve($this->root, (string)$s['$ref']), $v, $path, $errors); return; }
        if (isset($s['anyOf'])) {
            foreach ($s['anyOf'] as $alt) { $e = []; $this->node($alt, $v, $path, $e); if (!$e) return; }
            $errors[] = "$at: valore non ammesso";
            return;
        }
        if (isset($s['type']) && !self::typeOk((string)$s['type'], $v)) { $errors[] = "$at: tipo atteso " . $s['type']; return; }
        if (isset($s['enum']) && !in_array($v, $s['enum'], true)) { $errors[] = "$at: valore non tra quelli ammessi"; return; }
        if (is_string($v)) {
            $len = self::utf16Length($v);
            if (isset($s['minLength']) && $len < $s['minLength']) $errors[] = "$at: almeno {$s['minLength']} caratteri";
            if (isset($s['maxLength']) && $len > $s['maxLength']) $errors[] = "$at: al massimo {$s['maxLength']} caratteri";
            if (isset($s['pattern']) && !self::matches((string)$s['pattern'], $v)) $errors[] = "$at: formato non valido";
            if (isset($s['format']) && !self::formatOk((string)$s['format'], $v)) $errors[] = "$at: formato {$s['format']} non valido";
        }
        if (is_int($v) || is_float($v)) {
            if (isset($s['minimum']) && $v < $s['minimum']) $errors[] = "$at: minimo {$s['minimum']}";
            if (isset($s['maximum']) && $v > $s['maximum']) $errors[] = "$at: massimo {$s['maximum']}";
            if (isset($s['exclusiveMinimum']) && $v <= $s['exclusiveMinimum']) $errors[] = "$at: maggiore di {$s['exclusiveMinimum']}";
            if (isset($s['exclusiveMaximum']) && $v >= $s['exclusiveMaximum']) $errors[] = "$at: minore di {$s['exclusiveMaximum']}";
        }
        if (($s['type'] ?? null) === 'array') {
            if (isset($s['minItems']) && count($v) < $s['minItems']) $errors[] = "$at: almeno {$s['minItems']} elementi";
            if (isset($s['maxItems']) && count($v) > $s['maxItems']) $errors[] = "$at: al massimo {$s['maxItems']} elementi";
            if (is_array($s['items'] ?? null)) foreach ($v as $i => $item) $this->node($s['items'], $item, $path . '[' . $i . ']', $errors);
        }
        if (($s['type'] ?? null) === 'object') {
            $props = $s['properties'] ?? [];
            foreach ((array)($s['required'] ?? []) as $req) if (!array_key_exists($req, $v)) $errors[] = ($path === '' ? '' : "$path.") . "$req: obbligatorio";
            foreach ($v as $k => $item) {
                $kp = $path === '' ? (string)$k : "$path.$k";
                if (isset($props[$k])) $this->node($props[$k], $item, $kp, $errors);
                elseif (($s['additionalProperties'] ?? true) === false) $errors[] = "$kp: campo non previsto";
                elseif (is_array($s['additionalProperties'] ?? null)) $this->node($s['additionalProperties'], $item, $kp, $errors);
            }
        }
    }

    private static function typeOk(string $type, mixed $v): bool
    {
        return match ($type) {
            'string' => is_string($v),
            'integer' => is_int($v) || (is_float($v) && floor($v) === $v && is_finite($v)),
            'number' => is_int($v) || (is_float($v) && is_finite($v)),
            'boolean' => is_bool($v),
            'array' => is_array($v) && array_is_list($v),
            'object' => is_array($v) && ($v === [] || !array_is_list($v)),
            'null' => $v === null,
            default => throw new RuntimeException('tipo dello schema non supportato: ' . $type),
        };
    }

    /** Lunghezza come String.length di JavaScript (unità UTF-16), usata da Zod. */
    public static function utf16Length(string $s): int
    {
        if (!mb_check_encoding($s, 'UTF-8')) return PHP_INT_MAX;
        return intdiv(strlen(mb_convert_encoding($s, 'UTF-16LE', 'UTF-8')), 2);
    }

    private static function matches(string $pattern, string $v): bool
    {
        $re = '/' . str_replace('/', '\/', $pattern) . '/u';
        $r = @preg_match($re, $v);
        if ($r === false) throw new RuntimeException('espressione dello schema non supportata');
        return $r === 1;
    }

    private static function formatOk(string $format, string $v): bool
    {
        return match ($format) {
            'date' => (bool)preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $v, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]),
            'date-time' => (bool)preg_match('/^(\d{4})-(\d{2})-(\d{2})T([01]\d|2[0-3]):[0-5]\d(:[0-5]\d(\.\d{1,9})?)?(Z|[+-]([01]\d|2[0-3]):[0-5]\d)$/D', $v, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]),
            'unix-time' => false,
            default => true,
        };
    }
}
