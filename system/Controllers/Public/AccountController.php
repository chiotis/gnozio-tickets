<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use App\Core\Auth;
use App\Core\Lang;
use App\Core\Request;
use App\Core\Response;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Auth\GoogleOAuth;
use App\Services\Auth\PasswordPolicy;
use App\Services\Privacy\Anonymiser;
use App\Services\Privacy\DataExport;

/** The buyer's own account: my bookings, profile and password. */
final class AccountController
{
    public function show(Request $request): Response
    {
        $errors = $_SESSION['_errors'] ?? [];
        unset($_SESSION['_errors']);
        return Response::view('account/index', [
            'pageTitle' => t('account.title'),
            'user' => Auth::user(),
            'errors' => $errors,
            'google' => GoogleOAuth::fromSettings() !== null,
            'bookings' => \App\Models\Booking::forUser((int) Auth::user()['id']),
            'activeBookings' => Auth::user()['role'] === 'buyer' ? Anonymiser::activeBookings((int) Auth::user()['id']) : 0,
        ], 'public');
    }

    public function updateProfile(Request $request): Response
    {
        $user = Auth::user();
        $name = $request->string('name');
        $phone = $request->string('phone');
        $locale = $request->string('locale');
        $errors = [];
        if ($name === '') {
            $errors['name'] = 'validation.required';
        }
        if ($phone !== '' && !preg_match('/^\+?[0-9 ()-]{6,20}$/', $phone)) {
            $errors['phone'] = 'validation.phone';
        }
        if (!Lang::isAvailable($locale)) {
            $errors['locale'] = 'validation.required';
        }
        if ($errors) {
            $_SESSION['_errors'] = $errors;
            $_SESSION['_old'] = compact('name', 'phone', 'locale');
            flash('error', t('settings.fix_errors'));
            return Response::redirect('/account');
        }
        User::updateProfile((int) $user['id'], $name, $phone, $locale);
        $_SESSION['locale'] = $locale;
        flash('success', t('account.saved'));
        return Response::redirect('/account');
    }

    public function updatePassword(Request $request): Response
    {
        $user = Auth::user();
        $current = (string) ($request->post['current_password'] ?? '');
        $password = (string) ($request->post['password'] ?? '');
        $errors = [];
        if ($user['password_hash'] !== null && !password_verify($current, $user['password_hash'])) {
            $errors['current_password'] = 'account.wrong_password';
        }
        if (($problem = PasswordPolicy::check($password, (string) $user['email'])) !== null) {
            $errors['password'] = $problem;
        }
        if ($errors) {
            $_SESSION['_errors'] = $errors;
            flash('error', t('settings.fix_errors'));
            return Response::redirect('/account#password');
        }
        User::setPassword((int) $user['id'], $password);
        AuditLog::record((int) $user['id'], 'user', (string) $user['id'], 'password_change', [], $request->ip());
        flash('success', t('account.password_saved'));
        return Response::redirect('/account');
    }

    /** GDPR: everything we keep about me, as a JSON download. */
    public function data(Request $request): Response
    {
        $user = Auth::user();
        AuditLog::record((int) $user['id'], 'user', (string) $user['id'], 'data_exported', [], $request->ip());
        return Response::json(DataExport::build((int) $user['id']))
            ->withHeader('Content-Disposition', 'attachment; filename="my-data-' . gmdate('Ymd') . '.json"')
            ->withHeader('Cache-Control', 'no-store');
    }

    /**
     * GDPR: delete my account. Personal data is erased; amounts and references of past bookings
     * stay for the organiser's accounts. Not possible while a booking is still to happen.
     */
    public function delete(Request $request): Response
    {
        $user = Auth::user();
        $confirmed = $user['password_hash'] !== null
            ? password_verify((string) ($request->post['delete_password'] ?? ''), (string) $user['password_hash'])
            : mb_strtolower($request->string('delete_email')) === mb_strtolower((string) $user['email']);
        if ($user['role'] !== 'buyer') {
            flash('error', t('account.delete_staff'));
            return Response::redirect('/account#delete');
        }
        if (!$confirmed) {
            $_SESSION['_errors'] = [$user['password_hash'] !== null ? 'delete_password' : 'delete_email' => $user['password_hash'] !== null ? 'account.wrong_password' : 'account.delete_email_mismatch'];
            flash('error', t('settings.fix_errors'));
            return Response::redirect('/account#delete');
        }
        if (Anonymiser::activeBookings((int) $user['id']) > 0) {
            flash('error', t('account.delete_blocked'));
            return Response::redirect('/account#delete');
        }
        Anonymiser::user((int) $user['id'], (int) $user['id'], 'self', $request->ip());
        Auth::logout();
        flash('success', t('account.deleted'));
        return Response::redirect('/');
    }
}
