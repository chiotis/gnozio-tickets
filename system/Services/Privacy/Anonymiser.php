<?php

declare(strict_types=1);

namespace App\Services\Privacy;

use App\Core\Database;
use App\Models\AuditLog;
use App\Services\Bookings\BookingFields;
use App\Services\Bookings\BookingSearch;

/**
 * Erases personal data (GDPR art. 17) while keeping what the vendor's accounts need: booking
 * references, packages, amounts, payments and add-on choices. Used for a buyer's own request
 * (My account → Delete), for a request that reaches the vendor (Settings → Privacy) and by the
 * retention rule (Retention). Irreversible on purpose.
 */
final class Anonymiser
{
    /** Answer types that hold choices, not personal data, and are kept for the vendor's lists. */
    public const KEEP_TYPES = ['select', 'radio', 'checkbox', 'checkboxes', 'number', 'quantity', 'addon', 'terms'];

    /** Erase the people of one booking. Returns false when it was already anonymised. */
    public static function booking(int $bookingId): bool
    {
        $b = Database::one('SELECT * FROM bookings WHERE id = ?', [$bookingId]);
        if ($b === null || $b['anonymised_at'] !== null) {
            return false;
        }
        $form = BookingFields::form($b);
        $keep = static function (string $json, string $scope) use ($form): string {
            $answers = json_decode($json, true) ?: [];
            $out = [];
            foreach ($answers as $id => $value) {
                $field = $form?->field($scope === 'attendee' ? 'self.' . $id : (string) $id);
                if ($field !== null && in_array($field['type'] ?? '', self::KEEP_TYPES, true)
                    && !SensitiveFields::isSensitive($field) && !SensitiveFields::isSealed($value)) {
                    $out[$id] = $value;
                }
            }
            return json_encode($out ?: new \stdClass(), JSON_UNESCAPED_UNICODE);
        };
        $now = now_utc();
        Database::immediate(static function () use ($b, $keep, $now): void {
            foreach (Database::all('SELECT id, answers_json FROM attendees WHERE booking_id = ?', [$b['id']]) as $a) {
                Database::query('UPDATE attendees SET name = NULL, email = NULL, phone = NULL, birth_date = NULL, id_doc_number = NULL, answers_json = ? WHERE id = ?',
                    [$keep((string) $a['answers_json'], 'attendee'), $a['id']]);
            }
            Database::query('UPDATE bookings SET answers_json = ?, anonymised_at = ?, updated_at = ? WHERE id = ?',
                [$keep((string) $b['answers_json'], 'booking'), $now, $now, $b['id']]);
            Database::query('DELETE FROM booking_notes WHERE booking_id = ?', [$b['id']]);
            Database::query('UPDATE tickets SET holder_name = NULL WHERE booking_id = ?', [$b['id']]);
            Database::query("UPDATE email_log SET \"to\" = '', html = NULL WHERE booking_id = ?", [$b['id']]);
            Database::query('UPDATE payments SET raw_json = NULL, note = NULL WHERE booking_id = ?', [$b['id']]);
            // Edits of attendee details kept the old values in the audit trail.
            Database::query("UPDATE audit_log SET diff_json = NULL WHERE entity = 'booking' AND entity_id = ? AND action IN ('attendee_updated', 'answers_updated', 'email_sent')",
                [$b['ref']]);
            BookingSearch::refresh((int) $b['id']);
        });
        return true;
    }

    /**
     * Erase an account: its personal data, sign-in methods, drafts and preferences, and the
     * people of every booking it made. The row stays (bookings point at it) as "deleted".
     * @return int bookings anonymised
     */
    public static function user(int $userId, ?int $byUserId, string $reason, ?string $ip = null): int
    {
        $user = Database::one('SELECT * FROM users WHERE id = ?', [$userId]);
        if ($user === null || $user['role'] !== 'buyer') {
            return 0; // staff accounts are removed by an admin, not erased
        }
        $count = 0;
        foreach (Database::all('SELECT id FROM bookings WHERE user_id = ?', [$userId]) as $row) {
            $count += self::booking((int) $row['id']) ? 1 : 0;
        }
        $now = now_utc();
        Database::immediate(static function () use ($user, $now): void {
            Database::query("UPDATE users SET name = ?, email = ?, phone = NULL, password_hash = NULL, google_sub = NULL, email_verified_at = NULL,
                status = 'disabled', deleted_at = ? WHERE id = ?", ['—', 'deleted-' . $user['id'] . '@deleted.invalid', $now, $user['id']]);
            foreach (['user_tokens', 'booking_drafts', 'user_preferences', 'saved_views'] as $table) {
                Database::query("DELETE FROM {$table} WHERE user_id = ?", [$user['id']]);
            }
            Database::query('DELETE FROM login_attempts WHERE email = ?', [$user['email']]);
            Database::query("UPDATE email_log SET \"to\" = '', html = NULL WHERE \"to\" = ?", [$user['email']]);
            Database::query("UPDATE audit_log SET diff_json = NULL WHERE entity = 'user' AND entity_id = ?", [(string) $user['id']]);
        });
        foreach (Database::all('SELECT id FROM bookings WHERE user_id = ?', [$userId]) as $row) {
            BookingSearch::refresh((int) $row['id']);
        }
        AuditLog::record($byUserId, 'user', (string) $userId, 'erased', ['reason' => $reason, 'bookings' => $count], $ip);
        return $count;
    }

    /**
     * Erase the attendee cards with this email in other people's bookings (a guest who asks
     * directly). Only those people are erased; the rest of each booking stays.
     * @return int attendee cards erased
     */
    public static function attendeesByEmail(string $email): int
    {
        $rows = Database::all('SELECT a.id, a.booking_id, a.answers_json, b.event_id, b.form_hash FROM attendees a JOIN bookings b ON b.id = a.booking_id
            WHERE a.email = ? COLLATE NOCASE', [$email]);
        foreach ($rows as $a) {
            $form = BookingFields::form($a);
            $answers = json_decode((string) $a['answers_json'], true) ?: [];
            $kept = [];
            foreach ($answers as $id => $value) {
                $field = $form?->field('self.' . $id);
                if ($field !== null && in_array($field['type'] ?? '', self::KEEP_TYPES, true) && !SensitiveFields::isSensitive($field)) {
                    $kept[$id] = $value;
                }
            }
            Database::query('UPDATE attendees SET name = NULL, email = NULL, phone = NULL, birth_date = NULL, id_doc_number = NULL, answers_json = ? WHERE id = ?',
                [json_encode($kept ?: new \stdClass(), JSON_UNESCAPED_UNICODE), $a['id']]);
            Database::query('UPDATE tickets SET holder_name = NULL WHERE attendee_id = ?', [$a['id']]);
            // The stored copies of that booking's emails name this person.
            Database::query('UPDATE email_log SET html = NULL WHERE booking_id = ?', [$a['booking_id']]);
            BookingSearch::refresh((int) $a['booking_id']);
        }
        Database::query('UPDATE email_log SET html = NULL WHERE "to" = ? COLLATE NOCASE', [$email]);
        return count($rows);
    }

    /**
     * Bookings that stop a buyer from deleting their own account: still to happen and not
     * cancelled or expired. The vendor needs those details to run the event.
     */
    public static function activeBookings(int $userId): int
    {
        $row = Database::one("SELECT COUNT(*) AS n FROM bookings b LEFT JOIN events_index e ON e.id = b.event_id
            WHERE b.user_id = ? AND b.status IN ('pending_payment', 'confirmed', 'deposit_paid', 'paid', 'conflict')
              AND (e.id IS NULL OR COALESCE(e.ends_at, e.starts_at) IS NULL OR COALESCE(e.ends_at, e.starts_at) > ?)", [$userId, now_utc()]);
        return (int) ($row['n'] ?? 0);
    }
}
