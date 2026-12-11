<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Models\AuditLog;

final class AuthController
{
    public function showLogin(Request $request): Response
    {
        return Response::view('auth/login', [
            'pageTitle' => t('auth.login'),
            'next' => self::safeNext($request->string('next')),
        ], 'auth');
    }

    public function login(Request $request): Response
    {
        $email = $request->string('email');
        $password = (string) ($request->post['password'] ?? '');
        $next = self::safeNext($request->string('next'));
        $result = Auth::attempt($email, $password, $request->ip());

        if ($result !== Auth::OK) {
            $_SESSION['_old'] = ['email' => $email];
            flash('error', t($result === Auth::THROTTLED ? 'auth.throttled' : 'auth.failed'));
            return Response::redirect('/login' . ($next ? '?next=' . rawurlencode($next) : ''));
        }

        $user = Auth::user();
        AuditLog::record((int) $user['id'], 'user', (string) $user['id'], 'login', [], $request->ip());
        if ($next !== '') {
            return Response::redirect($next);
        }
        return Response::redirect(Auth::isStaff($user) ? '/admin' : '/');
    }

    public function logout(Request $request): Response
    {
        Auth::logout();
        flash('info', t('auth.logged_out'));
        return Response::redirect('/login');
    }

    /** Only same-site paths are accepted as a return address. */
    public static function safeNext(string $next): string
    {
        if ($next === '' || $next[0] !== '/' || str_starts_with($next, '//') || str_contains($next, '\\')
            || preg_match('/[\x00-\x1f]/', $next)) {
            return '';
        }
        return $next;
    }
}
