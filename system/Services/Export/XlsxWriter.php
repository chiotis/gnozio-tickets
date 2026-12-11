<?php

declare(strict_types=1);

namespace App\Services\Export;

use ZipArchive;

/**
 * The smallest XLSX writer that Excel, LibreOffice and Numbers open without complaint:
 * inline strings, numbers, money (from integer cents) and a bold, frozen header row with an
 * autofilter. Needs only the zip extension. No formulas are ever written.
 *
 *   $x = new XlsxWriter();
 *   $x->sheet('Attendees', ['Ref', 'Name', 'Total'], $rows, ['string', 'string', 'money']);
 *   $x->save($path);
 */
final class XlsxWriter
{
    private const STYLE = ['string' => 0, 'header' => 1, 'money' => 2, 'int' => 3];

    /** @var list<array{name:string, xml:string}> */
    private array $sheets = [];

    /**
     * @param list<string> $header
     * @param iterable<list<scalar|null>> $rows
     * @param list<string> $types per column: string | int | money (value in cents)
     */
    public function sheet(string $name, array $header, iterable $rows, array $types = []): self
    {
        $widths = array_map(static fn ($h) => min(60, max(8, mb_strlen((string) $h) + 2)), $header);
        $xmlRows = [$this->row(1, $header, array_fill(0, count($header), 'header'))];
        $r = 1;
        foreach ($rows as $row) {
            $r++;
            $row = array_values($row);
            foreach ($row as $i => $v) {
                if (isset($widths[$i]) && ($types[$i] ?? 'string') === 'string') {
                    $widths[$i] = min(60, max($widths[$i], mb_strlen((string) $v) + 2));
                }
            }
            $xmlRows[] = $this->row($r, $row, $types);
        }
        $cols = '';
        foreach ($widths as $i => $w) {
            $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $w . '" customWidth="1"/>';
        }
        $last = self::column(max(1, count($header))) . max(1, $r);
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . ($cols !== '' ? '<cols>' . $cols . '</cols>' : '')
            . '<sheetData>' . implode('', $xmlRows) . '</sheetData>'
            . ($header !== [] ? '<autoFilter ref="A1:' . $last . '"/>' : '')
            . '</worksheet>';
        $this->sheets[] = ['name' => self::sheetName($name, count($this->sheets) + 1), 'xml' => $xml];
        return $this;
    }

    public function save(string $path): void
    {
        if ($this->sheets === []) {
            $this->sheet('Sheet1', [], []);
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Cannot write ' . $path);
        }
        $overrides = '';
        $sheetsXml = '';
        $rels = '';
        foreach ($this->sheets as $i => $s) {
            $n = $i + 1;
            $zip->addFromString("xl/worksheets/sheet{$n}.xml", $s['xml']);
            $overrides .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $sheetsXml .= '<sheet name="' . self::esc($s['name']) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
            $rels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
        }
        $stylesId = count($this->sheets) + 1;
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . $overrides . '</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $sheetsXml . '</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels
            . '<Relationship Id="rId' . $stylesId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.00"/></numFmts>'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="1" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'
            . '</styleSheet>');
        $zip->close();
    }

    /** The whole file as a string (for small exports and tests). */
    public function toString(): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        try {
            $this->save($tmp);
            return (string) file_get_contents($tmp);
        } finally {
            @unlink($tmp);
        }
    }

    private function row(int $r, array $values, array $types): string
    {
        $cells = '';
        foreach (array_values($values) as $i => $v) {
            if ($v === null || $v === '') {
                continue;
            }
            $ref = self::column($i + 1) . $r;
            $type = $types[$i] ?? 'string';
            if (($type === 'money' || $type === 'int') && is_numeric($v)) {
                $num = $type === 'money' ? round((int) $v / 100, 2) : (int) $v;
                $cells .= '<c r="' . $ref . '" s="' . self::STYLE[$type] . '"><v>' . $num . '</v></c>';
                continue;
            }
            $style = $type === 'header' ? ' s="1"' : '';
            $cells .= '<c r="' . $ref . '" t="inlineStr"' . $style . '><is><t xml:space="preserve">' . self::esc((string) $v) . '</t></is></c>';
        }
        return '<row r="' . $r . '">' . $cells . '</row>';
    }

    /** 1 → A, 27 → AA. */
    public static function column(int $n): string
    {
        $s = '';
        while ($n > 0) {
            $m = ($n - 1) % 26;
            $s = chr(65 + $m) . $s;
            $n = intdiv($n - 1, 26);
        }
        return $s;
    }

    private static function esc(string $s): string
    {
        $s = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $s) ?? '';
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** Excel sheet names: at most 31 characters, none of []:*?/\ */
    private static function sheetName(string $name, int $n): string
    {
        $name = trim(str_replace(['[', ']', ':', '*', '?', '/', '\\'], ' ', $name));
        return mb_substr($name !== '' ? $name : 'Sheet' . $n, 0, 31);
    }
}
