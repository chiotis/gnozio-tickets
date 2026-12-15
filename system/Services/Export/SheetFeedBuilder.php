<?php

declare(strict_types=1);

namespace App\Services\Export;

use App\Services\Bookings\BookingExport;
use App\Services\Bookings\BookingQuery;

/**
 * What an event's Google Sheet link returns: the attendee export (one row per person, booking
 * ref first, every field including the sensitive ones) as JSON that the Apps Script in
 * sheet-sync.gs writes into a tab. Money is a plain number in euros, not cents, so the sheet
 * can sum it. Expired checkouts are left out, as in the bookings table.
 */
final class SheetFeedBuilder
{
    public const VERSION = 1;

    /** @return array<string, mixed> */
    public static function build(string $slug, string $eventTitle): array
    {
        $query = BookingQuery::fromArray(['event' => $slug]);
        $table = BookingExport::build('attendees', $query, true);
        $rows = [];
        foreach ($table['rows'] as $row) {
            $out = [];
            foreach (array_values($row) as $i => $v) {
                $type = $table['types'][$i] ?? 'string';
                if ($type === 'money' && is_numeric($v)) {
                    $out[] = round((int) $v / 100, 2);
                } elseif ($type === 'int' && is_numeric($v)) {
                    $out[] = (int) $v;
                } else {
                    $out[] = $v === null ? '' : (string) $v;
                }
            }
            $rows[] = $out;
        }
        return [
            'version' => self::VERSION,
            'event' => $eventTitle,
            'slug' => $slug,
            'generated_at' => now_utc(),
            'generated_at_local' => format_datetime(now_utc(), 'd/m/Y H:i:s'),
            'header' => $table['header'],
            'types' => $table['types'],
            'rows' => $rows,
        ];
    }

    /** The Apps Script with this event's link filled in. */
    public static function script(string $feedUrl): string
    {
        $code = (string) file_get_contents(__DIR__ . '/sheet-sync.gs');
        return str_replace('__FEED_URL__', $feedUrl, $code);
    }
}
