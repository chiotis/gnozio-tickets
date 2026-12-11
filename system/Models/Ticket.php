<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/** QR tickets (docs/TICKETS_QR.md). Issued and changed by App\Services\Tickets\TicketService. */
final class Ticket
{
    public static function find(int $id): ?array
    {
        return Database::one('SELECT * FROM tickets WHERE id = ?', [$id]);
    }

    public static function findByCode(string $code): ?array
    {
        return Database::one('SELECT * FROM tickets WHERE code = ?', [strtoupper($code)]);
    }

    /** All tickets of a booking, valid first, then by position. */
    public static function forBooking(int $bookingId, bool $validOnly = false): array
    {
        return Database::all('SELECT * FROM tickets WHERE booking_id = ?' . ($validOnly ? " AND status = 'valid'" : '')
            . " ORDER BY position, status = 'void', id DESC", [$bookingId]);
    }

    /** Valid tickets per type for an event: [type_id => ['label', 'count']]. */
    public static function salesByType(int $eventId): array
    {
        $out = [];
        foreach (Database::all("SELECT type_id, MAX(type_label) AS label, COUNT(*) AS n FROM tickets WHERE event_id = ? AND status = 'valid'
            GROUP BY type_id ORDER BY n DESC", [$eventId]) as $r) {
            $out[(string) $r['type_id']] = ['label' => (string) $r['label'], 'count' => (int) $r['n']];
        }
        return $out;
    }
}
