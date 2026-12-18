<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use App\Core\Auth;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Page;
use App\Models\User;
use App\Models\UserToken;
use App\Services\Auth\GoogleOAuth;
use App\Services\Auth\PasswordPolicy;
use App\Services\Mail\Mailer;

/** Sign-in, sign-up, email verification, password reset and Google Sign-In (docs/AUTH.md). */
final class AuthController
{
    private const RESETS_PER_HOUR = 3;

    public function showLogin(Request $request): Response
    {
        $next = self::safeNext($request->string('next'));
        return Response::view('auth/login', [
            'pageTitle' => t('auth.login'),
            'next' => $next,
            'event' => self::eventFromNext($next),
            'google' => GoogleOAuth::fromSettings() !== null,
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
            return Response::redirect('/login' . self::nextQuery($next));
        }

        $user = Auth::user();
        AuditLog::record((int) $user['id'], 'user', (string) $user['id'], 'login', [], $request->ip());
        $response = Response::redirect(self::home($user, $next));
        if (!empty($request->post['remember'])) {
            $response->withCookie(Auth::REMEMBER_COOKIE, Auth::issueRememberToken((int) $user['id']), time() + Auth::REMEMBER_DAYS * 86400);
        }
        return $response;
    }

    public function logout(Request $request): Response
    {
        Auth::logout();
        flash('info', t('auth.logged_out'));
        return Response::redirect('/login')->withCookie(Auth::REMEMBER_COOKIE, '');
    }

    // ------------------------------------------------------------------ sign-up

    public function showRegister(Request $request, array $errors = []): Response
    {
        $next = self::safeNext($request->string('next'));
        return Response::view('auth/register', [
            'pageTitle' => t('auth.register'),
            'next' => $next,
            'event' => self::eventFromNext($next),
            'google' => GoogleOAuth::fromSettings() !== null,
            'errors' => $errors,
        ], 'auth', $errors ? 422 : 200);
    }

    public function register(Request $request): Response
    {
        $name = $request->string('name');
        $email = mb_strtolower($request->string('email'));
        $password = (string) ($request->post['password'] ?? '');
        $next = self::safeNext($request->string('next'));

        $errors = [];
        if ($name === '') {
            $errors['name'] = 'validation.required';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'validation.email';
        } elseif (User::findByEmail($email) !== null) {
            $errors['email'] = 'auth.email_taken';
        }
        if (($problem = PasswordPolicy::check($password, $email)) !== null) {
            $errors['password'] = $problem;
        }
        if (empty($request->post['terms']) && (Page::published('terms') || Page::published('privacy'))) {
            $errors['terms'] = 'auth.terms_required';
        }
        // At most 10 new accounts an hour from one address (sign-up spam, email bombing).
        if (!$errors && Auth::ipThrottled($request->ip(), '#register', 10, 60)) {
            $errors['email'] = 'auth.throttled';
        }
        if ($errors) {
            $_SESSION['_old'] = ['name' => $name, 'email' => $email];
            return $this->showRegister($request, $errors);
        }

        $id = User::createBuyer($name, $email, $password, \App\Core\Lang::locale());
        Auth::hit($request->ip(), '#register');
        AuditLog::record($id, 'user', (string) $id, 'register', [], $request->ip());
        self::sendVerification(User::find($id));
        Auth::login(User::find($id));
        flash('success', t('auth.registered'));
        return Response::redirect($next ?: '/account');
    }

    public static function sendVerification(array $user): bool
    {
        $token = UserToken::create((int) $user['id'], 'verify', UserToken::VERIFY_TTL);
        return Mailer::send($user['email'], 'account_verify', [
            'name' => $user['name'],
            'link' => absolute_url('/verify-email/' . $token),
        ], $user['locale']);
    }

    public function verifyEmail(Request $request, string $token): Response
    {
        $row = UserToken::findValid('verify', $token);
        if ($row === null || !UserToken::markUsed((int) $row['id'])) {
            flash('error', t('auth.link_invalid'));
            return Response::redirect(Auth::check() ? '/account' : '/login');
        }
        User::markVerified((int) $row['user_id']);
        AuditLog::record((int) $row['user_id'], 'user', (string) $row['user_id'], 'verify_email', [], $request->ip());
        flash('success', t('auth.verified'));
        return Response::redirect(Auth::check() ? '/account' : '/login');
    }

    public function resendVerification(Request $request): Response
    {
        $user = Auth::user();
        if ($user['email_verified_at'] !== null) {
            return Response::redirect('/account');
        }
        $since = gmdate('Y-m-d\TH:i:s\Z', time() - 3600);
        if (UserToken::countSince((int) $user['id'], 'verify', $since) >= self::RESETS_PER_HOUR) {
            flash('error', t('auth.too_many_emails'));
        } elseif (self::sendVerification($user)) {
            flash('success', t('auth.verification_sent', ['email' => $user['email']]));
        } else {
            flash('error', t('auth.email_failed'));
        }
        return Response::redirect('/account');
    }

    // ------------------------------------------------------------------ password reset

    public function showForgot(Request $request): Response
    {
        return Response::view('auth/forgot', ['pageTitle' => t('auth.forgot_title')], 'auth');
    }

    public function forgot(Request $request): Response
    {
        $email = $request->string('email');
        $user = filter_var($email, FILTER_VALIDATE_EMAIL) ? User::findByEmail($email) : null;
        // Per address as well as per account: one visitor cannot make us mail many people.
        $ipOk = !Auth::ipThrottled($request->ip(), '#forgot', 20, 60);
        if ($ipOk) {
            Auth::hit($request->ip(), '#forgot');
        }
        if ($ipOk && $user !== null && $user['status'] === 'active') {
            $since = gmdate('Y-m-d\TH:i:s\Z', time() - 3600);
            // Count used and unused reset tokens of the last hour, so the limit cannot be bypassed.
            if (UserToken::countSince((int) $user['id'], 'reset', $since) < self::RESETS_PER_HOUR) {
                $token = UserToken::create((int) $user['id'], 'reset', UserToken::RESET_TTL);
                Mailer::send($user['email'], 'password_reset', [
                    'name' => $user['name'],
                    'link' => absolute_url('/reset-password/' . $token),
                ], $user['locale']);
            }
        }
        // Same answer whether or not the address has an account.
        flash('success', t('auth.reset_sent'));
        return Response::redirect('/login');
    }

    public function showReset(Request $request, string $token, array $errors = []): Response
    {
        if (UserToken::findValid('reset', $token) === null) {
            flash('error', t('auth.link_invalid'));
            return Response::redirect('/forgot-password');
        }
        return Response::view('auth/reset', ['pageTitle' => t('auth.reset_title'), 'token' => $token, 'errors' => $errors], 'auth', $errors ? 422 : 200);
    }

    public function reset(Request $request, string $token): Response
    {
        $row = UserToken::findValid('reset', $token);
        if ($row === null) {
            flash('error', t('auth.link_invalid'));
            return Response::redirect('/forgot-password');
        }
        $user = User::find((int) $row['user_id']);
        $password = (string) ($request->post['password'] ?? '');
        $problem = PasswordPolicy::check($password, (string) $user['email']);
        if ($problem !== null) {
            return $this->showReset($request, $token, ['password' => $problem]);
        }
        if (!UserToken::markUsed((int) $row['id'])) {
            flash('error', t('auth.link_invalid'));
            return Response::redirect('/forgot-password');
        }
        User::setPassword((int) $user['id'], $password);
        // The link proved the email address, and old sessions elsewhere should end.
        User::markVerified((int) $user['id']);
        UserToken::deleteForUser((int) $user['id'], 'reset');
        UserToken::deleteForUser((int) $user['id'], 'remember');
        AuditLog::record((int) $user['id'], 'user', (string) $user['id'], 'password_reset', [], $request->ip());
        Auth::login(User::find((int) $user['id']));
        flash('success', t('auth.reset_done'));
        return Response::redirect(self::home($user, ''));
    }

    // ------------------------------------------------------------------ Google

    public function googleStart(Request $request): Response
    {
        $google = GoogleOAuth::fromSettings();
        if ($google === null) {
            return \App\Core\App::notFound();
        }
        $start = $google->begin();
        $_SESSION['google_oauth'] = [
            'state' => $start['state'],
            'nonce' => $start['nonce'],
            'verifier' => $start['verifier'],
            'next' => self::safeNext($request->string('next')),
            'link' => Auth::check() ? (int) Auth::user()['id'] : null,
            'at' => time(),
        ];
        return Response::redirect($start['url']);
    }

    public function googleCallback(Request $request): Response
    {
        $saved = $_SESSION['google_oauth'] ?? null;
        unset($_SESSION['google_oauth']);
        $google = GoogleOAuth::fromSettings();
        $state = $request->string('state');
        if ($google === null || !is_array($saved) || $state === '' || !hash_equals($saved['state'], $state) || time() - $saved['at'] > 900) {
            flash('error', t('auth.google_failed'));
            return Response::redirect('/login');
        }
        $next = (string) $saved['next'];
        if ($request->string('error') !== '' || $request->string('code') === '') {
            flash('info', t('auth.google_cancelled'));
            return Response::redirect('/login' . self::nextQuery($next));
        }
        try {
            $profile = $google->finish($request->string('code'), $saved['verifier'], $saved['nonce']);
        } catch (\Throwable $e) {
            Logger::error('Google sign-in failed', ['error' => $e->getMessage()]);
            flash('error', t('auth.google_failed'));
            return Response::redirect('/login' . self::nextQuery($next));
        }

        $user = self::userForGoogle($profile, $saved['link']);
        if ($user === null) {
            flash('error', t($profile['email_verified'] ? 'auth.google_taken' : 'auth.google_unverified'));
            return Response::redirect($saved['link'] ? '/account' : '/login' . self::nextQuery($next));
        }
        if ($user['status'] !== 'active') {
            flash('error', t('auth.failed'));
            return Response::redirect('/login');
        }
        Auth::login($user);
        AuditLog::record((int) $user['id'], 'user', (string) $user['id'], 'login_google', [], $request->ip());
        return Response::redirect(self::home($user, $next));
    }

    /**
     * Find or create the account for a Google profile (docs/AUTH.md §2):
     * match on google_sub; else link to the account with the same email (Google verified it);
     * else create a buyer. $linkTo is a signed-in user asking to connect Google.
     */
    public static function userForGoogle(array $profile, ?int $linkTo = null): ?array
    {
        $bySub = User::findByGoogleSub($profile['sub']);
        if ($linkTo !== null) {
            if ($bySub !== null && (int) $bySub['id'] !== $linkTo) {
                return null; // that Google account already belongs to someone else
            }
            User::linkGoogle($linkTo, $profile['sub']);
            return User::find($linkTo);
        }
        if ($bySub !== null) {
            return $bySub;
        }
        if (!$profile['email_verified'] || !filter_var($profile['email'], FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $byEmail = User::findByEmail($profile['email']);
        if ($byEmail !== null) {
            if ($byEmail['google_sub'] !== null) {
                return null; // linked to a different Google account
            }
            User::linkGoogle((int) $byEmail['id'], $profile['sub']);
            return User::find((int) $byEmail['id']);
        }
        $id = User::createBuyer($profile['name'] ?: strstr($profile['email'], '@', true), $profile['email'], null, \App\Core\Lang::locale(), true, $profile['sub']);
        AuditLog::record($id, 'user', (string) $id, 'register_google');
        return User::find($id);
    }

    // ------------------------------------------------------------------ helpers

    /** Only same-site paths are accepted as a return address. */
    public static function safeNext(string $next): string
    {
        if ($next === '' || $next[0] !== '/' || str_starts_with($next, '//') || str_contains($next, '\\')
            || preg_match('/[\x00-\x1f]/', $next)) {
            return '';
        }
        return $next;
    }

    private static function nextQuery(string $next): string
    {
        return $next !== '' ? '?next=' . rawurlencode($next) : '';
    }

    private static function home(array $user, string $next): string
    {
        if ($next !== '') {
            return $next;
        }
        return Auth::isStaff($user) ? '/admin' : '/';
    }

    /** When the buyer is signing in to book, the page shows which event (AUTH.md §3). */
    public static function eventFromNext(string $next): ?array
    {
        if (!preg_match('#^/e/([a-z0-9-]+)/book$#', $next, $m)) {
            return null;
        }
        $event = Event::find($m[1]);
        return $event !== null && $event['status'] === 'published' ? $event : null;
    }
}
