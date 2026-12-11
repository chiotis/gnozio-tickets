<?php

declare(strict_types=1);

namespace App\Services\Privacy;

use App\Core\Database;
use App\Services\Bookings\BookingFields;

/**
 * Everything the platform keeps about one person (GDPR art. 15 and 20), as JSON: the account,
 * each booking with its people, answers, line items and payments, and the emails sent.
 * Sensitive answers and ID numbers are included decrypted: it is the person's own data.
 */
final class DataExport
{
    /** By account; $email also finds attendee cards in other people's bookings. */
    public static function build(?int $userId, ?string $email = null): array
    {
        $user = $userId !== null ? Database::one('SELECT id, name, email, phone, locale, role, email_verified_at, terms_accepted_at, created_at, last_login_at,
            CASE WHEN google_sub IS NULL THEN 0 ELSE 1 END AS google_linked FROM users WHERE id = ?', [$userId]) : null;
        $email ??= $user['email'] ?? null;
        $out = [
            'exported_at' => now_utc(),
            'site' => (string) setting('site.name', ''),
            'account' => $user,
            'bookings' => [],
            'attendee_in_other_bookings' => [],
            'emails' => [],
        ];
        $bookingIds = [];
        if ($user !== null) {
            foreach (Database::all('SELECT b.*, e.title AS event_title FROM bookings b LEFT JOIN events_index e ON e.id = b.event_id WHERE b.user_id = ? ORDER BY b.id', [$userId]) as $b) {
                $out['bookings'][] = self::booking($b);
                $bookingIds[] = (int) $b['id'];
            }
        }
        if ($email !== null && $email !== '') {
            foreach (Database::all('SELECT a.*, b.ref, b.event_id, b.form_hash, b.answers_json AS booking_answers_json, e.title AS event_title FROM attendees a
                JOIN bookings b ON b.id = a.booking_id LEFT JOIN events_index e ON e.id = b.event_id WHERE a.email = ? COLLATE NOCASE ORDER BY a.id', [$email]) as $a) {
                if (!in_array((int) $a['booking_id'], $bookingIds, true)) {
                    $out['attendee_in_other_bookings'][] = ['booking_ref' => $a['ref'], 'event' => $a['event_title']] + self::attendee(['event_id' => $a['event_id'], 'form_hash' => $a['form_hash']], $a);
                }
            }
            $placeholders = $bookingIds ? ' OR booking_id IN (' . implode(',', $bookingIds) . ')' : '';
            $out['emails'] = Database::all('SELECT "to", subject, template, status, created_at FROM email_log WHERE "to" = ? COLLATE NOCASE' . $placeholders . ' ORDER BY id', [$email]);
        }
        return $out;
    }

    private static function booking(array $b): array
    {
        $answers = [];
        foreach (BookingFields::bookingAnswers($b, true) as $id => $a) {
            $answers[$a['label'] !== '' ? $a['label'] : $id] = $a['value'];
        }
        return [
            'ref' => $b['ref'],
            'event' => $b['event_title'],
            'status' => $b['status'],
            'package' => BookingFields::packageLabel($b),
            'room' => BookingFields::occupancyLabel($b),
            'persons' => (int) $b['persons'],
            'currency' => $b['currency'],
            'total' => (int) $b['total_cents'] / 100,
            'paid' => (int) $b['paid_cents'] / 100,
            'created_at' => $b['created_at'],
            'consent_at' => $b['consent_at'],
            'anonymised_at' => $b['anonymised_at'] ?? null,
            'answers' => $answers,
            'people' => array_map(static fn (array $a) => self::attendee($b, $a),
                Database::all('SELECT * FROM attendees WHERE booking_id = ? ORDER BY position', [$b['id']])),
            'items' => array_map(static fn (array $i) => ['label' => $i['label'], 'quantity' => (int) $i['quantity'], 'total' => (int) $i['total_cents'] / 100],
                Database::all('SELECT label, quantity, total_cents FROM booking_items WHERE booking_id = ? ORDER BY id', [$b['id']])),
            'payments' => array_map(static fn (array $p) => ['kind' => $p['kind'], 'method' => $p['method'], 'status' => $p['status'],
                'amount' => (int) $p['amount_cents'] / 100, 'paid_at' => $p['paid_at'], 'created_at' => $p['created_at']],
                Database::all('SELECT * FROM payments WHERE booking_id = ? ORDER BY id', [$b['id']])),
            'tickets' => array_map(static fn (array $t) => ['ticket' => $t['short_code'], 'type' => $t['type_label'], 'holder' => $t['holder_name'],
                'status' => $t['status'], 'issued_at' => $t['issued_at']],
                Database::all('SELECT * FROM tickets WHERE booking_id = ? ORDER BY position, id', [$b['id']])),
        ];
    }

    private static function attendee(array $b, array $a): array
    {
        $answers = [];
        foreach (BookingFields::attendeeAnswers($b, $a, true) as $id => $o) {
            $answers[$o['label'] !== '' ? $o['label'] : $id] = $o['value'];
        }
        return [
            'name' => $a['name'], 'email' => $a['email'], 'phone' => $a['phone'], 'birth_date' => $a['birth_date'],
            'id_number' => BookingFields::idNumber($a), 'answers' => $answers,
        ];
    }
}
