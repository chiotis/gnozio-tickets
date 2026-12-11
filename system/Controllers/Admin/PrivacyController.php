<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Models\AuditLog;
use App\Services\Privacy\Anonymiser;
use App\Services\Privacy\DataExport;

/**
 * Settings → Privacy: answer a person's GDPR request that reached the organiser by email.
 * Find them by email, download what we keep about them, or erase it.
 */
final class PrivacyController
{
    /** What the Privacy tab shows for a searched email. */
    public static function lookup(string $email): array
    {
        $email = trim($email);
        if ($email === '') {
            return ['privacyEmail' => '', 'privacyResult' => null];
        }
        $user = Database::one('SELECT id, name, email, role, created_at, deleted_at FROM users WHERE email = ? COLLATE NOCASE', [$email]);
        $bookings = $user !== null ? (int) Database::one('SELECT COUNT(*) AS n FROM bookings WHERE user_id = ?', [$user['id']])['n'] : 0;
        $attendees = (int) Database::one('SELECT COUNT(*) AS n FROM attendees a JOIN bookings b ON b.id = a.booking_id
            WHERE a.email = ? COLLATE NOCASE' . ($user !== null ? ' AND (b.user_id IS NULL OR b.user_id <> ' . (int) $user['id'] . ')' : ''), [$email])['n'];
        return ['privacyEmail' => $email, 'privacyResult' => [
            'user' => $user,
            'bookings' => $bookings,
            'active' => $user !== null ? Anonymiser::activeBookings((int) $user['id']) : 0,
            'attendees' => $attendees,
        ]];
    }

    public function export(Request $request): Response
    {
        $email = trim($request->string('email'));
        $user = $email !== '' ? Database::one('SELECT id FROM users WHERE email = ? COLLATE NOCASE', [$email]) : null;
        if ($email === '') {
            return Response::redirect('/admin/settings?tab=privacy');
        }
        AuditLog::record((int) Auth::user()['id'], 'privacy', $user !== null ? (string) $user['id'] : null, 'data_exported', [], $request->ip()); // never the email itself
        return Response::json(DataExport::build($user !== null ? (int) $user['id'] : null, $email))
            ->withHeader('Content-Disposition', 'attachment; filename="personal-data-' . gmdate('Ymd') . '.json"')
            ->withHeader('Cache-Control', 'no-store');
    }

    public function erase(Request $request): Response
    {
        $email = trim($request->string('email'));
        $back = '/admin/settings?tab=privacy&email=' . rawurlencode($email);
        if ($email === '' || $request->string('confirm') !== '1') {
            flash('error', t('privacy.confirm_required'));
            return Response::redirect($back);
        }
        $user = Database::one('SELECT id, role FROM users WHERE email = ? COLLATE NOCASE', [$email]);
        if ($user !== null && $user['role'] !== 'buyer') {
            flash('error', t('privacy.staff_account'));
            return Response::redirect($back);
        }
        $adminId = (int) Auth::user()['id'];
        $bookings = $user !== null ? Anonymiser::user((int) $user['id'], $adminId, 'request', $request->ip()) : 0;
        $attendees = Anonymiser::attendeesByEmail($email);
        AuditLog::record($adminId, 'privacy', 'request', 'erased', ['account' => $user !== null, 'bookings' => $bookings, 'attendees' => $attendees], $request->ip());
        flash('success', t('privacy.erased', ['bookings' => $bookings, 'attendees' => $attendees]));
        return Response::redirect('/admin/settings?tab=privacy');
    }
}
