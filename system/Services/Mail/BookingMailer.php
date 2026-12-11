<?php

declare(strict_types=1);

namespace App\Services\Mail;

use App\Core\Database;
use App\Core\Logger;
use App\Models\Booking;
use App\Models\EventForm;

/**
 * Booking emails (docs/EMAILS.md). Each goes to the account email in the booking's language.
 * Never throws: a mail failure must not undo a payment.
 */
final class BookingMailer
{
    /** booking_confirmed, or deposit_confirmed with the balance instructions and the cancellation notice. */
    public static function confirmed(int $bookingId): bool
    {
        $data = self::data($bookingId);
        if ($data === null) {
            return false;
        }
        $template = $data['booking']['status'] === 'deposit_paid' ? 'deposit_confirmed' : 'booking_confirmed';
        return self::send($data, $template);
    }

    /** "We are waiting for your payment", with a link back to pay. */
    public static function received(int $bookingId): bool
    {
        $data = self::data($bookingId);
        return $data !== null && self::send($data, 'booking_received');
    }

    /** Paid, but a place was taken meanwhile: tell the buyer we will contact them, and tell staff. */
    public static function conflict(int $bookingId, array $lostQuotas): bool
    {
        $data = self::data($bookingId);
        if ($data === null) {
            return false;
        }
        $ok = self::send($data, 'booking_conflict');
        self::toStaff($data + ['problem' => 'conflict', 'detail' => implode(', ', $lostQuotas)]);
        return $ok;
    }

    /** A second Viva order of an already confirmed booking was paid: staff refund it. */
    public static function duplicate(int $bookingId, array $tx): bool
    {
        $data = self::data($bookingId);
        return $data !== null && self::toStaff($data + ['problem' => 'duplicate', 'detail' => 'Viva transaction ' . $tx['id']]);
    }

    private static function send(array $data, string $template): bool
    {
        if ($data['to'] === '') {
            return false;
        }
        try {
            return Mailer::send($data['to'], $template, $data, (string) $data['booking']['locale'], (int) $data['booking']['id']);
        } catch (\Throwable $e) {
            Logger::error('Booking email failed', ['template' => $template, 'error' => $e->getMessage()]);
            return false;
        }
    }

    private static function toStaff(array $data): bool
    {
        $to = (string) setting('site.contact_email', '');
        $recipients = $to !== '' ? [$to] : array_column(Database::all("SELECT email FROM users WHERE role IN ('admin', 'superadmin') AND status = 'active'"), 'email');
        $ok = true;
        foreach ($recipients as $email) {
            try {
                $ok = Mailer::send((string) $email, 'staff_payment_problem', $data, (string) setting('site.locale', 'el'), (int) $data['booking']['id']) && $ok;
            } catch (\Throwable $e) {
                Logger::error('Staff email failed', ['error' => $e->getMessage()]);
                $ok = false;
            }
        }
        return $ok;
    }

    /** Everything a booking template needs. */
    public static function data(int $bookingId): ?array
    {
        $booking = Booking::find($bookingId);
        if ($booking === null) {
            return null;
        }
        $user = Database::one('SELECT name, email FROM users WHERE id = ?', [$booking['user_id']]);
        $event = Booking::event($booking);
        return [
            'booking' => $booking,
            'event' => $event,
            'name' => (string) ($user['name'] ?? ''),
            'to' => (string) ($user['email'] ?? ''),
            'items' => Booking::items($bookingId),
            'attendees' => Booking::attendees($bookingId),
            'notices' => self::notices($booking),
            'link' => absolute_url('/bookings/' . $booking['ref']),
            'calendar' => $event !== null ? absolute_url('/e/' . $event['slug'] . '/calendar.ics') : null,
        ];
    }

    /**
     * Notice blocks (style: notice) the buyer saw when booking, e.g. the deposit cancellation
     * policy, from the form version the booking was made with. Translatable values.
     */
    public static function notices(array $booking): array
    {
        $slug = Booking::eventSlug($booking);
        $form = $slug !== null ? EventForm::version($slug, (string) $booking['form_hash']) : null;
        if ($form === null) {
            return [];
        }
        $answers = json_decode((string) $booking['answers_json'], true) ?: [];
        $out = [];
        foreach ($form->fields() as $id => $f) {
            if ($f['_scope'] === 'top' && ($f['type'] ?? '') === 'info' && ($f['style'] ?? '') === 'notice' && $form->isVisible((string) $id, $answers)) {
                $out[] = $f['text'] ?? '';
            }
        }
        return $out;
    }
}
