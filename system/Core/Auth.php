<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\User;
use App\Models\UserToken;

/**
 * Session-based sign-in shared by buyers and staff (one users table, one login page).
 * Roles, lowest to highest: buyer < checkin < staff < admin < superadmin.
 */
final class Auth
{
    public const ROLES = ['buyer' => 0, 'checkin' => 1, 'staff' => 2, 'admin' => 3, 'superadmin' => 4];

    private static ?array $user = null;
    private static bool $loaded = false;

    public const REMEMBER_COOKIE = 'gt_remember';
    public const REMEMBER_DAYS = 30;

    public const OK = 'ok';
    public const FAILED = 'failed';
    public const THROTTLED = 'throttled';

    /**
     * Failed sign-ins from one address across all emails (credential stuffing), and other
     * per-address limits recorded in login_attempts with a '#…' marker instead of an email.
     */
    public static function ipThrottled(string $ip, string $marker = '', ?int $max = null, int $minutes = 15): bool
    {
        $max ??= (int) Config::get('auth.max_attempts_per_ip', 50);
        $since = gmdate('Y-m-d\TH:i:s\Z', time() - $minutes * 60);
        $row = $marker === ''
            ? Database::one("SELECT COUNT(*) AS n FROM login_attempts WHERE ip = ? AND created_at >= ? AND email NOT LIKE '#%'", [$ip, $since])
            : Database::one('SELECT COUNT(*) AS n FROM login_attempts WHERE ip = ? AND email = ? AND created_at >= ?', [$ip, $marker, $since]);
        return (int) ($row['n'] ?? 0) >= $max;
    }

    /** Count one use of a per-address limit (see ipThrottled). */
    public static function hit(string $ip, string $marker): void
    {
        Database::query('INSERT INTO login_attempts (email, ip, created_at) VALUES (?, ?, ?)', [$marker, $ip, now_utc()]);
    }

    /** Check credentials with login throttling. Returns OK, FAILED or THROTTLED. */
    public static function attempt(string $email, string $password, string $ip): string
    {
        $email = mb_strtolower(trim($email));
        $max = (int) Config::get('auth.max_attempts', 5);
        $window = (int) Config::get('auth.decay_minutes', 15);
        $since = gmdate('Y-m-d\TH:i:s\Z', time() - $window * 60);

        $row = Database::one(
            'SELECT COUNT(*) AS n FROM login_attempts WHERE email = ? AND ip = ? AND created_at >= ?',
            [$email, $ip, $since]
        );
        if ((int) ($row['n'] ?? 0) >= $max || self::ipThrottled($ip)) {
            return self::THROTTLED;
        }

        $user = User::findByEmail($email);
        $hash = $user['password_hash'] ?? null;
        if ($hash === null) {
            // Spend the same time as a real check, so timing does not reveal unknown emails.
            self::hashPassword($password);
        }
        $valid = $hash !== null && password_verify($password, $hash);
        if (!$user || !$hash || !$valid || $user['status'] !== 'active') {
            Database::query('INSERT INTO login_attempts (email, ip, created_at) VALUES (?, ?, ?)', [$email, $ip, now_utc()]);
            return self::FAILED;
        }

        Database::query('DELETE FROM login_attempts WHERE email = ? AND ip = ?', [$email, $ip]);
        if (password_needs_rehash($hash, self::passwordAlgo())) {
            User::setPassword((int) $user['id'], $password);
        }
        self::login($user);
        return self::OK;
    }

    public static function login(array $user): void
    {
        Session::regenerate();
        $_SESSION['user_id'] = (int) $user['id'];
        User::touchLogin((int) $user['id']);
        self::$user = null;
        self::$loaded = false;
    }

    /** Issue a "remember me" token for the signed-in user; the caller sets it as a cookie. */
    public static function issueRememberToken(int $userId): string
    {
        return UserToken::create($userId, 'remember', UserToken::REMEMBER_TTL);
    }

    /**
     * Sign in with a "remember me" token. The token is single use: on success it is replaced
     * and the new raw token is returned for the cookie; on failure null.
     */
    public static function loginWithRememberToken(string $raw): ?string
    {
        $token = UserToken::findValid('remember', $raw);
        if ($token === null || !UserToken::markUsed((int) $token['id'])) {
            return null;
        }
        UserToken::delete((int) $token['id']);
        $user = User::find((int) $token['user_id']);
        if (!$user || $user['status'] !== 'active') {
            return null;
        }
        self::login($user);
        return self::issueRememberToken((int) $user['id']);
    }

    public static function logout(): void
    {
        if (isset($_SESSION['user_id'])) {
            UserToken::deleteForUser((int) $_SESSION['user_id'], 'remember');
        }
        unset($_SESSION['user_id']);
        Session::regenerate();
        self::$user = null;
        self::$loaded = true;
    }

    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            $id = (int) ($_SESSION['user_id'] ?? 0);
            $user = $id > 0 ? User::find($id) : null;
            self::$user = ($user && $user['status'] === 'active') ? $user : null;
        }
        return self::$user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    /** True when the signed-in user has at least the given role. */
    public static function hasRole(string $minRole): bool
    {
        $user = self::user();
        return $user !== null && self::roleAtLeast($user['role'], $minRole);
    }

    public static function roleAtLeast(string $role, string $minRole): bool
    {
        return (self::ROLES[$role] ?? -1) >= (self::ROLES[$minRole] ?? PHP_INT_MAX);
    }

    public static function isStaff(?array $user): bool
    {
        return $user !== null && self::roleAtLeast($user['role'], 'checkin');
    }

    public static function passwordAlgo(): string|int|null
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    }

    public static function hashPassword(string $password): string
    {
        return password_hash($password, self::passwordAlgo());
    }

    /** Reset the per-request cache (tests). */
    public static function reset(): void
    {
        self::$user = null;
        self::$loaded = false;
    }
}
