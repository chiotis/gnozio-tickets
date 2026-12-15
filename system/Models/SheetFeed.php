<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * The secret link of an event's Google Sheet mirror (docs/GOOGLE_SHEET.md). Whoever has the
 * link reads every booking of the event, sensitive fields included, so the token is long and
 * random, compared in constant time, and can be rotated or switched off from the admin.
 */
final class SheetFeed
{
    public static function forEvent(int $eventId): ?array
    {
        return Database::one('SELECT * FROM sheet_feeds WHERE event_id = ?', [$eventId]);
    }

    /** The feed and its event's slug for a token, or null. */
    public static function byToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
            return null;
        }
        $row = Database::one('SELECT f.*, e.slug FROM sheet_feeds f JOIN events_index e ON e.id = f.event_id WHERE f.token = ?', [$token]);
        return $row !== null && hash_equals((string) $row['token'], $token) ? $row : null;
    }

    /** Turn the link on, or give it a new token (the old link stops working at once). */
    public static function rotate(int $eventId, ?int $userId): string
    {
        $token = bin2hex(random_bytes(24));
        Database::query(
            'INSERT INTO sheet_feeds (event_id, token, created_at, created_by) VALUES (?, ?, ?, ?)
             ON CONFLICT(event_id) DO UPDATE SET token = excluded.token, created_at = excluded.created_at,
             created_by = excluded.created_by, last_fetch_at = NULL, fetch_count = 0',
            [$eventId, $token, now_utc(), $userId]
        );
        return $token;
    }

    public static function disable(int $eventId): void
    {
        Database::query('DELETE FROM sheet_feeds WHERE event_id = ?', [$eventId]);
    }

    public static function touch(int $eventId): void
    {
        Database::query('UPDATE sheet_feeds SET last_fetch_at = ?, fetch_count = fetch_count + 1 WHERE event_id = ?', [now_utc(), $eventId]);
    }

    public static function url(string $token): string
    {
        return absolute_url('/sheet/' . $token);
    }
}
