<?php

declare(strict_types=1);

namespace App\Services\Content;

/**
 * A small YAML subset, enough for event files and form definitions, with no extension or
 * library needed (ADR 0007).
 *
 * Supported: block mappings and sequences (including "- key: value" items), comments,
 * plain / 'single' / "double" quoted scalars, null/true/false/ints/floats, literal (|) and
 * folded (>) block scalars, and one-line flow collections ([a, b], {el: x, en: y}).
 * Not supported: anchors, aliases, tags, multi-document streams, multi-line flow collections.
 */
final class Yaml
{
    /** @var list<array{indent:int, text:string, line:int}> */
    private array $lines = [];
    /** @var list<string> raw lines, for block scalars */
    private array $raw = [];
    private int $pos = 0;

    public static function parse(string $yaml): mixed
    {
        $parser = new self();
        $parser->raw = preg_split('/\r\n|\n|\r/', str_replace("\t", '    ', $yaml)) ?: [];
        foreach ($parser->raw as $i => $line) {
            $trimmed = ltrim($line, ' ');
            if ($trimmed === '' || $trimmed[0] === '#' || $trimmed === '---' || $trimmed === '...') {
                continue;
            }
            $parser->lines[] = ['indent' => strlen($line) - strlen($trimmed), 'text' => rtrim($trimmed), 'line' => $i];
        }
        if ($parser->lines === []) {
            return null;
        }
        $value = $parser->parseBlock($parser->lines[0]['indent']);
        if ($parser->pos < count($parser->lines)) {
            $parser->fail('Unexpected indentation');
        }
        return $value;
    }

    private function parseBlock(int $indent): mixed
    {
        $first = $this->lines[$this->pos];
        if ($first['text'] === '-' || str_starts_with($first['text'], '- ')) {
            return $this->parseSequence($indent);
        }
        if ($this->splitKey($first['text']) !== null) {
            return $this->parseMapping($indent);
        }
        $this->pos++;
        return $this->scalar($first['text']);
    }

    private function parseSequence(int $indent): array
    {
        $items = [];
        while ($this->pos < count($this->lines)) {
            $line = $this->lines[$this->pos];
            if ($line['indent'] < $indent) {
                break;
            }
            if ($line['indent'] > $indent || !($line['text'] === '-' || str_starts_with($line['text'], '- '))) {
                if ($line['indent'] === $indent) {
                    break; // a mapping key at the same level ends a "key:\n- item" list
                }
                $this->fail('Bad indentation in list');
            }
            $rest = ltrim(substr($line['text'], 1), ' ');
            if ($rest === '') {
                $this->pos++;
                $items[] = $this->nestedValue($indent);
                continue;
            }
            // "- key: value" starts a mapping whose keys are indented to the text after "- ".
            $childIndent = $indent + (strlen($line['text']) - strlen($rest));
            if ($rest[0] !== '[' && $rest[0] !== '{' && $this->splitKey($rest) !== null) {
                $this->lines[$this->pos] = ['indent' => $childIndent, 'text' => $rest, 'line' => $line['line']];
                $items[] = $this->parseMapping($childIndent);
                continue;
            }
            $this->pos++;
            $items[] = $this->inlineOrBlockScalar($rest, $indent, $line['line']);
        }
        return $items;
    }

    private function parseMapping(int $indent): array
    {
        $map = [];
        while ($this->pos < count($this->lines)) {
            $line = $this->lines[$this->pos];
            if ($line['indent'] < $indent) {
                break;
            }
            if ($line['indent'] > $indent) {
                $this->fail('Bad indentation');
            }
            $split = $this->splitKey($line['text']);
            if ($split === null) {
                if (str_starts_with($line['text'], '- ') || $line['text'] === '-') {
                    break;
                }
                $this->fail('Expected "key: value"');
            }
            [$key, $rest] = $split;
            $this->pos++;
            $map[$key] = $rest === '' ? $this->nestedValue($indent, true) : $this->inlineOrBlockScalar($rest, $indent, $line['line']);
        }
        return $map;
    }

    /** The value on the following, more indented lines (or a same-indent list after a key). */
    private function nestedValue(int $indent, bool $allowSameIndentList = false): mixed
    {
        if ($this->pos >= count($this->lines)) {
            return null;
        }
        $next = $this->lines[$this->pos];
        $isList = $next['text'] === '-' || str_starts_with($next['text'], '- ');
        if ($next['indent'] > $indent || ($allowSameIndentList && $isList && $next['indent'] === $indent)) {
            return $this->parseBlock($next['indent']);
        }
        return null;
    }

    private function inlineOrBlockScalar(string $text, int $indent, int $rawLine): mixed
    {
        if (preg_match('/^([|>])([+-]?)\s*(#.*)?$/', $text, $m)) {
            return $this->blockScalar($m[1], $m[2], $indent, $rawLine);
        }
        return $this->scalar($text);
    }

    /** Literal (|) or folded (>) block: reads raw lines, including blank ones. */
    private function blockScalar(string $style, string $chomp, int $parentIndent, int $rawLine): string
    {
        $collected = [];
        $blockIndent = null;
        $i = $rawLine + 1;
        for (; $i < count($this->raw); $i++) {
            $line = $this->raw[$i];
            if (trim($line) === '') {
                $collected[] = '';
                continue;
            }
            $lineIndent = strlen($line) - strlen(ltrim($line, ' '));
            $blockIndent ??= $lineIndent;
            if ($lineIndent <= $parentIndent || $lineIndent < $blockIndent) {
                break;
            }
            $collected[] = substr($line, $blockIndent);
        }
        // Skip the parsed lines that belonged to this block.
        while ($this->pos < count($this->lines) && $this->lines[$this->pos]['line'] < $i) {
            $this->pos++;
        }
        $trailing = 0;
        while ($collected !== [] && end($collected) === '') {
            array_pop($collected);
            $trailing++;
        }
        if ($style === '>') {
            $text = '';
            foreach ($collected as $n => $line) {
                if ($n === 0) {
                    $text = $line;
                } elseif ($line === '' || $collected[$n - 1] === '' || $line[0] === ' ') {
                    $text .= "\n" . $line;
                } else {
                    $text .= ' ' . $line;
                }
            }
        } else {
            $text = implode("\n", $collected);
        }
        return match ($chomp) {
            '-' => $text,
            '+' => $text . str_repeat("\n", $trailing + 1),
            default => $text === '' ? '' : $text . "\n",
        };
    }

    /** @return array{0:string, 1:string}|null key and the rest of the line */
    private function splitKey(string $text): ?array
    {
        if (preg_match('/^("(?:[^"\\\\]|\\\\.)*"|\'(?:[^\']|\'\')*\')\s*:(?:\s+(.*))?$/', $text, $m)) {
            return [(string) $this->scalar($m[1]), $this->stripComment($m[2] ?? '')];
        }
        if (preg_match('/^([^\s\'"#\[\]{},&*!|>%@`-][^#]*?|-[^\s#][^#]*?)\s*:(?:\s+(.*))?$/', $text, $m) && !str_contains($m[1], ': ')) {
            return [$m[1], $this->stripComment($m[2] ?? '')];
        }
        return null;
    }

    private function stripComment(string $text): string
    {
        $quote = null;
        $len = strlen($text);
        for ($i = 0; $i < $len; $i++) {
            $c = $text[$i];
            if ($quote !== null) {
                if ($c === '\\' && $quote === '"') {
                    $i++;
                } elseif ($c === $quote) {
                    $quote = null;
                }
            } elseif ($c === '"' || $c === "'") {
                $quote = $c;
            } elseif ($c === '#' && ($i === 0 || $text[$i - 1] === ' ')) {
                return rtrim(substr($text, 0, $i));
            }
        }
        return trim($text);
    }

    private function scalar(string $text): mixed
    {
        $text = trim($this->stripComment($text));
        if ($text === '') {
            return null;
        }
        if ($text[0] === '[' || $text[0] === '{') {
            $i = 0;
            $value = $this->flow($text, $i);
            if (trim(substr($text, $i)) !== '') {
                $this->fail('Unexpected text after ' . $text[0]);
            }
            return $value;
        }
        if ($text[0] === '"' || $text[0] === "'") {
            $i = 0;
            $value = $this->quoted($text, $i);
            if (trim(substr($text, $i)) !== '') {
                $this->fail('Unexpected text after a quoted string');
            }
            return $value;
        }
        return self::plain($text);
    }

    private static function plain(string $text): mixed
    {
        $lower = strtolower($text);
        return match (true) {
            in_array($lower, ['null', '~'], true) => null,
            $lower === 'true' => true,
            $lower === 'false' => false,
            (bool) preg_match('/^-?(0|[1-9][0-9]*)$/', $text) && strlen($text) < 19 => (int) $text,
            (bool) preg_match('/^-?(0|[1-9][0-9]*)\.[0-9]+$/', $text) => (float) $text,
            default => $text,
        };
    }

    private function quoted(string $s, int &$i): string
    {
        $q = $s[$i++];
        $out = '';
        $len = strlen($s);
        while ($i < $len) {
            $c = $s[$i++];
            if ($q === "'" && $c === "'") {
                if (($s[$i] ?? '') === "'") {
                    $out .= "'";
                    $i++;
                    continue;
                }
                return $out;
            }
            if ($q === '"' && $c === '"') {
                return $out;
            }
            if ($q === '"' && $c === '\\') {
                $e = $s[$i++] ?? '';
                if ($e === 'u') {
                    $out .= mb_chr((int) hexdec(substr($s, $i, 4)), 'UTF-8');
                    $i += 4;
                } else {
                    $out .= ['n' => "\n", 't' => "\t", 'r' => "\r", '0' => "\0", '"' => '"', '\\' => '\\', '/' => '/'][$e] ?? $e;
                }
                continue;
            }
            $out .= $c;
        }
        $this->fail('Unclosed quote');
    }

    private function flow(string $s, int &$i): mixed
    {
        $this->skipSpaces($s, $i);
        $c = $s[$i] ?? '';
        if ($c === '[' || $c === '{') {
            $close = $c === '[' ? ']' : '}';
            $i++;
            $result = [];
            while (true) {
                $this->skipSpaces($s, $i);
                if (($s[$i] ?? '') === $close) {
                    $i++;
                    return $result;
                }
                if ($close === '}') {
                    $key = (string) $this->flowAtom($s, $i, true);
                    $this->skipSpaces($s, $i);
                    if (($s[$i] ?? '') !== ':') {
                        $this->fail('Expected ":" in {…}');
                    }
                    $i++;
                    $result[$key] = $this->flow($s, $i);
                } else {
                    $result[] = $this->flow($s, $i);
                }
                $this->skipSpaces($s, $i);
                $sep = $s[$i] ?? '';
                if ($sep === ',') {
                    $i++;
                } elseif ($sep !== $close) {
                    $this->fail('Expected "," or "' . $close . '"');
                }
            }
        }
        return $this->flowAtom($s, $i, false);
    }

    private function flowAtom(string $s, int &$i, bool $isKey): mixed
    {
        $this->skipSpaces($s, $i);
        $c = $s[$i] ?? '';
        if ($c === '"' || $c === "'") {
            return $this->quoted($s, $i);
        }
        $start = $i;
        $len = strlen($s);
        while ($i < $len && !in_array($s[$i], [',', ']', '}'], true) && !($isKey && $s[$i] === ':')) {
            if ($s[$i] === ':' && ($s[$i + 1] ?? ' ') === ' ' && !$isKey) {
                break;
            }
            $i++;
        }
        $text = trim(substr($s, $start, $i - $start));
        return $isKey ? $text : self::plain($text);
    }

    private function skipSpaces(string $s, int &$i): void
    {
        while (($s[$i] ?? '') === ' ') {
            $i++;
        }
    }

    private function fail(string $message): never
    {
        $line = $this->lines[min($this->pos, count($this->lines) - 1)]['line'] ?? 0;
        throw new YamlException($message . ' on line ' . ($line + 1));
    }

    // ---------------------------------------------------------------- dump

    /**
     * Write YAML. With $compact, small maps and lists (scalars, or one level of nesting, that fit on
     * one line) are written in flow style, e.g. "{ price: 9500, until: \"2026-12-31\" }", so a
     * generated form reads like a hand-written one.
     */
    public static function dump(mixed $value, bool $compact = false): string
    {
        return self::dumpNode($value, 0, $compact);
    }

    private static function dumpNode(mixed $value, int $indent, bool $compact = false): string
    {
        $pad = str_repeat(' ', $indent);
        if (!is_array($value)) {
            return $pad . self::dumpScalar($value, $indent) . "\n";
        }
        if ($value === []) {
            return $pad . "[]\n";
        }
        $out = '';
        if (array_is_list($value)) {
            foreach ($value as $item) {
                if ($compact && ($flow = self::flow1($item, $indent + 2)) !== null) {
                    $out .= $pad . '- ' . $flow . "\n";
                } elseif (is_array($item) && $item !== [] && !array_is_list($item)) {
                    // "- first: x" then the other keys aligned under "first"
                    $body = self::dumpNode($item, $indent + 2, $compact);
                    $out .= $pad . '- ' . substr($body, $indent + 2);
                } elseif (is_array($item) && $item !== []) {
                    $out .= $pad . "-\n" . self::dumpNode($item, $indent + 2, $compact);
                } else {
                    $out .= $pad . '- ' . self::inline($item, $indent + 2) . "\n";
                }
            }
            return $out;
        }
        foreach ($value as $key => $item) {
            $k = self::dumpKey((string) $key);
            if ($compact && is_array($item) && ($flow = self::flow1($item, $indent + strlen($k) + 2)) !== null) {
                $out .= $pad . $k . ': ' . $flow . "\n";
            } elseif (is_array($item) && $item !== []) {
                $out .= $pad . $k . ":\n" . self::dumpNode($item, $indent + 2, $compact);
            } else {
                $out .= $pad . $k . ': ' . self::inline($item, $indent + 2) . "\n";
            }
        }
        return $out;
    }

    /** Flow style for a small non-empty array, or null when it does not fit on one line. */
    private static function flow1(mixed $value, int $column): ?string
    {
        if (!is_array($value) || $value === []) {
            return null;
        }
        $text = self::flowNode($value, 0);
        return $text !== null && $column + mb_strlen($text) <= 110 ? $text : null;
    }

    private static function flowNode(mixed $value, int $depth): ?string
    {
        if (!is_array($value)) {
            if (is_string($value)) {
                if (str_contains($value, "\n") || str_contains($value, "\r")) {
                    return null;
                }
                return preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $value) && self::plain($value) === $value
                    && !preg_match('/^(yes|no|on|off|y|n)$/i', $value) ? $value : self::doubleQuote($value);
            }
            return self::dumpScalar($value, 0);
        }
        if ($value === []) {
            return '[]';
        }
        if ($depth >= 2) {
            return null;
        }
        $parts = [];
        foreach ($value as $key => $item) {
            $text = self::flowNode($item, $depth + 1);
            if ($text === null) {
                return null;
            }
            $parts[] = array_is_list($value) ? $text : self::dumpKey((string) $key) . ': ' . $text;
        }
        return array_is_list($value) ? '[' . implode(', ', $parts) . ']' : '{ ' . implode(', ', $parts) . ' }';
    }

    private static function inline(mixed $value, int $indent): string
    {
        if (is_array($value)) {
            return $value === [] ? '[]' : '{}';
        }
        return self::dumpScalar($value, $indent);
    }

    private static function dumpKey(string $key): string
    {
        return preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.\/-]*$/', $key) ? $key : self::doubleQuote($key);
    }

    private static function dumpScalar(mixed $value, int $indent): string
    {
        return match (true) {
            $value === null => 'null',
            $value === true => 'true',
            $value === false => 'false',
            is_int($value) => (string) $value,
            is_float($value) => is_finite($value) ? rtrim(rtrim(sprintf('%.10F', $value), '0'), '.') . (floor($value) === $value ? '.0' : '') : '0',
            default => self::dumpString((string) $value, $indent),
        };
    }

    private static function dumpString(string $s, int $indent): string
    {
        if (str_contains($s, "\n")) {
            $pad = str_repeat(' ', $indent);
            // Literal block for readable multi-line text; odd shapes (leading spaces, several
            // trailing newlines, \r) are double-quoted instead so they round-trip exactly.
            if ($s[0] === ' ' || str_ends_with($s, "\n\n") || str_contains($s, "\r")) {
                return self::doubleQuote($s);
            }
            $chomp = str_ends_with($s, "\n") ? '' : '-';
            $lines = array_map(static fn ($l) => $l === '' ? '' : $pad . $l, explode("\n", rtrim($s, "\n")));
            return '|' . $chomp . "\n" . implode("\n", $lines);
        }
        if ($s === '' || self::plain($s) !== $s || preg_match('/^[\s\'"#\[\]{},&*!|>%@`?:-]|[\s]$|: | #|^(yes|no|on|off|y|n)$/i', $s)) {
            return self::doubleQuote($s);
        }
        return $s;
    }

    private static function doubleQuote(string $s): string
    {
        return '"' . strtr($s, ['\\' => '\\\\', '"' => '\\"', "\n" => '\\n', "\t" => '\\t', "\r" => '\\r']) . '"';
    }
}
