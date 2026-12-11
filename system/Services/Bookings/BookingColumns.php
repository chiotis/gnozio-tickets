<?php

declare(strict_types=1);

namespace App\Services\Bookings;

use App\Core\Database;
use App\Services\Forms\FormDefinition;

/**
 * The columns of the bookings table: fixed ones, plus every descriptive form field of the
 * selected event ("f:<id>" for booking answers, "a:<id>" for attendee answers). The choice is
 * saved per user and per event (user_preferences).
 */
final class BookingColumns
{
    /** key => [label key, sort key or null, shown by default] */
    public const FIXED = [
        'created' => ['bookings.col.created', 'created', true],
        'event' => ['bookings.col.event', 'event', true],
        'buyer' => ['bookings.col.buyer', 'booker', true],
        'package' => ['bookings.col.package', 'package', true],
        'room' => ['bookings.col.room', null, true],
        'persons' => ['bookings.col.persons', 'persons', true],
        'total' => ['bookings.col.total', 'total', true],
        'paid' => ['bookings.col.paid', 'paid', true],
        'balance' => ['bookings.col.balance', 'balance', true],
        'status' => ['bookings.col.status', 'status', true],
        'addons' => ['bookings.col.addons', null, true],
        'code' => ['bookings.col.code', null, true],
        'tags' => ['bookings.col.tags', null, true],
        'tier' => ['bookings.tier', null, false],
        'mode' => ['bookings.payment_mode', null, false],
        'phone' => ['bookings.buyer_phone', null, false],
    ];

    /** Every column available for an event (or all events): key => label. */
    public static function available(?FormDefinition $form, bool $allEvents): array
    {
        $out = [];
        foreach (self::FIXED as $key => [$label]) {
            if ($key === 'event' && !$allEvents) {
                continue;
            }
            $out[$key] = t($label);
        }
        if ($form !== null) {
            foreach (BookingFields::bookingFields($form) as $id => $f) {
                $out['f:' . $id] = tr($f['label'] ?? $id);
            }
            foreach (BookingFields::attendeeFields($form) as $id => $f) {
                $out['a:' . $id] = tr($f['label'] ?? $id);
            }
        }
        return $out;
    }

    public static function defaults(bool $allEvents): array
    {
        return array_keys(array_filter(self::FIXED, static fn ($c, $k) => $c[2] && ($allEvents || $k !== 'event'), ARRAY_FILTER_USE_BOTH));
    }

    /** The user's chosen columns, in the table's order. */
    public static function chosen(int $userId, ?int $eventId, array $available, bool $allEvents): array
    {
        $row = Database::one('SELECT value_json FROM user_preferences WHERE user_id = ? AND key = ?', [$userId, self::key($eventId)]);
        $chosen = $row !== null ? (json_decode((string) $row['value_json'], true) ?: []) : self::defaults($allEvents);
        return array_values(array_filter(array_keys($available), static fn ($k) => in_array($k, $chosen, true)));
    }

    public static function save(int $userId, ?int $eventId, array $columns): void
    {
        $columns = array_values(array_filter(array_map('strval', $columns), static fn ($c) => preg_match('/^([a-z_]+|[fa]:[a-z0-9_]+)$/', $c) === 1));
        Database::query('INSERT INTO user_preferences (user_id, key, value_json) VALUES (?, ?, ?)
            ON CONFLICT (user_id, key) DO UPDATE SET value_json = excluded.value_json', [$userId, self::key($eventId), json_encode($columns)]);
    }

    public static function reset(int $userId, ?int $eventId): void
    {
        Database::query('DELETE FROM user_preferences WHERE user_id = ? AND key = ?', [$userId, self::key($eventId)]);
    }

    private static function key(?int $eventId): string
    {
        return 'bookings.columns.' . ($eventId ?? 'all');
    }
}
