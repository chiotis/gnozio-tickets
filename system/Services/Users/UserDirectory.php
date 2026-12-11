<?php

declare(strict_types=1);

namespace App\Services\Users;

use App\Core\Auth;
use App\Core\Database;

/**
 * Admin → Users (docs/ADMIN_USERS.md): the list of accounts and who may change whom.
 * Admins manage buyers, check-in and staff accounts; only a superadmin manages admins and
 * superadmins. Nobody changes their own role or status, so an installation always keeps the
 * superadmin who is signed in.
 */
final class UserDirectory
{
    public const PER_PAGE = 50;
    public const TYPES = ['all', 'buyers', 'staff'];
    public const STATUSES = ['all', 'active', 'disabled'];

    /**
     * One page of accounts, newest first, with how many bookings each made and how much they paid.
     * @return array{rows: array, total: int}
     */
    public static function search(string $q, string $type = 'all', string $status = 'all', int $page = 1): array
    {
        $where = ['u.deleted_at IS NULL'];
        $params = [];
        $q = trim($q);
        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $where[] = "(u.name LIKE ? ESCAPE '\\' OR u.email LIKE ? ESCAPE '\\' OR u.phone LIKE ? ESCAPE '\\')";
            array_push($params, $like, $like, $like);
        }
        if ($type === 'buyers') {
            $where[] = "u.role = 'buyer'";
        } elseif ($type === 'staff') {
            $where[] = "u.role <> 'buyer'";
        }
        if ($status === 'active' || $status === 'disabled') {
            $where[] = 'u.status = ?';
            $params[] = $status;
        }
        $sql = ' FROM users u WHERE ' . implode(' AND ', $where);
        $total = (int) Database::one('SELECT COUNT(*) AS n' . $sql, $params)['n'];
        $offset = (max(1, $page) - 1) * self::PER_PAGE;
        $rows = Database::all(
            "SELECT u.id, u.name, u.email, u.phone, u.role, u.status, u.created_at, u.last_login_at, u.email_verified_at, u.google_sub IS NOT NULL AS google,
                (SELECT COUNT(*) FROM bookings b WHERE b.user_id = u.id AND b.status <> 'expired') AS bookings,
                (SELECT COALESCE(SUM(b.paid_cents), 0) FROM bookings b WHERE b.user_id = u.id) AS paid_cents"
            . $sql . ' ORDER BY u.id DESC LIMIT ' . self::PER_PAGE . ' OFFSET ' . $offset,
            $params
        );
        return ['rows' => $rows, 'total' => $total];
    }

    /** Roles the actor may give to an account (and so the accounts the actor may change). */
    public static function assignableRoles(array $actor): array
    {
        $roles = ['buyer', 'checkin', 'staff'];
        if ($actor['role'] === 'superadmin') {
            array_push($roles, 'admin', 'superadmin');
        }
        return $roles;
    }

    /** May the actor change this account (role, status, details, send a password link)? */
    public static function canManage(array $actor, array $target): bool
    {
        return Auth::roleAtLeast($actor['role'], 'admin')
            && (int) $actor['id'] !== (int) $target['id']
            && ($target['deleted_at'] ?? null) === null
            && in_array($target['role'], self::assignableRoles($actor), true);
    }

    /** Totals for the header of the list. */
    public static function counts(): array
    {
        $row = Database::one("SELECT SUM(role = 'buyer') AS buyers, SUM(role <> 'buyer') AS staff, SUM(status = 'disabled') AS disabled
            FROM users WHERE deleted_at IS NULL");
        return ['buyers' => (int) $row['buyers'], 'staff' => (int) $row['staff'], 'disabled' => (int) $row['disabled']];
    }
}
