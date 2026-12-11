<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\App;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Lang;
use App\Core\Request;
use App\Core\Response;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\UserToken;
use App\Services\Mail\Mailer;
use App\Services\Users\UserDirectory;

/**
 * Admin → Users (docs/ADMIN_USERS.md): every account, buyers and staff, with search and
 * filters; a page per account with its bookings; invite staff, change role and details,
 * disable or enable, send a set-password link. Erasure stays in Settings → Privacy.
 */
final class UsersController
{
    public const INVITE_TTL = 604800; // 7 days

    public function index(Request $request): Response
    {
        $type = in_array($request->string('type'), UserDirectory::TYPES, true) ? $request->string('type') : 'all';
        $status = in_array($request->string('status'), UserDirectory::STATUSES, true) ? $request->string('status') : 'all';
        $page = max(1, (int) $request->string('page', '1'));
        $q = $request->string('q');
        $result = UserDirectory::search($q, $type, $status, $page);
        return Response::view('admin/users/index', [
            'pageTitle' => t('users.title'),
            'active' => 'users',
            'users' => $result['rows'],
            'total' => $result['total'],
            'page' => $page,
            'pages' => max(1, (int) ceil($result['total'] / UserDirectory::PER_PAGE)),
            'filters' => ['q' => $q, 'type' => $type, 'status' => $status],
            'counts' => UserDirectory::counts(),
            'roles' => UserDirectory::assignableRoles(Auth::user()),
        ]);
    }

    public function show(Request $request, string $id): Response
    {
        $user = User::find((int) $id);
        if ($user === null) {
            return App::notFound();
        }
        return Response::view('admin/users/show', [
            'pageTitle' => t('users.title'),
            'active' => 'users',
            'user' => $user,
            'bookings' => Database::all('SELECT b.id, b.ref, b.status, b.total_cents, b.paid_cents, b.created_at, e.title AS event_title
                FROM bookings b LEFT JOIN events_index e ON e.id = b.event_id WHERE b.user_id = ? ORDER BY b.id DESC', [$user['id']]),
            'canManage' => UserDirectory::canManage(Auth::user(), $user),
            'roles' => UserDirectory::assignableRoles(Auth::user()),
            'history' => Database::all("SELECT a.action, a.created_at, u.name AS author FROM audit_log a LEFT JOIN users u ON u.id = a.user_id
                WHERE a.entity = 'user' AND a.entity_id = ? ORDER BY a.id DESC LIMIT 20", [(string) $user['id']]),
        ]);
    }

    /** Invite a staff member (or add a buyer) by email: the account gets a set-password link. */
    public function store(Request $request): Response
    {
        $actor = Auth::user();
        $email = mb_strtolower(trim($request->string('email')));
        $role = $request->string('role');
        $locale = isset(Lang::AVAILABLE[$request->string('locale')]) ? $request->string('locale') : Lang::locale();
        $error = match (true) {
            !filter_var($email, FILTER_VALIDATE_EMAIL) => t('users.error.email'),
            !in_array($role, UserDirectory::assignableRoles($actor), true) => t('users.error.role'),
            User::findByEmail($email) !== null => t('users.error.taken'),
            default => null,
        };
        if ($error !== null) {
            flash('error', $error);
            return Response::redirect('/admin/users');
        }
        $id = User::createInvited($request->string('name'), $email, $role, $locale);
        AuditLog::record((int) $actor['id'], 'user', (string) $id, 'invited', ['role' => $role], $request->ip());
        $sent = self::sendPasswordLink(User::find($id), true);
        flash($sent ? 'success' : 'error', t($sent ? 'users.invited' : 'users.mail_failed', ['email' => $email]));
        return Response::redirect('/admin/users/' . $id);
    }

    public function update(Request $request, string $id): Response
    {
        [$actor, $user] = self::managed($id);
        if ($user === null) {
            return App::notFound();
        }
        $role = $request->string('role', $user['role']);
        $locale = isset(Lang::AVAILABLE[$request->string('locale')]) ? $request->string('locale') : $user['locale'];
        $name = trim($request->string('name'));
        if ($name === '' || !in_array($role, UserDirectory::assignableRoles($actor), true)) {
            flash('error', t($name === '' ? 'users.error.name' : 'users.error.role'));
            return Response::redirect('/admin/users/' . $user['id']);
        }
        User::updateByAdmin((int) $user['id'], $name, $request->string('phone'), $locale, $role);
        $diff = $role !== $user['role'] ? ['role' => [$user['role'], $role]] : [];
        AuditLog::record((int) $actor['id'], 'user', (string) $user['id'], $diff ? 'role_changed' : 'updated', $diff, $request->ip());
        flash('success', t('users.saved'));
        return Response::redirect('/admin/users/' . $user['id']);
    }

    public function status(Request $request, string $id): Response
    {
        [$actor, $user] = self::managed($id);
        if ($user === null) {
            return App::notFound();
        }
        $status = $request->string('status') === 'disabled' ? 'disabled' : 'active';
        User::setStatus((int) $user['id'], $status);
        AuditLog::record((int) $actor['id'], 'user', (string) $user['id'], $status === 'disabled' ? 'disabled' : 'enabled', [], $request->ip());
        flash('success', t($status === 'disabled' ? 'users.disabled_done' : 'users.enabled_done'));
        return Response::redirect('/admin/users/' . $user['id']);
    }

    /** Email a set-password link (an invite for accounts that never had a password). */
    public function sendLink(Request $request, string $id): Response
    {
        [$actor, $user] = self::managed($id);
        if ($user === null) {
            return App::notFound();
        }
        if ($user['status'] !== 'active') {
            flash('error', t('users.error.disabled'));
            return Response::redirect('/admin/users/' . $user['id']);
        }
        $invite = $user['password_hash'] === null && $user['google_sub'] === null;
        $sent = self::sendPasswordLink($user, $invite);
        AuditLog::record((int) $actor['id'], 'user', (string) $user['id'], $invite ? 'invite_resent' : 'reset_link_sent', [], $request->ip());
        flash($sent ? 'success' : 'error', t($sent ? 'users.link_sent' : 'users.mail_failed', ['email' => $user['email']]));
        return Response::redirect('/admin/users/' . $user['id']);
    }

    /** The signed-in admin and the account, or null when the admin may not change it. */
    private static function managed(string $id): array
    {
        $actor = Auth::user();
        $user = User::find((int) $id);
        return [$actor, $user !== null && UserDirectory::canManage($actor, $user) ? $user : null];
    }

    private static function sendPasswordLink(array $user, bool $invite): bool
    {
        $token = UserToken::create((int) $user['id'], 'reset', $invite ? self::INVITE_TTL : UserToken::RESET_TTL);
        $link = absolute_url('/reset-password/' . $token);
        return $invite
            ? Mailer::send($user['email'], 'user_invite', ['name' => $user['name'], 'link' => $link, 'site' => (string) setting('site.name', config('app.name'))], $user['locale'])
            : Mailer::send($user['email'], 'password_reset', ['name' => $user['name'], 'link' => $link], $user['locale']);
    }
}
