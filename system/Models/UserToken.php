<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Email verification, password reset and "remember me" tokens.
 * The raw token goes to the user (link or cookie); only its SHA-256 is stored.
 */
final class UserToken
{
    public const VERIFY_TTL = 86400;        // 24 h
    public const RESET_TTL = 3600;          // 1 h
    public const REMEMBER_TTL = 2592000;    // 30 days

    /** Create a token and return the raw value (64 hex chars). */
    public static function create(int $userId, string $type, int $ttlSeconds): string
    {
        $raw = bin2hex(random_bytes(32));
        Database::query(
            'INSERT INTO user_tokens (user_id, type, token_hash, expires_at, created_at) VALUES (?, ?, ?, ?, ?)',
            [$userId, $type, self::hash($raw), gmdate('Y-m-d\TH:i:s\Z', time() + $ttlSeconds), now_utc()]
        );
        return $raw;
    }

    /** The token row if it exists, has this type, is unused and not expired. */
    public static function findValid(string $type, string $raw): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $raw)) {
            return null;
        }
        return Database::one(
            'SELECT * FROM user_tokens WHERE token_hash = ? AND type = ? AND used_at IS NULL AND expires_at > ?',
            [self::hash($raw), $type, now_utc()]
        );
    }

    /** Mark a token used. Returns false if another request used it first. */
    public static function markUsed(int $id): bool
    {
        return Database::query('UPDATE user_tokens SET used_at = ? WHERE id = ? AND used_at IS NULL', [now_utc(), $id])->rowCount() === 1;
    }

    public static function delete(int $id): void
    {
        Database::query('DELETE FROM user_tokens WHERE id = ?', [$id]);
    }

    public static function deleteForUser(int $userId, string $type): void
    {
        Database::query('DELETE FROM user_tokens WHERE user_id = ? AND type = ?', [$userId, $type]);
    }

    /** How many tokens of a type were created for a user since a UTC time (for throttling). */
    public static function countSince(int $userId, string $type, string $since): int
    {
        $row = Database::one('SELECT COUNT(*) AS n FROM user_tokens WHERE user_id = ? AND type = ? AND created_at >= ?', [$userId, $type, $since]);
        return (int) ($row['n'] ?? 0);
    }

    public static function purgeExpired(): void
    {
        Database::query('DELETE FROM user_tokens WHERE expires_at < ?', [gmdate('Y-m-d\TH:i:s\Z', time() - 86400)]);
    }

    private static function hash(string $raw): string
    {
        return hash('sha256', $raw);
    }
}
