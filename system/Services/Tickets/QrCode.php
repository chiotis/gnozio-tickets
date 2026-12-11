<?php

declare(strict_types=1);

namespace App\Services\Tickets;

/**
 * A small QR Code encoder (ISO/IEC 18004): byte mode, error correction level M, versions 1–40,
 * automatic mask choice. Enough for ticket payloads (about 60 bytes, version 4). No images: the
 * matrix is drawn as SVG for pages and as rectangles in PDFs. Written for this project after the
 * public description of the algorithm; no third-party code.
 */
final class QrCode
{
    /** Error-correction codewords per block, level M, by version (index 0 unused). */
    private const ECC_PER_BLOCK = [0, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26,
        26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28];
    /** Number of error-correction blocks, level M, by version. */
    private const BLOCKS = [0, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16,
        17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49];
    private const FORMAT_M = 0;

    public readonly int $version;
    public readonly int $size;
    /** @var list<list<bool>> [row][column], true = dark */
    private array $modules = [];
    /** @var list<list<bool>> */
    private array $isFunction = [];

    private function __construct(int $version)
    {
        $this->version = $version;
        $this->size = $version * 4 + 17;
        $row = array_fill(0, $this->size, false);
        $this->modules = array_fill(0, $this->size, $row);
        $this->isFunction = array_fill(0, $this->size, $row);
    }

    /** Encode bytes (UTF-8 text is fine) into the smallest version that holds them. */
    public static function encode(string $data): self
    {
        $len = strlen($data);
        for ($v = 1; $v <= 40; $v++) {
            $countBits = $v <= 9 ? 8 : 16;
            if (4 + $countBits + 8 * $len <= self::dataCodewords($v) * 8) {
                break;
            }
        }
        if ($v > 40) {
            throw new \InvalidArgumentException('Data too long for a QR code');
        }
        $bits = [];
        $push = static function (int $value, int $n) use (&$bits): void {
            for ($i = $n - 1; $i >= 0; $i--) {
                $bits[] = ($value >> $i) & 1;
            }
        };
        $push(0b0100, 4);
        $push($len, $v <= 9 ? 8 : 16);
        for ($i = 0; $i < $len; $i++) {
            $push(ord($data[$i]), 8);
        }
        $capacity = self::dataCodewords($v) * 8;
        $push(0, min(4, $capacity - count($bits)));
        $push(0, (8 - count($bits) % 8) % 8);
        $codewords = [];
        foreach (array_chunk($bits, 8) as $byte) {
            $codewords[] = (int) bindec(implode('', $byte));
        }
        for ($pad = 0xEC; count($codewords) < self::dataCodewords($v); $pad ^= 0xEC ^ 0x11) {
            $codewords[] = $pad;
        }

        $qr = new self($v);
        $qr->drawFunctionPatterns();
        $qr->drawCodewords(self::addEcc($codewords, $v));
        $best = 0;
        $bestPenalty = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $qr->applyMask($mask);
            $qr->drawFormatBits($mask);
            $penalty = $qr->penalty();
            if ($penalty < $bestPenalty) {
                $best = $mask;
                $bestPenalty = $penalty;
            }
            $qr->applyMask($mask); // XOR again undoes it
        }
        $qr->applyMask($best);
        $qr->drawFormatBits($best);
        return $qr;
    }

    public function dark(int $x, int $y): bool
    {
        return $x >= 0 && $y >= 0 && $x < $this->size && $y < $this->size && $this->modules[$y][$x];
    }

    /** @return list<list<bool>> */
    public function matrix(): array
    {
        return $this->modules;
    }

    /** Horizontal runs of dark modules as [x, y, width]: few shapes for SVG and PDF. */
    public function runs(): array
    {
        $out = [];
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if ($this->modules[$y][$x]) {
                    $start = $x;
                    while ($x + 1 < $this->size && $this->modules[$y][$x + 1]) {
                        $x++;
                    }
                    $out[] = [$start, $y, $x - $start + 1];
                }
            }
        }
        return $out;
    }

    /** A scalable SVG with a 4-module quiet zone. */
    public function svg(string $title = ''): string
    {
        $n = $this->size + 8;
        $path = '';
        foreach ($this->runs() as [$x, $y, $w]) {
            $path .= 'M' . ($x + 4) . ' ' . ($y + 4) . 'h' . $w . 'v1h-' . $w . 'z';
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $n . ' ' . $n . '" shape-rendering="crispEdges" role="img"'
            . ($title !== '' ? ' aria-label="' . htmlspecialchars($title, ENT_QUOTES) . '"' : '') . '>'
            . '<rect width="' . $n . '" height="' . $n . '" fill="#fff"/><path d="' . $path . '" fill="#000"/></svg>';
    }

    // ---------------------------------------------------------------- layout

    private static function rawModules(int $v): int
    {
        $result = (16 * $v + 128) * $v + 64;
        if ($v >= 2) {
            $align = intdiv($v, 7) + 2;
            $result -= (25 * $align - 10) * $align - 55;
            if ($v >= 7) {
                $result -= 36;
            }
        }
        return $result;
    }

    private static function dataCodewords(int $v): int
    {
        return intdiv(self::rawModules($v), 8) - self::ECC_PER_BLOCK[$v] * self::BLOCKS[$v];
    }

    /** @return list<int> */
    private function alignmentPositions(): array
    {
        if ($this->version === 1) {
            return [];
        }
        $count = intdiv($this->version, 7) + 2;
        $step = $this->version === 32 ? 26 : (int) ceil(($this->version * 4 + 4) / ($count * 2 - 2)) * 2;
        $out = [6];
        for ($pos = $this->size - 7; count($out) < $count; $pos -= $step) {
            array_splice($out, 1, 0, [$pos]);
        }
        return $out;
    }

    private function set(int $x, int $y, bool $dark): void
    {
        $this->modules[$y][$x] = $dark;
        $this->isFunction[$y][$x] = true;
    }

    private function drawFunctionPatterns(): void
    {
        for ($i = 0; $i < $this->size; $i++) {
            $this->set(6, $i, $i % 2 === 0);
            $this->set($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$this->size - 4, 3], [3, $this->size - 4]] as [$cx, $cy]) {
            for ($dy = -4; $dy <= 4; $dy++) {
                for ($dx = -4; $dx <= 4; $dx++) {
                    $x = $cx + $dx;
                    $y = $cy + $dy;
                    if ($x >= 0 && $x < $this->size && $y >= 0 && $y < $this->size) {
                        $d = max(abs($dx), abs($dy));
                        $this->set($x, $y, $d !== 2 && $d !== 4);
                    }
                }
            }
        }
        $pos = $this->alignmentPositions();
        $last = count($pos) - 1;
        foreach ($pos as $i => $ax) {
            foreach ($pos as $j => $ay) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0)) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $this->set($ax + $dx, $ay + $dy, max(abs($dx), abs($dy)) !== 1);
                    }
                }
            }
        }
        $this->drawFormatBits(0); // reserve the area; the real bits come with the mask
        if ($this->version >= 7) {
            $rem = $this->version;
            for ($i = 0; $i < 12; $i++) {
                $rem = ($rem << 1) ^ (($rem >> 11) * 0x1F25);
            }
            $bits = ($this->version << 12) | $rem;
            for ($i = 0; $i < 18; $i++) {
                $dark = (($bits >> $i) & 1) === 1;
                $a = $this->size - 11 + $i % 3;
                $b = intdiv($i, 3);
                $this->set($a, $b, $dark);
                $this->set($b, $a, $dark);
            }
        }
    }

    private function drawFormatBits(int $mask): void
    {
        $data = (self::FORMAT_M << 3) | $mask;
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ (($rem >> 9) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;
        $bit = static fn (int $i): bool => (($bits >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) {
            $this->set(8, $i, $bit($i));
        }
        $this->set(8, 7, $bit(6));
        $this->set(8, 8, $bit(7));
        $this->set(7, 8, $bit(8));
        for ($i = 9; $i < 15; $i++) {
            $this->set(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->set($this->size - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->set(8, $this->size - 15 + $i, $bit($i));
        }
        $this->set(8, $this->size - 8, true);
    }

    /** @param list<int> $data */
    private function drawCodewords(array $data): void
    {
        $i = 0;
        $total = count($data) * 8;
        for ($right = $this->size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $this->size; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = (($right + 1) & 2) === 0;
                    $y = $upward ? $this->size - 1 - $vert : $vert;
                    if (!$this->isFunction[$y][$x] && $i < $total) {
                        $this->modules[$y][$x] = (($data[$i >> 3] >> (7 - ($i & 7))) & 1) === 1;
                        $i++;
                    }
                }
            }
        }
    }

    private function applyMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                if ($this->isFunction[$y][$x]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => ($x + $y) % 2 === 0,
                    1 => $y % 2 === 0,
                    2 => $x % 3 === 0,
                    3 => ($x + $y) % 3 === 0,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2 === 0,
                    5 => ($x * $y) % 2 + ($x * $y) % 3 === 0,
                    6 => (($x * $y) % 2 + ($x * $y) % 3) % 2 === 0,
                    default => ((($x + $y) % 2) + ($x * $y) % 3) % 2 === 0,
                };
                if ($invert) {
                    $this->modules[$y][$x] = !$this->modules[$y][$x];
                }
            }
        }
    }

    /** The standard's mask penalty (runs, 2×2 blocks, finder look-alikes, balance). */
    private function penalty(): int
    {
        $n = $this->size;
        $score = 0;
        $dark = 0;
        $lines = [];
        for ($i = 0; $i < $n; $i++) {
            $row = '';
            $col = '';
            for ($j = 0; $j < $n; $j++) {
                $row .= $this->modules[$i][$j] ? '1' : '0';
                $col .= $this->modules[$j][$i] ? '1' : '0';
            }
            $lines[] = $row;
            $lines[] = $col;
            $dark += substr_count($row, '1');
        }
        foreach ($lines as $line) {
            if (preg_match_all('/0{5,}|1{5,}/', $line, $m)) {
                foreach ($m[0] as $run) {
                    $score += 3 + strlen($run) - 5;
                }
            }
            $score += 40 * (preg_match_all('/(?=10111010000|00001011101)/', $line) ?: 0);
        }
        for ($y = 0; $y < $n - 1; $y++) {
            for ($x = 0; $x < $n - 1; $x++) {
                $c = $this->modules[$y][$x];
                if ($c === $this->modules[$y][$x + 1] && $c === $this->modules[$y + 1][$x] && $c === $this->modules[$y + 1][$x + 1]) {
                    $score += 3;
                }
            }
        }
        $total = $n * $n;
        $k = (int) ceil(abs($dark * 20 - $total * 10) / $total) - 1;
        return $score + max(0, $k) * 10;
    }

    // ---------------------------------------------------------------- Reed-Solomon

    /** @param list<int> $data @return list<int> data and ECC, split into blocks and interleaved */
    private static function addEcc(array $data, int $v): array
    {
        $numBlocks = self::BLOCKS[$v];
        $eccLen = self::ECC_PER_BLOCK[$v];
        $raw = intdiv(self::rawModules($v), 8);
        $numShort = $numBlocks - $raw % $numBlocks;
        $shortLen = intdiv($raw, $numBlocks);
        $divisor = self::divisor($eccLen);
        $blocks = [];
        $k = 0;
        for ($i = 0; $i < $numBlocks; $i++) {
            $take = $shortLen - $eccLen + ($i < $numShort ? 0 : 1);
            $dat = array_slice($data, $k, $take);
            $k += $take;
            $ecc = self::remainder($dat, $divisor);
            if ($i < $numShort) {
                $dat[] = 0;
            }
            $blocks[] = array_merge($dat, $ecc);
        }
        $out = [];
        $width = count($blocks[0]);
        for ($i = 0; $i < $width; $i++) {
            foreach ($blocks as $j => $block) {
                if ($i !== $shortLen - $eccLen || $j >= $numShort) {
                    $out[] = $block[$i];
                }
            }
        }
        return $out;
    }

    private static function divisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::mul($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::mul($root, 0x02);
        }
        return $result;
    }

    private static function remainder(array $data, array $divisor): array
    {
        $result = array_fill(0, count($divisor), 0);
        foreach ($data as $b) {
            $factor = $b ^ array_shift($result);
            $result[] = 0;
            foreach ($divisor as $i => $coef) {
                $result[$i] ^= self::mul($coef, $factor);
            }
        }
        return $result;
    }

    private static function mul(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; $i--) {
            $z = (($z << 1) ^ (($z >> 7) * 0x11D)) & 0xFF;
            $z ^= (($y >> $i) & 1) * $x;
        }
        return $z;
    }
}
