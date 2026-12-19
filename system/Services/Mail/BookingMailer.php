<?php

declare(strict_types=1);

namespace App\Services\Mail;

use App\Core\Database;
use App\Core\Lang;
use App\Core\Logger;
use App\Models\Booking;
use App\Models\Event;
use App\Models\EventForm;
use App\Models\Ticket;
use App\Services\Tickets\TicketPdf;

/**
 * Booking emails (docs/EMAILS.md). Each goes to the account email in the booking's language.
 * Never throws: a mail failure must not undo a payment.
 */
final class BookingMailer
{
    /**
     * The one confirmation email (booking_confirmed). After a deposit it also carries the
     * balance, the cancellation notice and the balance payment instructions.
     */
    public static function confirmed(int $bookingId): bool
    {
        $data = self::data($bookingId);
        return $data !== null && self::send($data, 'booking_confirmed', self::confirmationPdf($data['booking']));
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

    /**
     * A booking was confirmed (paid, deposit paid, or nothing to pay): tell the addresses the
     * event lists under "Booking notification emails". None listed: nothing is sent.
     */
    public static function staffNewBooking(int $bookingId): bool
    {
        $data = self::data($bookingId);
        if ($data === null) {
            return false;
        }
        $ok = true;
        foreach (Event::notifyEmails($data['event']) as $email) {
            try {
                $ok = Mailer::send($email, 'staff_new_booking', ['tickets' => []] + $data, (string) setting('site.locale', 'en'), $bookingId) && $ok;
            } catch (\Throwable $e) {
                Logger::error('Staff email failed', ['error' => $e->getMessage()]);
                $ok = false;
            }
        }
        return $ok;
    }

    /** A second Viva order of an already confirmed booking was paid: staff refund it. */
    public static function duplicate(int $bookingId, array $tx): bool
    {
        $data = self::data($bookingId);
        return $data !== null && self::toStaff($data + ['problem' => 'duplicate', 'detail' => 'Viva transaction ' . $tx['id']]);
    }

    /** Staff marked the balance paid: a receipt, "you are fully paid". */
    public static function balanceRecorded(int $bookingId): bool
    {
        $data = self::data($bookingId);
        return $data !== null && self::send($data, 'balance_recorded');
    }

    /** The outstanding balance and the event's instructions for paying it. */
    public static function balanceReminder(int $bookingId): bool
    {
        $data = self::data($bookingId);
        return $data !== null && self::send($data, 'balance_reminder');
    }

    /** Staff reissued a ticket: the new links and the PDF. */
    public static function ticketsChanged(int $bookingId): bool
    {
        $data = self::data($bookingId);
        return $data !== null && self::send($data, 'tickets_changed', self::confirmationPdf($data['booking']));
    }

    /** Staff cancelled the booking. */
    public static function cancelled(int $bookingId): bool
    {
        $data = self::data($bookingId);
        return $data !== null && self::send($data, 'booking_cancelled');
    }

    /** A free-text email from the admin, with merge fields such as {{buyer.name}}. */
    public static function custom(int $bookingId, string $subject, string $body): bool
    {
        $data = self::data($bookingId);
        if ($data === null) {
            return false;
        }
        $previous = Lang::locale();
        Lang::setLocale((string) $data['booking']['locale']);
        try {
            $fields = self::mergeFields($data);
        } finally {
            Lang::setLocale($previous);
        }
        return self::send($data + ['custom_subject' => strtr($subject, $fields), 'custom_body' => strtr($body, $fields)], 'custom');
    }

    /** The merge fields of a booking, as "{{name}}" => value, in the current language. */
    public static function mergeFields(array $data): array
    {
        $b = $data['booking'];
        $cur = (string) $b['currency'];
        $event = $data['event'];
        return [
            '{{buyer.name}}' => $data['name'],
            '{{buyer.email}}' => $data['to'],
            '{{booking.ref}}' => (string) $b['ref'],
            '{{booking.total}}' => money((int) $b['total_cents'], $cur),
            '{{booking.paid}}' => money((int) $b['paid_cents'], $cur),
            '{{booking.balance}}' => money(max(0, (int) $b['total_cents'] - (int) $b['paid_cents']), $cur),
            '{{booking.link}}' => $data['link'],
            '{{event.title}}' => $event !== null ? tr($event['title']) : '',
            '{{event.dates}}' => (string) ($data['dates'] ?? Booking::dates(null, $event)),
            '{{event.balance_instructions}}' => $event !== null ? tr($event['balance_instructions'] ?? '') : '',
            '{{attendees}}' => implode(', ', array_filter(array_map(static fn ($a) => (string) $a['name'], $data['attendees']))),
        ];
    }

    /**
     * The booking confirmation PDF (with the tickets) as an attachment. A PDF that cannot be
     * built is logged and left out: the email still goes, with the links.
     */
    private static function confirmationPdf(array $booking): array
    {
        try {
            return [['name' => 'booking-' . $booking['ref'] . '.pdf', 'type' => 'application/pdf', 'content' => TicketPdf::confirmation($booking)]];
        } catch (\Throwable $e) {
            Logger::error('Confirmation PDF failed', ['booking' => (int) $booking['id'], 'error' => $e->getMessage()]);
            return [];
        }
    }

    private static function send(array $data, string $template, array $attachments = []): bool
    {
        if ($data['to'] === '') {
            return false;
        }
        try {
            return Mailer::send($data['to'], $template, $data, (string) $data['booking']['locale'], (int) $data['booking']['id'], $attachments);
        } catch (\Throwable $e) {
            Logger::error('Booking email failed', ['template' => $template, 'error' => $e->getMessage()]);
            return false;
        }
    }

    private static function toStaff(array $data): bool
    {
        $to = (string) setting('site.contact_email', '');
        $recipients = $to !== '' ? [$to] : array_column(Database::all("SELECT email FROM users WHERE role IN ('admin', 'superadmin') AND status = 'active'"), 'email');
        // The event's notification addresses hear about its payment problems too.
        $recipients = array_values(array_unique(array_merge(array_map('mb_strtolower', $recipients), Event::notifyEmails($data['event']))));
        $ok = true;
        foreach ($recipients as $email) {
            try {
                $ok = Mailer::send((string) $email, 'staff_payment_problem', $data, (string) setting('site.locale', 'en'), (int) $data['booking']['id']) && $ok;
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
        $package = Booking::package($booking);
        return [
            'booking' => $booking,
            'event' => $event,
            'package' => $package,
            'dates' => Booking::dates($package, $event),
            'name' => (string) ($user['name'] ?? ''),
            'to' => (string) ($user['email'] ?? ''),
            'items' => Booking::items($bookingId),
            'attendees' => Booking::attendees($bookingId),
            'tickets' => Ticket::forBooking($bookingId, true),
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
        $answers = \App\Services\Privacy\SensitiveFields::open(json_decode((string) $booking['answers_json'], true) ?: []);
        $out = [];
        foreach ($form->fields() as $id => $f) {
            if ($f['_scope'] === 'top' && ($f['type'] ?? '') === 'info' && ($f['style'] ?? '') === 'notice' && $form->isVisible((string) $id, $answers)) {
                $out[] = $f['text'] ?? '';
            }
        }
        return $out;
    }
}
