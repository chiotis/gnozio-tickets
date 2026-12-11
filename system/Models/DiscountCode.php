<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/** Discount and booker codes (admin CRUD). Amount is cents for 'fixed', whole percent for 'percent'. */
final class DiscountCode
{
    public static function all(): array
    {
        return Database::all(
            'SELECT d.*, e.title AS event_title, e.slug AS event_slug, (' . self::USES_SQL . ') AS uses
             FROM discount_codes d LEFT JOIN events_index e ON e.id = d.event_id
             ORDER BY d.active DESC, d.code'
        );
    }

    public static function find(int $id): ?array
    {
        return Database::one('SELECT d.*, (' . self::USES_SQL . ') AS uses FROM discount_codes d WHERE d.id = ?', [$id]);
    }

    /** Bookings that count as a use: paid or confirmed, or still holding their place. */
    private const USES_SQL = "SELECT COUNT(*) FROM booking_codes bc JOIN bookings b ON b.id = bc.booking_id
        WHERE bc.code_id = d.id AND (b.status IN ('confirmed', 'deposit_paid', 'paid')
            OR (b.status = 'pending_payment' AND b.hold_expires_at > strftime('%Y-%m-%dT%H:%M:%SZ', 'now')))";

    /**
     * Codes usable for an event, shaped for PricingEngine::quote(): keyed by upper-case code;
     * an event-specific code wins over an all-events code with the same name.
     */
    public static function forQuote(int $eventId, string $entered): array
    {
        $wanted = array_values(array_filter(array_map('trim', explode(',', mb_strtoupper($entered)))));
        if ($wanted === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($wanted), '?'));
        $rows = Database::all(
            'SELECT d.*, (' . self::USES_SQL . ") AS uses FROM discount_codes d
             WHERE UPPER(d.code) IN ({$marks}) AND (d.event_id IS NULL OR d.event_id = ?)
             ORDER BY d.event_id IS NULL DESC",
            [...$wanted, $eventId]
        );
        $out = [];
        foreach ($rows as $r) {
            $out[mb_strtoupper($r['code'])] = self::shape($r);
        }
        return $out;
    }

    public static function shape(array $r): array
    {
        return [
            'id' => (int) $r['id'],
            'code' => mb_strtoupper((string) $r['code']),
            'booker' => $r['booker'] !== '' ? $r['booker'] : null,
            'type' => $r['type'],
            'amount' => (int) $r['amount'],
            'per' => $r['per'],
            'valid_from' => $r['valid_from'],
            'valid_until' => $r['valid_until'],
            'packages' => json_decode((string) $r['packages_json'], true) ?: [],
            'max_uses' => $r['max_uses'] === null ? null : (int) $r['max_uses'],
            'uses' => (int) ($r['uses'] ?? 0),
            'stackable' => (bool) $r['stackable'],
            'priority' => (int) $r['priority'],
            'active' => (bool) $r['active'],
        ];
    }

    /** Insert or update; returns the id. $data is already validated. */
    public static function save(array $data, ?int $id = null): int
    {
        $cols = ['event_id', 'code', 'booker', 'type', 'amount', 'per', 'valid_from', 'valid_until', 'packages_json', 'max_uses', 'stackable', 'priority', 'active'];
        $values = array_map(static fn ($c) => $data[$c] ?? null, $cols);
        if ($id === null) {
            Database::query('INSERT INTO discount_codes (' . implode(', ', $cols) . ', created_at, updated_at) VALUES ('
                . implode(', ', array_fill(0, count($cols) + 2, '?')) . ')', [...$values, now_utc(), now_utc()]);
            return (int) Database::pdo()->lastInsertId();
        }
        Database::query('UPDATE discount_codes SET ' . implode(', ', array_map(static fn ($c) => "{$c} = ?", $cols)) . ', updated_at = ? WHERE id = ?', [...$values, now_utc(), $id]);
        return $id;
    }

    public static function delete(int $id): void
    {
        Database::query('DELETE FROM discount_codes WHERE id = ?', [$id]);
    }

    public static function exists(string $code, ?int $eventId, ?int $exceptId = null): bool
    {
        return Database::one('SELECT id FROM discount_codes WHERE code = ? AND event_id IS ? AND id != ?',
            [$code, $eventId, $exceptId ?? 0]) !== null;
    }

    public static function everUsed(int $id): bool
    {
        return Database::one('SELECT 1 FROM booking_codes WHERE code_id = ? LIMIT 1', [$id]) !== null;
    }
}
