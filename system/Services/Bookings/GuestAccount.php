<?php

declare(strict_types=1);

namespace App\Services\Bookings;

use App\Core\Lang;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Forms\FormDefinition;

/**
 * Guest bookings (ADR 0015): the booking still belongs to an account, so staff can link every
 * booking of a person. The account comes from the first attendee's email, is created silently
 * (no password, no email) and the guest is never signed in by it: typing someone's email
 * must not open their account. The owner can take it over later with "Forgot password".
 */
final class GuestAccount
{
    /** Whether guests may book on this form: it must not require login and must ask an email per attendee. */
    public static function allowed(FormDefinition $form): bool
    {
        return $form->setting('require_login') !== true && self::emailField($form) !== null;
    }

    /** The account for the first attendee of validated answers: the existing one, or a new silent one. */
    public static function resolve(FormDefinition $form, array $clean, string $ip): ?int
    {
        $block = $form->blockOfType('attendees');
        $emailId = self::emailField($form);
        $card = $block !== null ? ((array) ($clean[$block['id']] ?? []))[0] ?? [] : [];
        $email = mb_strtolower(trim((string) ($card[$emailId] ?? '')));
        if ($emailId === null || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $existing = User::findByEmail($email);
        if ($existing !== null) {
            return (int) $existing['id'];
        }
        $name = '';
        $phone = '';
        foreach ((array) $block['fields'] as $f) {
            if ($f['type'] === 'text' && in_array($f['id'], ['full_name', 'name'], true)) {
                $name = trim((string) ($card[$f['id']] ?? ''));
            } elseif ($f['type'] === 'phone' && $phone === '') {
                $phone = trim((string) ($card[$f['id']] ?? ''));
            }
        }
        $id = User::createBuyer($name, $email, null, Lang::locale());
        if ($phone !== '') {
            User::updateProfile($id, $name ?: $email, $phone, Lang::locale());
        }
        AuditLog::record(null, 'user', (string) $id, 'auto_account', ['source' => 'guest_booking'], $ip);
        return $id;
    }

    /** The id of the first email field of the attendee cards. */
    public static function emailField(FormDefinition $form): ?string
    {
        $block = $form->blockOfType('attendees');
        foreach ((array) ($block['fields'] ?? []) as $f) {
            if (($f['type'] ?? '') === 'email') {
                return (string) $f['id'];
            }
        }
        return null;
    }
}
