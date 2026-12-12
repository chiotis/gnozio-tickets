<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Auth;
use App\Core\Database;
use InvalidArgumentException;

final class User
{
    public const MIN_PASSWORD_LENGTH = 10;

    public static function find(int $id): ?array
    {
        return Database::one('SELECT * FROM users WHERE id = ?', [$id]);
    }

    public static function findByEmail(string $email): ?array
    {
        return Database::one('SELECT * FROM users WHERE email = ?', [mb_strtolower(trim($email))]);
    }

    /** Create a user with a password. Returns the new id. */
    public static function create(string $name, string $email, string $password, string $role, string $locale = 'en'): int
    {
        $email = mb_strtolower(trim($email));
        if (!isset(Auth::ROLES[$role])) {
            throw new InvalidArgumentException('Unknown role: ' . $role);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Invalid email');
        }
        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            throw new InvalidArgumentException('Password too short');
        }
        Database::query(
            'INSERT INTO users (email, name, password_hash, role, locale, email_verified_at, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$email, trim($name), Auth::hashPassword($password), $role, $locale, now_utc(), 'active', now_utc()]
        );
        return (int) Database::pdo()->lastInsertId();
    }

    public static function findByGoogleSub(string $sub): ?array
    {
        return Database::one('SELECT * FROM users WHERE google_sub = ?', [$sub]);
    }

    /**
     * Create a buyer account. $password may be null for Google-only accounts.
     * $verified marks the email as verified (Google confirmed it).
     */
    public static function createBuyer(string $name, string $email, ?string $password, string $locale, bool $verified = false, ?string $googleSub = null): int
    {
        $email = mb_strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Invalid email');
        }
        if ($password !== null && mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            throw new InvalidArgumentException('Password too short');
        }
        $now = now_utc();
        Database::query(
            'INSERT INTO users (email, name, password_hash, google_sub, role, locale, email_verified_at, status, created_at, terms_accepted_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$email, trim($name) ?: $email, $password !== null ? Auth::hashPassword($password) : null, $googleSub,
             'buyer', $locale, $verified ? $now : null, 'active', $now, $now]
        );
        return (int) Database::pdo()->lastInsertId();
    }

    /**
     * Attach a Google account to an existing user and mark the email verified.
     * If the email was never verified, a password set on the account cannot be trusted
     * (someone else may have signed up with this address), so it is removed.
     */
    public static function linkGoogle(int $id, string $sub): void
    {
        $user = self::find($id);
        if ($user === null) {
            return;
        }
        $dropPassword = $user['email_verified_at'] === null;
        Database::query(
            'UPDATE users SET google_sub = ?, email_verified_at = COALESCE(email_verified_at, ?)'
            . ($dropPassword ? ', password_hash = NULL' : '') . ' WHERE id = ?',
            [$sub, now_utc(), $id]
        );
    }

    public static function markVerified(int $id): void
    {
        Database::query('UPDATE users SET email_verified_at = COALESCE(email_verified_at, ?) WHERE id = ?', [now_utc(), $id]);
    }

    public static function updateProfile(int $id, string $name, string $phone, string $locale): void
    {
        Database::query('UPDATE users SET name = ?, phone = ?, locale = ? WHERE id = ?', [trim($name), trim($phone) ?: null, $locale, $id]);
    }

    public static function setPassword(int $id, string $password): void
    {
        Database::query('UPDATE users SET password_hash = ? WHERE id = ?', [Auth::hashPassword($password), $id]);
    }

    public static function touchLogin(int $id): void
    {
        Database::query('UPDATE users SET last_login_at = ? WHERE id = ?', [now_utc(), $id]);
    }

    /** A staff account without a password yet: the invite email carries a set-password link. */
    public static function createInvited(string $name, string $email, string $role, string $locale): int
    {
        $email = mb_strtolower(trim($email));
        if (!isset(Auth::ROLES[$role])) {
            throw new InvalidArgumentException('Unknown role: ' . $role);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Invalid email');
        }
        Database::query(
            'INSERT INTO users (email, name, role, locale, status, created_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$email, trim($name) ?: $email, $role, $locale, 'active', now_utc()]
        );
        return (int) Database::pdo()->lastInsertId();
    }

    /** What an admin may change on an account (Admin → Users). */
    public static function updateByAdmin(int $id, string $name, string $phone, string $locale, string $role): void
    {
        if (!isset(Auth::ROLES[$role])) {
            throw new InvalidArgumentException('Unknown role: ' . $role);
        }
        Database::query('UPDATE users SET name = ?, phone = ?, locale = ?, role = ? WHERE id = ?', [trim($name), trim($phone) ?: null, $locale, $role, $id]);
    }

    /** Disable or enable an account. A disabled account cannot sign in and its sign-ins end. */
    public static function setStatus(int $id, string $status): void
    {
        if (!in_array($status, ['active', 'disabled'], true)) {
            throw new InvalidArgumentException('Unknown status: ' . $status);
        }
        Database::query('UPDATE users SET status = ? WHERE id = ?', [$status, $id]);
        if ($status === 'disabled') {
            UserToken::deleteForUser($id, 'remember');
        }
    }

    public static function countStaff(): int
    {
        $row = Database::one("SELECT COUNT(*) AS n FROM users WHERE role <> 'buyer'");
        return (int) ($row['n'] ?? 0);
    }
}
