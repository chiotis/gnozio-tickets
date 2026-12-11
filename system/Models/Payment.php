<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Services\Bookings\BookingSearch;

/** Attempts to collect money for a booking (docs/PAYMENTS_VIVA.md). */
final class Payment
{
    public static function find(int $id): ?array
    {
        return Database::one('SELECT * FROM payments WHERE id = ?', [$id]);
    }

    public static function findByOrderCode(string $orderCode): ?array
    {
        return $orderCode === '' ? null : Database::one('SELECT * FROM payments WHERE viva_order_code = ?', [$orderCode]);
    }

    public static function forBooking(int $bookingId): array
    {
        return Database::all('SELECT * FROM payments WHERE booking_id = ? ORDER BY id', [$bookingId]);
    }

    /** The booking's Viva payment that can still be paid, if any. */
    public static function open(int $bookingId, ?string $now = null): ?array
    {
        return Database::one(
            "SELECT * FROM payments WHERE booking_id = ? AND method = 'viva' AND status = 'pending' AND expires_at > ? ORDER BY id DESC LIMIT 1",
            [$bookingId, $now ?? now_utc()]
        );
    }

    public static function create(array $booking, string $kind, int $amountCents, string $expiresAt): array
    {
        $now = now_utc();
        Database::query(
            "INSERT INTO payments (booking_id, kind, method, status, amount_cents, currency, expires_at, created_at, updated_at)
             VALUES (?, ?, 'viva', 'pending', ?, ?, ?, ?, ?)",
            [$booking['id'], $kind, $amountCents, $booking['currency'], $expiresAt, $now, $now]
        );
        return self::find((int) Database::pdo()->lastInsertId()) ?? [];
    }

    public static function setStatus(int $id, string $status, array $extra = []): void
    {
        $sets = ['status = ?', 'updated_at = ?'];
        $params = [$status, now_utc()];
        foreach (['viva_order_code', 'viva_transaction_id', 'raw_json', 'paid_at', 'expires_at'] as $col) {
            if (array_key_exists($col, $extra)) {
                $sets[] = $col . ' = ?';
                $params[] = $extra[$col];
            }
        }
        $params[] = $id;
        Database::query('UPDATE payments SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
        if (isset($extra['viva_order_code']) || isset($extra['viva_transaction_id'])) {
            $p = self::find($id);
            if ($p !== null) {
                BookingSearch::refresh((int) $p['booking_id']);
            }
        }
    }
}
