<?php

declare(strict_types=1);

namespace App\Services\Export;

/**
 * CSV in UTF-8 with a byte-order mark, so Excel shows Greek correctly. Money columns are
 * written as plain decimals (12.50). Cells that a spreadsheet would run as a formula get a
 * leading apostrophe; phone numbers such as +30 69... stay as they are.
 */
final class CsvWriter
{
    /** @param list<string> $types string | int | money (cents) */
    public static function build(array $header, iterable $rows, array $types = []): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_map([self::class, 'safe'], $header), ',', '"', '');
        foreach ($rows as $row) {
            $cells = [];
            foreach (array_values($row) as $i => $v) {
                $cells[] = ($types[$i] ?? 'string') === 'money' && is_numeric($v) ? number_format((int) $v / 100, 2, '.', '') : self::safe($v);
            }
            fputcsv($out, $cells, ',', '"', '');
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);
        return $csv;
    }

    public static function safe(mixed $v): string
    {
        $s = (string) ($v ?? '');
        if ($s !== '' && (in_array($s[0], ['=', '@', "\t", "\r"], true) || (in_array($s[0], ['+', '-'], true) && !preg_match('/^[+-][\d\s().]+$/', $s)))) {
            return "'" . $s;
        }
        return $s;
    }
}
