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
    public static function create(string $name, string $email, string $password, string $role, string $locale = 'el'): int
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

    public static function setPassword(int $id, string $password): void
    {
        Database::query('UPDATE users SET password_hash = ? WHERE id = ?', [Auth::hashPassword($password), $id]);
    }

    public static function touchLogin(int $id): void
    {
        Database::query('UPDATE users SET last_login_at = ? WHERE id = ?', [now_utc(), $id]);
    }

    public static function countStaff(): int
    {
        $row = Database::one("SELECT COUNT(*) AS n FROM users WHERE role <> 'buyer'");
        return (int) ($row['n'] ?? 0);
    }
}
