<?php

declare(strict_types=1);

namespace App\Services\Pdf;

/**
 * Reads what a PDF needs from a TrueType font: glyph ids by character (cmap format 4 or 12),
 * advance widths, and the metrics for the font descriptor. The font file is embedded whole,
 * so it should be small (the vendored DejaVu Sans is subset to Latin and Greek).
 */
final class TrueTypeFont
{
    public readonly string $data;
    public readonly string $name;
    public readonly int $unitsPerEm;
    /** @var array{0:int,1:int,2:int,3:int} */
    public readonly array $bbox;
    public readonly int $ascent;
    public readonly int $descent;
    public readonly int $capHeight;
    /** @var array<int,int> code point => glyph id */
    private array $cmap = [];
    /** @var list<int> advance width by glyph id, in font units */
    private array $widths = [];
    /** @var array<string,array{0:int,1:int}> tag => [offset, length] */
    private array $tables = [];

    public function __construct(string $file)
    {
        $data = @file_get_contents($file);
        if ($data === false || strlen($data) < 12) {
            throw new \RuntimeException('Cannot read font ' . basename($file));
        }
        $this->data = $data;
        $numTables = $this->u16(4);
        for ($i = 0; $i < $numTables; $i++) {
            $o = 12 + 16 * $i;
            $this->tables[substr($data, $o, 4)] = [$this->u32($o + 8), $this->u32($o + 12)];
        }
        foreach (['head', 'hhea', 'hmtx', 'cmap', 'maxp'] as $tag) {
            if (!isset($this->tables[$tag])) {
                throw new \RuntimeException("Font has no {$tag} table");
            }
        }
        $head = $this->tables['head'][0];
        $this->unitsPerEm = $this->u16($head + 18);
        $this->bbox = [$this->scale($this->s16($head + 36)), $this->scale($this->s16($head + 38)),
            $this->scale($this->s16($head + 40)), $this->scale($this->s16($head + 42))];
        $hhea = $this->tables['hhea'][0];
        $this->ascent = $this->scale($this->s16($hhea + 4));
        $this->descent = $this->scale($this->s16($hhea + 6));
        $os2 = $this->tables['OS/2'][0] ?? null;
        $this->capHeight = $os2 !== null && $this->u16($os2) >= 2 ? $this->scale($this->s16($os2 + 88)) : $this->ascent;
        $this->name = (string) preg_replace('/[^A-Za-z0-9-]/', '', pathinfo($file, PATHINFO_FILENAME));

        $numGlyphs = $this->u16($this->tables['maxp'][0] + 4);
        $numMetrics = $this->u16($hhea + 34);
        $hmtx = $this->tables['hmtx'][0];
        $last = 0;
        for ($g = 0; $g < $numGlyphs; $g++) {
            if ($g < $numMetrics) {
                $last = $this->u16($hmtx + 4 * $g);
            }
            $this->widths[] = $last;
        }
        $this->readCmap();
    }

    /** Glyph id for a code point (0 = missing). */
    public function glyph(int $codePoint): int
    {
        return $this->cmap[$codePoint] ?? 0;
    }

    /** Advance width of a glyph in 1/1000 em. */
    public function width(int $glyph): int
    {
        return $this->scale($this->widths[$glyph] ?? 0);
    }

    private function scale(int $v): int
    {
        return (int) round($v * 1000 / $this->unitsPerEm);
    }

    private function readCmap(): void
    {
        $base = $this->tables['cmap'][0];
        $count = $this->u16($base + 2);
        $best = null;
        for ($i = 0; $i < $count; $i++) {
            $platform = $this->u16($base + 4 + 8 * $i);
            $encoding = $this->u16($base + 6 + 8 * $i);
            $offset = $base + $this->u32($base + 8 + 8 * $i);
            $format = $this->u16($offset);
            if ($format === 12 && ($platform === 0 || ($platform === 3 && $encoding === 10))) {
                $best = [$format, $offset];
                break;
            }
            if ($format === 4 && ($platform === 0 || ($platform === 3 && $encoding === 1))) {
                $best ??= [$format, $offset];
            }
        }
        if ($best === null) {
            throw new \RuntimeException('Font has no Unicode cmap');
        }
        [$format, $o] = $best;
        if ($format === 12) {
            $groups = $this->u32($o + 12);
            for ($i = 0; $i < $groups; $i++) {
                $g = $o + 16 + 12 * $i;
                [$start, $end, $glyph] = [$this->u32($g), $this->u32($g + 4), $this->u32($g + 8)];
                for ($c = $start; $c <= $end; $c++) {
                    $this->cmap[$c] = $glyph + $c - $start;
                }
            }
            return;
        }
        $segX2 = $this->u16($o + 6);
        $ends = $o + 14;
        $starts = $ends + $segX2 + 2;
        $deltas = $starts + $segX2;
        $ranges = $deltas + $segX2;
        for ($s = 0; $s < $segX2 / 2; $s++) {
            $end = $this->u16($ends + 2 * $s);
            $start = $this->u16($starts + 2 * $s);
            $delta = $this->s16($deltas + 2 * $s);
            $rangeOffset = $this->u16($ranges + 2 * $s);
            for ($c = $start; $c <= $end && $c !== 0xFFFF; $c++) {
                if ($rangeOffset === 0) {
                    $glyph = ($c + $delta) & 0xFFFF;
                } else {
                    $glyph = $this->u16($ranges + 2 * $s + $rangeOffset + 2 * ($c - $start));
                    $glyph = $glyph === 0 ? 0 : ($glyph + $delta) & 0xFFFF;
                }
                if ($glyph !== 0) {
                    $this->cmap[$c] = $glyph;
                }
            }
        }
    }

    private function u16(int $o): int
    {
        return unpack('n', $this->data, $o)[1];
    }

    private function s16(int $o): int
    {
        $v = $this->u16($o);
        return $v >= 0x8000 ? $v - 0x10000 : $v;
    }

    private function u32(int $o): int
    {
        return unpack('N', $this->data, $o)[1];
    }
}
