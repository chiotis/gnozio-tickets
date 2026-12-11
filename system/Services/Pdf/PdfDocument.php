<?php

declare(strict_types=1);

namespace App\Services\Pdf;

use App\Services\Tickets\QrCode;

/**
 * A minimal PDF writer for tickets and booking confirmations: A4 pages, Unicode text in the
 * vendored DejaVu Sans (regular and bold, embedded as Type0/Identity-H fonts with a ToUnicode
 * map so text can be searched and copied), filled rectangles, lines and vector QR codes.
 *
 * Coordinates are in points from the TOP-LEFT corner of the page (the PDF origin is bottom-left;
 * this class converts). Colours are hex strings like "#1f2937".
 */
final class PdfDocument
{
    public const WIDTH = 595.28;
    public const HEIGHT = 841.89;
    private const FONT_DIR = SYSTEM_PATH . '/Vendor/fonts/';

    /** @var array<string,TrueTypeFont> */
    private static array $fontCache = [];
    /** @var array<string,array<int,int>> font key => glyph id => code point */
    private array $used = ['regular' => [], 'bold' => []];
    /** @var list<string> content stream of each page */
    private array $pages = [];
    /** @var list<array{0:float,1:float,2:float,3:float,4:string}> link annotations per page */
    private array $links = [];

    public function __construct(private string $title = '', private string $author = '')
    {
    }

    public static function font(bool $bold = false): TrueTypeFont
    {
        $key = $bold ? 'bold' : 'regular';
        return self::$fontCache[$key] ??= new TrueTypeFont(self::FONT_DIR . ($bold ? 'DejaVuSans-Bold.ttf' : 'DejaVuSans.ttf'));
    }

    public function addPage(): void
    {
        $this->pages[] = '';
        $this->links[] = [];
    }

    public function pageCount(): int
    {
        return count($this->pages);
    }

    // ---------------------------------------------------------------- drawing

    public function text(float $x, float $y, string $text, float $size = 10, bool $bold = false, string $color = '#111827'): void
    {
        if ($text === '') {
            return;
        }
        $hex = $this->glyphs($text, $bold);
        $baseline = self::HEIGHT - $y - $size * 0.8; // $y is the top of the line
        $this->out(sprintf('BT %s /F%s %s Tf %s %s Td <%s> Tj ET', $this->rgb($color, false), $bold ? '2' : '1',
            self::n($size), self::n($x), self::n($baseline), $hex));
    }

    /** Text right-aligned to $right. */
    public function textRight(float $right, float $y, string $text, float $size = 10, bool $bold = false, string $color = '#111827'): void
    {
        $this->text($right - $this->width($text, $size, $bold), $y, $text, $size, $bold, $color);
    }

    /**
     * Wrapped text in a box $width wide; returns the height used.
     * Lines break at spaces; a word longer than the box is cut.
     */
    public function paragraph(float $x, float $y, float $width, string $text, float $size = 10, bool $bold = false, string $color = '#111827', float $leading = 1.35): float
    {
        $lines = $this->wrap($text, $width, $size, $bold);
        foreach ($lines as $i => $line) {
            $this->text($x, $y + $i * $size * $leading, $line, $size, $bold, $color);
        }
        return count($lines) * $size * $leading;
    }

    /** @return list<string> */
    public function wrap(string $text, float $width, float $size = 10, bool $bold = false): array
    {
        $out = [];
        foreach (preg_split('/\R/u', $text) ?: [] as $para) {
            $line = '';
            foreach (preg_split('/ +/u', trim($para)) ?: [] as $word) {
                $try = $line === '' ? $word : $line . ' ' . $word;
                if ($this->width($try, $size, $bold) <= $width) {
                    $line = $try;
                    continue;
                }
                if ($line !== '') {
                    $out[] = $line;
                }
                while ($this->width($word, $size, $bold) > $width && mb_strlen($word) > 1) {
                    $cut = mb_strlen($word) - 1;
                    while ($cut > 1 && $this->width(mb_substr($word, 0, $cut), $size, $bold) > $width) {
                        $cut--;
                    }
                    $out[] = mb_substr($word, 0, $cut);
                    $word = mb_substr($word, $cut);
                }
                $line = $word;
            }
            $out[] = $line;
        }
        return $out;
    }

    /** Width of a string in points. */
    public function width(string $text, float $size = 10, bool $bold = false): float
    {
        $font = self::font($bold);
        $w = 0;
        foreach (mb_str_split($text) as $ch) {
            $w += $font->width($this->glyphFor($font, mb_ord($ch)));
        }
        return $w * $size / 1000;
    }

    public function rect(float $x, float $y, float $w, float $h, ?string $fill = '#f3f4f6', ?string $stroke = null, float $lineWidth = 0.75): void
    {
        $ops = '';
        if ($fill !== null) {
            $ops .= $this->rgb($fill, false) . ' ';
        }
        if ($stroke !== null) {
            $ops .= $this->rgb($stroke, true) . ' ' . self::n($lineWidth) . ' w ';
        }
        $op = $fill !== null && $stroke !== null ? 'B' : ($fill !== null ? 'f' : 'S');
        $this->out($ops . sprintf('%s %s %s %s re %s', self::n($x), self::n(self::HEIGHT - $y - $h), self::n($w), self::n($h), $op));
    }

    public function line(float $x1, float $y1, float $x2, float $y2, string $color = '#d1d5db', float $width = 0.75, bool $dashed = false): void
    {
        $this->out(sprintf('%s %s w %s%s %s m %s %s l S%s', $this->rgb($color, true), self::n($width), $dashed ? '[3 3] 0 d ' : '',
            self::n($x1), self::n(self::HEIGHT - $y1), self::n($x2), self::n(self::HEIGHT - $y2), $dashed ? ' [] 0 d' : ''));
    }

    /** A QR code as vector squares, $size points wide including a 4-module quiet zone. */
    public function qr(QrCode $qr, float $x, float $y, float $size): void
    {
        $m = $size / ($qr->size + 8);
        $this->rect($x, $y, $size, $size, '#ffffff');
        $ops = '0 0 0 rg';
        foreach ($qr->runs() as [$cx, $cy, $w]) {
            $ops .= sprintf(' %s %s %s %s re', self::n($x + ($cx + 4) * $m), self::n(self::HEIGHT - $y - ($cy + 5) * $m), self::n($w * $m), self::n($m));
        }
        $this->out($ops . ' f');
    }

    /** A clickable area that opens a URL. */
    public function link(float $x, float $y, float $w, float $h, string $url): void
    {
        $this->links[count($this->links) - 1][] = [$x, self::HEIGHT - $y - $h, $x + $w, self::HEIGHT - $y, $url];
    }

    // ---------------------------------------------------------------- output

    public function output(): string
    {
        if ($this->pages === []) {
            $this->addPage();
        }
        $objects = [];
        $add = static function (string $body) use (&$objects): int {
            $objects[] = $body;
            return count($objects);
        };
        $catalog = $add('');
        $pagesId = $add('');
        $fontIds = [];
        foreach (['regular' => false, 'bold' => true] as $key => $bold) {
            $fontIds[$key] = $this->fontObjects($add, self::font($bold), $this->used[$key]);
        }
        $resources = '<< /Font << /F1 ' . $fontIds['regular'] . ' 0 R /F2 ' . $fontIds['bold'] . ' 0 R >> >>';
        $kids = [];
        foreach ($this->pages as $i => $content) {
            $stream = $add(self::stream($content));
            $annots = [];
            foreach ($this->links[$i] as [$x1, $y1, $x2, $y2, $url]) {
                $annots[] = $add(sprintf('<< /Type /Annot /Subtype /Link /Rect [%s %s %s %s] /Border [0 0 0] /A << /S /URI /URI %s >> >>',
                    self::n($x1), self::n($y1), self::n($x2), self::n($y2), self::str($url)));
            }
            $kids[] = $add(sprintf('<< /Type /Page /Parent %d 0 R /MediaBox [0 0 %s %s] /Resources %s /Contents %d 0 R%s >>', $pagesId,
                self::n(self::WIDTH), self::n(self::HEIGHT), $resources, $stream,
                $annots !== [] ? ' /Annots [' . implode(' ', array_map(static fn ($a) => $a . ' 0 R', $annots)) . ']' : ''));
        }
        $objects[$catalog - 1] = '<< /Type /Catalog /Pages ' . $pagesId . ' 0 R >>';
        $objects[$pagesId - 1] = '<< /Type /Pages /Kids [' . implode(' ', array_map(static fn ($k) => $k . ' 0 R', $kids)) . '] /Count ' . count($kids) . ' >>';
        $info = $add('<< /Title ' . self::text16($this->title) . ' /Author ' . self::text16($this->author) . ' /Producer (GnozioTickets) /CreationDate (D:'
            . gmdate('YmdHis') . 'Z) >>');

        $pdf = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $i => $body) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $o) {
            $pdf .= sprintf("%010d 00000 n \n", $o);
        }
        return $pdf . 'trailer << /Size ' . (count($objects) + 1) . ' /Root ' . $catalog . ' 0 R /Info ' . $info . " 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    /** @param callable(string):int $add @param array<int,int> $used */
    private function fontObjects(callable $add, TrueTypeFont $font, array $used): int
    {
        $file = $add(self::stream($font->data, ['/Length1 ' . strlen($font->data)]));
        $tag = substr(strtoupper(md5($font->name)), 0, 6);
        $tag = strtr($tag, '0123456789', 'GHIJKLMNOP');
        $name = $tag . '+' . $font->name;
        $descriptor = $add(sprintf('<< /Type /FontDescriptor /FontName /%s /Flags 32 /FontBBox [%s] /ItalicAngle 0 /Ascent %d /Descent %d /CapHeight %d /StemV 80 /FontFile2 %d 0 R >>',
            $name, implode(' ', $font->bbox), $font->ascent, $font->descent, $font->capHeight, $file));
        ksort($used);
        $w = '';
        foreach ($used as $gid => $cp) {
            $w .= $gid . ' [' . $font->width($gid) . '] ';
        }
        $cid = $add(sprintf('<< /Type /Font /Subtype /CIDFontType2 /BaseFont /%s /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >> /FontDescriptor %d 0 R /DW 600 /W [%s] /CIDToGIDMap /Identity >>',
            $name, $descriptor, trim($w)));
        $cmap = "/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n"
            . "/CMapName /Adobe-Identity-UCS def\n/CMapType 2 def\n1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n";
        foreach (array_chunk($used, 100, true) as $chunk) {
            $cmap .= count($chunk) . " beginbfchar\n";
            foreach ($chunk as $gid => $cp) {
                $cmap .= sprintf("<%04X> <%s>\n", $gid, strtoupper(bin2hex(mb_convert_encoding(mb_chr($cp, 'UTF-8'), 'UTF-16BE', 'UTF-8'))));
            }
            $cmap .= "endbfchar\n";
        }
        $cmap .= "endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend";
        $toUnicode = $add(self::stream($cmap));
        return $add(sprintf('<< /Type /Font /Subtype /Type0 /BaseFont /%s /Encoding /Identity-H /DescendantFonts [%d 0 R] /ToUnicode %d 0 R >>', $name, $cid, $toUnicode));
    }

    // ---------------------------------------------------------------- helpers

    private function glyphs(string $text, bool $bold): string
    {
        $font = self::font($bold);
        $key = $bold ? 'bold' : 'regular';
        $hex = '';
        foreach (mb_str_split($text) as $ch) {
            $cp = mb_ord($ch);
            $gid = $this->glyphFor($font, $cp);
            $this->used[$key][$gid] ??= $font->glyph($cp) !== 0 ? $cp : 0xFFFD;
            $hex .= sprintf('%04X', $gid);
        }
        return $hex;
    }

    private function glyphFor(TrueTypeFont $font, int $cp): int
    {
        if ($cp === 0x09 || $cp === 0x0A) {
            $cp = 0x20;
        }
        return $font->glyph($cp) ?: ($font->glyph(0xFFFD) ?: $font->glyph(0x3F));
    }

    private function out(string $ops): void
    {
        if ($this->pages === []) {
            $this->addPage();
        }
        $this->pages[count($this->pages) - 1] .= $ops . "\n";
    }

    private function rgb(string $hex, bool $stroke): string
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        $c = array_map(static fn ($p) => self::n(hexdec($p) / 255), str_split(str_pad(substr($hex, 0, 6), 6, '0'), 2));
        return implode(' ', $c) . ($stroke ? ' RG' : ' rg');
    }

    private static function n(float $v): string
    {
        $s = rtrim(rtrim(sprintf('%.3F', $v), '0'), '.');
        return $s === '-0' ? '0' : $s;
    }

    private static function stream(string $data, array $extra = []): string
    {
        $z = gzcompress($data, 6);
        return '<< /Length ' . strlen($z) . ' /Filter /FlateDecode' . ($extra ? ' ' . implode(' ', $extra) : '') . " >>\nstream\n" . $z . "\nendstream";
    }

    /** A PDF literal string (ASCII). */
    private static function str(string $s): string
    {
        return '(' . strtr($s, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => '']) . ')';
    }

    /** A PDF text string in UTF-16BE with BOM, for Unicode metadata. */
    private static function text16(string $s): string
    {
        return '<FEFF' . strtoupper(bin2hex(mb_convert_encoding($s, 'UTF-16BE', 'UTF-8'))) . '>';
    }
}
