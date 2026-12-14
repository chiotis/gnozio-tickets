<?php

declare(strict_types=1);

namespace App\Services\Bookings;

use App\Core\Crypto;
use App\Services\Privacy\SensitiveFields;
use App\Core\Database;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Services\Forms\FormDefinition;
use App\Services\Mail\BookingMailer;
use App\Services\Payments\PaymentService;
use App\Services\Payments\VivaClient;
use App\Services\Tickets\TicketService;

/**
 * What staff do to a booking (docs/ADMIN_BOOKINGS.md §4). Each change runs in one
 * BEGIN IMMEDIATE transaction, is written to the audit log, and sends its email after the commit.
 * Results are short codes the controller turns into toasts.
 */
final class BookingActions
{
    public const METHODS = ['bank', 'cash', 'other'];

    /** Status changes staff may make by hand, besides cancelling (any live booking). */
    public const RESOLVE = ['conflict' => ['paid', 'deposit_paid']];

    /** Statuses whose outstanding balance staff can mark as paid. */
    public const BALANCE_STATUSES = ['deposit_paid', 'confirmed', 'conflict', 'paid'];

    /** Emails staff can send again from the side panel. */
    public const RESENDABLE = ['confirmed', 'received', 'balance_recorded', 'balance_reminder', 'cancelled'];

    /**
     * Record the exact outstanding balance as paid offline. The normal way balances are closed.
     * @return string ok | nothing_due | not_allowed | not_found
     */
    public static function markBalancePaid(int $bookingId, string $method, string $paidAt, ?string $reference, int $userId, bool $notify = true): string
    {
        $b = Booking::find($bookingId);
        if ($b === null) {
            return 'not_found';
        }
        if (!in_array($b['status'], self::BALANCE_STATUSES, true)) {
            return 'not_allowed';
        }
        $balance = (int) $b['total_cents'] - (int) $b['paid_cents'];
        if ($balance <= 0) {
            return 'nothing_due';
        }
        return self::recordPayment($bookingId, $balance, $method, $paidAt, $reference, null, $userId, $notify, 'balance', $balance);
    }

    /**
     * A payment received outside Viva (bank transfer, cash). On a booking still waiting for
     * its online payment (or expired) it confirms the booking, unless its places are gone.
     * @param int|null $expectBalance for "mark balance paid": refuse if the balance changed meanwhile
     * @return string ok | invalid | not_allowed | nothing_due | not_found
     */
    public static function recordPayment(int $bookingId, int $amountCents, string $method, string $paidAt, ?string $reference, ?string $note,
        int $userId, bool $notify = true, string $kind = 'manual', ?int $expectBalance = null): string
    {
        if ($amountCents <= 0 || !in_array($method, self::METHODS, true)) {
            return 'invalid';
        }
        $outcome = Database::immediate(static function () use ($bookingId, $amountCents, $method, $paidAt, $reference, $note, $userId, $kind, $expectBalance): array {
            $b = Booking::find($bookingId);
            if ($b === null) {
                return ['not_found', null, null, []];
            }
            if (in_array($b['status'], ['cancelled'], true)) {
                return ['not_allowed', $b, null, []];
            }
            if ($expectBalance !== null && (int) $b['total_cents'] - (int) $b['paid_cents'] !== $expectBalance) {
                return ['nothing_due', $b, null, []];
            }
            $now = now_utc();
            Database::query(
                "INSERT INTO payments (booking_id, kind, method, status, amount_cents, currency, reference, note, recorded_by, paid_at, created_at, updated_at)
                 VALUES (?, ?, ?, 'succeeded', ?, ?, ?, ?, ?, ?, ?, ?)",
                [$bookingId, $kind, $method, $amountCents, $b['currency'], $reference ?: null, $note ?: null, $userId, $paidAt, $now, $now]
            );
            $paid = (int) $b['paid_cents'] + $amountCents;
            $total = (int) $b['total_cents'];
            $status = $b['status'];
            $cancel = [];
            if (in_array($status, ['pending_payment', 'expired'], true)) {
                $lost = PaymentService::lostQuotas($b, $now);
                $status = $lost !== [] ? 'conflict' : ($paid >= $total ? 'paid' : 'deposit_paid');
                foreach (Database::all("SELECT id, viva_order_code FROM payments WHERE booking_id = ? AND status = 'pending'", [$bookingId]) as $o) {
                    Database::query("UPDATE payments SET status = 'cancelled', updated_at = ? WHERE id = ?", [$now, $o['id']]);
                    if ($o['viva_order_code']) {
                        $cancel[] = (string) $o['viva_order_code'];
                    }
                }
                Database::query('UPDATE bookings SET confirmed_at = COALESCE(confirmed_at, ?), hold_expires_at = NULL WHERE id = ?', [$now, $bookingId]);
            } elseif (in_array($status, ['deposit_paid', 'confirmed'], true) && $paid >= $total && $total > 0) {
                $status = 'paid';
            }
            Database::query('UPDATE bookings SET paid_cents = ?, status = ?, updated_at = ? WHERE id = ?', [$paid, $status, $now, $bookingId]);
            return ['ok', $b, $status, $cancel];
        });
        [$result, $before, $status, $cancel] = $outcome;
        if ($result !== 'ok') {
            return $result;
        }
        foreach ($cancel as $code) {
            VivaClient::cancelOrder($code);
        }
        TicketService::issueFor($bookingId);
        BookingSearch::refresh($bookingId);
        self::audit($userId, $before, $kind === 'balance' ? 'balance_paid' : 'payment_recorded',
            ['amount_cents' => $amountCents, 'method' => $method, 'reference' => $reference, 'status' => [$before['status'], $status]]);
        if ($notify) {
            if (in_array($before['status'], ['pending_payment', 'expired'], true)) {
                $status === 'conflict' ? BookingMailer::conflict($bookingId, []) : BookingMailer::confirmed($bookingId);
            } elseif ($status === 'paid' && $before['status'] !== 'paid') {
                BookingMailer::balanceRecorded($bookingId);
            }
        }
        return 'ok';
    }

    /**
     * Cancel (status only; the places go back to sale). Any refund is the organiser's, outside
     * the platform. Open Viva orders of the booking are cancelled so they can no longer be paid.
     * @return string ok | already | not_found
     */
    public static function cancel(int $bookingId, int $userId, bool $notify = true): string
    {
        $outcome = Database::immediate(static function () use ($bookingId): array {
            $b = Booking::find($bookingId);
            if ($b === null) {
                return ['not_found', null, []];
            }
            if (in_array($b['status'], ['cancelled', 'expired'], true)) {
                return ['already', $b, []];
            }
            $now = now_utc();
            Database::query("UPDATE bookings SET status = 'cancelled', cancelled_at = ?, hold_expires_at = NULL, updated_at = ? WHERE id = ?", [$now, $now, $bookingId]);
            $codes = [];
            foreach (Database::all("SELECT id, viva_order_code FROM payments WHERE booking_id = ? AND status = 'pending'", [$bookingId]) as $o) {
                Database::query("UPDATE payments SET status = 'cancelled', updated_at = ? WHERE id = ?", [$now, $o['id']]);
                if ($o['viva_order_code']) {
                    $codes[] = (string) $o['viva_order_code'];
                }
            }
            return ['ok', $b, $codes];
        });
        [$result, $b, $codes] = $outcome;
        if ($result !== 'ok') {
            return $result;
        }
        foreach ($codes as $code) {
            VivaClient::cancelOrder($code);
        }
        TicketService::voidForBooking($bookingId);
        self::audit($userId, $b, 'cancelled', ['status' => [$b['status'], 'cancelled']]);
        if ($notify && in_array($b['status'], ['confirmed', 'deposit_paid', 'paid', 'conflict'], true)) {
            BookingMailer::cancelled($bookingId);
        }
        return 'ok';
    }

    /**
     * A status change by hand: cancel, or settle a conflict as paid / deposit paid once staff
     * have found the places. @return string ok | not_allowed | already | not_found
     */
    public static function setStatus(int $bookingId, string $status, int $userId, bool $notify = false): string
    {
        if ($status === 'cancelled') {
            return self::cancel($bookingId, $userId, $notify);
        }
        $b = Booking::find($bookingId);
        if ($b === null) {
            return 'not_found';
        }
        if ($b['status'] === $status) {
            return 'already';
        }
        if (!in_array($status, self::RESOLVE[$b['status']] ?? [], true)) {
            return 'not_allowed';
        }
        $changed = Database::immediate(static fn (): bool => Database::query('UPDATE bookings SET status = ?, updated_at = ? WHERE id = ? AND status = ?',
            [$status, now_utc(), $bookingId, $b['status']])->rowCount() === 1);
        if (!$changed) {
            return 'not_allowed';
        }
        self::audit($userId, $b, 'status_changed', ['status' => [$b['status'], $status]]);
        TicketService::issueFor($bookingId);
        if ($notify) {
            BookingMailer::confirmed($bookingId);
        }
        return 'ok';
    }

    // ---------------------------------------------------------------- tags and notes

    public static function cleanTag(string $tag): string
    {
        return mb_substr(trim(preg_replace('/[\s,]+/u', ' ', $tag) ?? ''), 0, 40);
    }

    /** @return bool true when the tag was added */
    public static function addTag(int $bookingId, string $tag, int $userId): bool
    {
        $tag = self::cleanTag($tag);
        $b = Booking::find($bookingId);
        if ($tag === '' || $b === null) {
            return false;
        }
        $added = Database::query('INSERT OR IGNORE INTO booking_tags (booking_id, tag) VALUES (?, ?)', [$bookingId, $tag])->rowCount() === 1;
        if ($added) {
            self::audit($userId, $b, 'tag_added', ['tag' => $tag]);
        }
        return $added;
    }

    public static function removeTag(int $bookingId, string $tag, int $userId): bool
    {
        $b = Booking::find($bookingId);
        if ($b === null) {
            return false;
        }
        $removed = Database::query('DELETE FROM booking_tags WHERE booking_id = ? AND tag = ?', [$bookingId, self::cleanTag($tag)])->rowCount() > 0;
        if ($removed) {
            self::audit($userId, $b, 'tag_removed', ['tag' => self::cleanTag($tag)]);
        }
        return $removed;
    }

    public static function tags(int $bookingId): array
    {
        return array_column(Database::all('SELECT tag FROM booking_tags WHERE booking_id = ? ORDER BY tag COLLATE NOCASE', [$bookingId]), 'tag');
    }

    /** Every tag in use, most used first (for suggestions and the tag filter). */
    public static function allTags(): array
    {
        return array_column(Database::all('SELECT tag, COUNT(*) AS n FROM booking_tags GROUP BY tag COLLATE NOCASE ORDER BY n DESC, tag LIMIT 100'), 'tag');
    }

    public static function addNote(int $bookingId, string $body, int $userId): bool
    {
        $body = trim(mb_substr($body, 0, 5000));
        $b = Booking::find($bookingId);
        if ($body === '' || $b === null) {
            return false;
        }
        Database::query('INSERT INTO booking_notes (booking_id, user_id, body, created_at) VALUES (?, ?, ?, ?)', [$bookingId, $userId, $body, now_utc()]);
        self::audit($userId, $b, 'note_added', []);
        return true;
    }

    public static function notes(int $bookingId): array
    {
        return Database::all('SELECT n.*, u.name AS author FROM booking_notes n LEFT JOIN users u ON u.id = n.user_id WHERE n.booking_id = ? ORDER BY n.id DESC', [$bookingId]);
    }

    // ---------------------------------------------------------------- inline edits

    /**
     * Edit one attendee's details: the indexed columns, the ID number (only with $sensitive) and
     * the descriptive answers of the card. Prices never change here.
     * @return array{0: string, 1: array} ok | invalid | not_found, and the changed fields (or errors)
     */
    public static function updateAttendee(int $bookingId, int $attendeeId, array $input, int $userId, bool $sensitive): array
    {
        $b = Booking::find($bookingId);
        $a = Database::one('SELECT * FROM attendees WHERE id = ? AND booking_id = ?', [$attendeeId, $bookingId]);
        if ($b === null || $a === null) {
            return ['not_found', []];
        }
        $str = static fn (string $k): ?string => is_string($input[$k] ?? null) ? trim(mb_substr($input[$k], 0, 200)) : null;
        $errors = [];
        $set = [];
        foreach (['name', 'email', 'phone', 'birth_date'] as $col) {
            $v = $str($col);
            if ($v === null || $v === (string) $a[$col]) {
                continue;
            }
            if ($col === 'email' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
                $errors[] = $col;
                continue;
            }
            if ($col === 'birth_date' && $v !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                $errors[] = $col;
                continue;
            }
            $set[$col] = $v === '' ? null : $v;
        }
        if ($sensitive && ($id = $str('id_doc_number')) !== null && $id !== '') {
            $set['id_doc_number'] = Crypto::encrypt($id);
        }
        $answers = json_decode((string) $a['answers_json'], true) ?: [];
        $changedAnswers = [];
        $form = BookingFields::form($b);
        if ($form !== null && is_array($input['answers'] ?? null)) {
            foreach (BookingFields::attendeeFields($form) as $id => $f) {
                if (!in_array($f['type'] ?? '', BookingFields::EDITABLE, true) || SensitiveFields::isSensitive($f) || !array_key_exists($id, $input['answers'])) {
                    continue;
                }
                $v = self::cleanAnswer($f, $input['answers'][$id]);
                if ($v === false) {
                    $errors[] = $id;
                } elseif ($v !== ($answers[$id] ?? null)) {
                    $answers[$id] = $v;
                    $changedAnswers[$id] = $v;
                }
            }
        }
        if ($errors !== []) {
            return ['invalid', $errors];
        }
        if ($changedAnswers !== []) {
            $set['answers_json'] = json_encode($answers, JSON_UNESCAPED_UNICODE);
        }
        if ($set === []) {
            return ['ok', []];
        }
        Database::query('UPDATE attendees SET ' . implode(', ', array_map(static fn ($c) => $c . ' = ?', array_keys($set))) . ' WHERE id = ?',
            [...array_values($set), $attendeeId]);
        Database::query('UPDATE bookings SET updated_at = ? WHERE id = ?', [now_utc(), $bookingId]);
        BookingSearch::refresh($bookingId);
        $diff = array_diff_key($set, ['answers_json' => 1, 'id_doc_number' => 1]) + $changedAnswers;
        if (isset($set['id_doc_number'])) {
            $diff['id_doc_number'] = '(changed)';
        }
        self::audit($userId, $b, 'attendee_updated', ['attendee' => (int) $a['position']] + $diff);
        return ['ok', array_keys($diff)];
    }

    /**
     * Edit the booking's descriptive answers (room-sharing request, bed preference...).
     * @return array{0: string, 1: array} ok | invalid | not_found, and the changed ids (or errors)
     */
    public static function updateAnswers(int $bookingId, array $input, int $userId): array
    {
        $b = Booking::find($bookingId);
        $form = $b !== null ? BookingFields::form($b) : null;
        if ($b === null || $form === null) {
            return ['not_found', []];
        }
        $answers = json_decode((string) $b['answers_json'], true) ?: [];
        $changed = [];
        $errors = [];
        foreach (BookingFields::bookingFields($form) as $id => $f) {
            if (!array_key_exists($id, $input) || SensitiveFields::isSensitive($f) || !$form->isVisible((string) $id, SensitiveFields::open($answers))) {
                continue;
            }
            $v = self::cleanAnswer($f, $input[$id]);
            if ($v === false) {
                $errors[] = $id;
            } elseif ($v !== ($answers[$id] ?? null)) {
                $answers[$id] = $v;
                $changed[$id] = $v;
            }
        }
        if ($errors !== []) {
            return ['invalid', $errors];
        }
        if ($changed !== []) {
            Database::query('UPDATE bookings SET answers_json = ?, updated_at = ? WHERE id = ?', [json_encode($answers, JSON_UNESCAPED_UNICODE), now_utc(), $bookingId]);
            self::audit($userId, $b, 'answers_updated', $changed);
        }
        return ['ok', array_keys($changed)];
    }

    /** A typed answer, or false when it is not allowed for the field. */
    private static function cleanAnswer(array $f, mixed $value): string|false
    {
        if (!is_string($value)) {
            return false;
        }
        $value = trim(mb_substr($value, 0, ($f['type'] ?? '') === 'textarea' ? 2000 : 200));
        if ($value === '') {
            return ($f['required'] ?? false) ? false : '';
        }
        return match ($f['type'] ?? '') {
            'select', 'radio' => array_key_exists($value, FormDefinition::options($f)) ? $value : false,
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) ? $value : false,
            'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : false,
            default => $value,
        };
    }

    // ---------------------------------------------------------------- emails

    /** Send one of the booking emails again. */
    public static function resend(int $bookingId, string $template, int $userId): bool
    {
        $b = Booking::find($bookingId);
        if ($b === null || !in_array($template, self::RESENDABLE, true)) {
            return false;
        }
        $ok = match ($template) {
            'confirmed' => in_array($b['status'], ['confirmed', 'deposit_paid', 'paid'], true) && BookingMailer::confirmed($bookingId),
            'received' => $b['status'] === 'pending_payment' && BookingMailer::received($bookingId),
            'balance_recorded' => $b['status'] === 'paid' && BookingMailer::balanceRecorded($bookingId),
            'balance_reminder' => (int) $b['total_cents'] > (int) $b['paid_cents'] && in_array($b['status'], ['deposit_paid', 'confirmed', 'conflict'], true) && BookingMailer::balanceReminder($bookingId),
            'cancelled' => $b['status'] === 'cancelled' && BookingMailer::cancelled($bookingId),
        };
        self::audit($userId, $b, 'email_sent', ['template' => $template, 'ok' => $ok]);
        return $ok;
    }

    public static function emails(int $bookingId): array
    {
        return Database::all('SELECT id, booking_id, "to", subject, template, status, error, created_at, html IS NOT NULL AS has_html
            FROM email_log WHERE booking_id = ? ORDER BY id DESC', [$bookingId]);
    }

    /** The booking's audit trail, newest first, with the staff member's name. */
    public static function history(string $ref): array
    {
        return Database::all("SELECT a.*, u.name AS author FROM audit_log a LEFT JOIN users u ON u.id = a.user_id
            WHERE a.entity = 'booking' AND a.entity_id = ? ORDER BY a.id DESC LIMIT 200", [$ref]);
    }

    public static function audit(?int $userId, array $booking, string $action, array $diff): void
    {
        AuditLog::record($userId, 'booking', (string) $booking['ref'], $action, $diff, Request::$current?->ip());
    }
}
