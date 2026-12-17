<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Core\Database;
use App\Core\Logger;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\EventForm;
use App\Models\Payment;
use App\Services\Mail\BookingMailer;
use App\Services\Tickets\TicketService;

/**
 * Booking → Viva order → confirmed booking (docs/PAYMENTS_VIVA.md §4).
 *
 * Money is only counted when Viva itself vouches for it: a transaction fetched from Viva's API
 * after a webhook, a return to the site, or the cron reconcile. A redirect query string never
 * confirms anything. Changes to bookings run in one BEGIN IMMEDIATE transaction; network calls
 * happen outside it. Emails are sent after the commit, and a mail failure never undoes a payment.
 */
final class PaymentService
{
    /** After the payment window, wait this long before deciding "unpaid" (a payment at the edge may be in flight). */
    public const RECONCILE_MARGIN_SECONDS = 120;
    /** Places stay held this long after the Viva order expires. */
    public const HOLD_MARGIN_SECONDS = 300;
    /** "We are waiting for your payment" goes out after this long. */
    public const PENDING_NOTICE_SECONDS = 900;

    public static function paymentMinutes(): int
    {
        return max(5, min(120, (int) (setting('viva.payment_minutes', 30) ?: 30)));
    }

    /**
     * Send the buyer to pay the booking's amount due now. A double click or the back button
     * reuses the same Viva order.
     * @throws PaymentUnavailable not_configured | not_payable | busy | viva_error
     */
    public static function start(array $booking): string
    {
        if (!VivaClient::configured()) {
            throw new PaymentUnavailable('not_configured');
        }
        [$payment, $isNew] = Database::immediate(static function () use ($booking): array {
            $b = Booking::find((int) $booking['id']);
            $now = now_utc();
            if ($b === null || $b['status'] !== 'pending_payment' || (string) $b['hold_expires_at'] <= $now || (int) $b['due_now_cents'] <= 0) {
                throw new PaymentUnavailable('not_payable');
            }
            $open = Payment::open((int) $b['id'], gmdate('Y-m-d\TH:i:s\Z', time() + 60));
            if ($open !== null) {
                return [$open, false];
            }
            $expires = gmdate('Y-m-d\TH:i:s\Z', time() + self::paymentMinutes() * 60);
            return [Payment::create($b, $b['payment_mode'] === 'deposit' ? 'deposit' : 'full', (int) $b['due_now_cents'], $expires), true];
        });

        if ($payment['viva_order_code'] === null) {
            if (!$isNew && strtotime((string) $payment['created_at']) > time() - 30) {
                throw new PaymentUnavailable('busy'); // another click is talking to Viva right now
            }
            $payment = self::createOrder($booking, $payment);
        }
        AuditLog::record((int) $booking['user_id'], 'booking', $booking['ref'], 'payment_started', ['payment' => (int) $payment['id']]);
        return VivaClient::checkoutUrl((string) $payment['viva_order_code'], (string) $booking['locale']);
    }

    private static function createOrder(array $booking, array $payment): array
    {
        $user = Database::one('SELECT name, email, phone FROM users WHERE id = ?', [$booking['user_id']]) ?? [];
        $event = Booking::event($booking);
        $title = $event !== null ? tr($event['title']) : '';
        $package = Database::one("SELECT label, quantity FROM booking_items WHERE booking_id = ? AND kind = 'package' ORDER BY id LIMIT 1", [$booking['id']]);
        $description = $booking['ref'] . ($title !== '' ? ' · ' . $title : '') . ($package ? ' · ' . $package['label'] . ((int) $package['quantity'] > 1 ? ' ×' . $package['quantity'] : '') : '');
        $seconds = max(60, strtotime((string) $payment['expires_at']) - time());
        try {
            $code = VivaClient::createOrder((int) $payment['amount_cents'], (string) $booking['ref'], $description,
                ['name' => (string) ($user['name'] ?? ''), 'email' => (string) ($user['email'] ?? ''), 'phone' => $user['phone'] ?? null],
                $seconds, (string) $booking['locale']);
        } catch (\Throwable $e) {
            Logger::error('Viva order failed', ['booking' => $booking['ref'], 'error' => $e->getMessage()]);
            Payment::setStatus((int) $payment['id'], 'failed');
            throw new PaymentUnavailable('viva_error');
        }
        Database::immediate(static function () use ($payment, $code): void {
            Payment::setStatus((int) $payment['id'], 'pending', ['viva_order_code' => $code]);
            // The places stay held while the buyer can still pay.
            $hold = gmdate('Y-m-d\TH:i:s\Z', strtotime((string) $payment['expires_at']) + self::HOLD_MARGIN_SECONDS);
            Database::query("UPDATE bookings SET hold_expires_at = MAX(COALESCE(hold_expires_at, ''), ?), updated_at = ? WHERE id = ? AND status = 'pending_payment'",
                [$hold, now_utc(), $payment['booking_id']]);
        });
        return Payment::find((int) $payment['id']) ?? $payment;
    }

    /** A booking with nothing to pay now is confirmed at once. */
    public static function confirmFree(array $booking): void
    {
        $changed = Database::immediate(static function () use ($booking): bool {
            $now = now_utc();
            return Database::query("UPDATE bookings SET status = 'confirmed', confirmed_at = ?, hold_expires_at = NULL, updated_at = ? WHERE id = ? AND status = 'pending_payment'",
                [$now, $now, $booking['id']])->rowCount() === 1;
        });
        if ($changed) {
            TicketService::issueFor((int) $booking['id']);
            BookingMailer::confirmed((int) $booking['id']);
            BookingMailer::staffNewBooking((int) $booking['id']);
        }
    }

    // ---------------------------------------------------------------- money arrived

    /**
     * Confirm a payment for a transaction that the caller fetched from Viva. Idempotent.
     * @param array{id:string, order_code:string, amount_cents:int, status:string, merchant_trns:string} $tx
     * @return string confirmed | conflict | duplicate | already | rejected
     */
    public static function confirm(array $payment, array $tx): string
    {
        if ($tx['status'] !== 'F' || $tx['amount_cents'] !== (int) $payment['amount_cents'] || $tx['order_code'] !== (string) $payment['viva_order_code']) {
            Logger::error('Viva payment rejected', ['payment' => (int) $payment['id'], 'tx' => $tx['id'], 'status' => $tx['status'], 'amount' => $tx['amount_cents']]);
            $b = Booking::find((int) $payment['booking_id']);
            AuditLog::record(null, 'booking', $b['ref'] ?? null, 'payment_rejected', ['tx' => $tx['id'], 'status' => $tx['status'], 'amount_cents' => $tx['amount_cents']]);
            return 'rejected';
        }

        $outcome = Database::immediate(static function () use ($payment, $tx): array {
            $p = Payment::find((int) $payment['id']);
            if ($p === null || $p['status'] === 'succeeded'
                || Database::one('SELECT id FROM payments WHERE viva_transaction_id = ?', [$tx['id']]) !== null) {
                return ['already', []];
            }
            $b = Booking::find((int) $p['booking_id']);
            if ($b === null) {
                return ['already', []];
            }
            $now = now_utc();
            Payment::setStatus((int) $p['id'], 'succeeded', ['viva_transaction_id' => $tx['id'], 'paid_at' => $now,
                'raw_json' => json_encode($tx, JSON_UNESCAPED_UNICODE)]);
            Database::query('UPDATE bookings SET paid_cents = paid_cents + ?, updated_at = ? WHERE id = ?', [$p['amount_cents'], $now, $b['id']]);

            if (in_array($b['status'], ['confirmed', 'deposit_paid', 'paid', 'conflict'], true)) {
                return ['duplicate', []]; // a second order of the same booking was paid too: staff refund it
            }
            $lost = self::lostQuotas($b, $now);
            $status = $lost !== [] ? 'conflict' : ($p['kind'] === 'deposit' ? 'deposit_paid' : 'paid');
            Database::query('UPDATE bookings SET status = ?, confirmed_at = ?, hold_expires_at = NULL, updated_at = ? WHERE id = ?',
                [$status, $now, $now, $b['id']]);
            // Other orders of this booking must not be paid as well.
            $others = Database::all("SELECT id, viva_order_code FROM payments WHERE booking_id = ? AND status = 'pending' AND id <> ?", [$b['id'], $p['id']]);
            foreach ($others as $o) {
                Payment::setStatus((int) $o['id'], 'cancelled');
            }
            return [$status === 'conflict' ? 'conflict' : 'confirmed', ['lost' => $lost, 'cancel' => array_filter(array_column($others, 'viva_order_code'))]];
        });
        [$result, $info] = $outcome;
        if ($result === 'already') {
            return 'already';
        }
        foreach ($info['cancel'] ?? [] as $code) {
            VivaClient::cancelOrder((string) $code);
        }
        $b = Booking::find((int) $payment['booking_id']) ?? [];
        AuditLog::record(null, 'booking', $b['ref'] ?? null, 'payment_' . $result, ['tx' => $tx['id'], 'amount_cents' => $tx['amount_cents']]);
        if ($result === 'confirmed') {
            TicketService::issueFor((int) $b['id']);
        }
        match ($result) {
            'confirmed' => BookingMailer::confirmed((int) $b['id']),
            'conflict' => BookingMailer::conflict((int) $b['id'], $info['lost']),
            default => BookingMailer::duplicate((int) $b['id'], $tx),
        };
        if ($result === 'confirmed') {
            BookingMailer::staffNewBooking((int) $b['id']);
        }
        return $result;
    }

    /**
     * Quotas a booking can no longer have. While its hold is live its places are kept; after
     * that (window over, cron expired it) it may take them back only if they are still free.
     * @return list<string> quota keys
     */
    public static function lostQuotas(array $booking, string $now): array
    {
        if ($booking['status'] === 'pending_payment' && (string) $booking['hold_expires_at'] > $now) {
            return [];
        }
        $slug = Booking::eventSlug($booking);
        $form = $slug !== null ? EventForm::tryLoad($slug) : null;
        if ($form === null) {
            return [];
        }
        $left = Booking::remaining((int) $booking['event_id'], $form, $now); // this booking is not counted any more
        $lost = [];
        foreach (Database::all('SELECT key, quantity FROM quota_usage WHERE booking_id = ?', [$booking['id']]) as $u) {
            $remaining = $left[$u['key']] ?? null;
            if ($remaining !== null && $remaining < (int) $u['quantity']) {
                $lost[] = (string) $u['key'];
            }
        }
        return $lost;
    }

    // ---------------------------------------------------------------- returns from Viva

    /**
     * The buyer is back on the success page. If Viva already has the money, confirm now
     * (verified with Viva's API, never from the query string). Silent when Viva cannot be asked.
     */
    public static function checkReturn(array $payment): void
    {
        if ($payment['status'] !== 'pending' || $payment['viva_order_code'] === null) {
            return;
        }
        try {
            $tx = VivaClient::paidTransactionForOrder((string) $payment['viva_order_code']);
            if ($tx !== null) {
                self::confirm($payment, $tx);
            }
        } catch (VivaException $e) {
            Logger::error('Viva lookup on return failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * The buyer is back on the failure page. If Viva has the money after all, confirm; otherwise
     * cancel the Viva order so it can no longer be paid, and let the buyer try again.
     * @return string paid | cancelled | unknown
     */
    public static function returnedUnpaid(array $payment): string
    {
        if ($payment['status'] === 'succeeded') {
            return 'paid';
        }
        if ($payment['status'] !== 'pending' || $payment['viva_order_code'] === null) {
            return 'cancelled';
        }
        try {
            $tx = VivaClient::paidTransactionForOrder((string) $payment['viva_order_code']);
        } catch (VivaException $e) {
            Logger::error('Viva lookup on failure return failed', ['error' => $e->getMessage()]);
            return 'unknown'; // cannot tell: the cron decides later
        }
        if ($tx !== null) {
            return in_array(self::confirm($payment, $tx), ['confirmed', 'conflict', 'already', 'duplicate'], true) ? 'paid' : 'unknown';
        }
        if (!VivaClient::cancelOrder((string) $payment['viva_order_code'])) {
            return 'unknown'; // Viva refused: it may have just been paid; the webhook or cron will tell
        }
        Database::immediate(static function () use ($payment): void {
            $p = Payment::find((int) $payment['id']);
            if ($p !== null && $p['status'] === 'pending') {
                Payment::setStatus((int) $p['id'], 'cancelled');
            }
        });
        return 'cancelled';
    }

    // ---------------------------------------------------------------- webhook

    /**
     * "Transaction Payment Created". The payload only says which transaction to look at.
     * @return string confirmed | conflict | duplicate | already | ignored | rejected
     * @throws VivaException when Viva cannot be asked (the webhook must be retried)
     */
    public static function handleWebhook(string $transactionId): string
    {
        $tx = VivaClient::transaction($transactionId);
        if ($tx === null) {
            return 'rejected'; // Viva has never heard of it: a forged call
        }
        $payment = Payment::findByOrderCode($tx['order_code']);
        if ($payment === null) {
            return 'ignored'; // another shop on the same Viva account
        }
        return self::confirm($payment, $tx);
    }

    // ---------------------------------------------------------------- cron

    /**
     * Viva orders whose window ended: ask Viva. Paid → confirm, unpaid → expire. Then expire
     * bookings whose hold lapsed with nothing left to pay. Viva down → asked again next run.
     * @return array{confirmed:int, conflict:int, expired:int, errors:int}
     */
    public static function reconcile(int $limit = 50): array
    {
        $out = ['confirmed' => 0, 'conflict' => 0, 'expired' => 0, 'errors' => 0];
        $cutoff = gmdate('Y-m-d\TH:i:s\Z', time() - self::RECONCILE_MARGIN_SECONDS);
        $due = Database::all("SELECT * FROM payments WHERE method = 'viva' AND status = 'pending' AND expires_at <= ? ORDER BY id LIMIT " . max(1, $limit), [$cutoff]);
        foreach ($due as $p) {
            try {
                $tx = $p['viva_order_code'] !== null ? VivaClient::paidTransactionForOrder((string) $p['viva_order_code']) : null;
                if ($tx !== null) {
                    $r = self::confirm($p, $tx);
                    if (isset($out[$r])) {
                        $out[$r]++;
                    }
                    continue;
                }
                Database::immediate(static function () use ($p): void {
                    $fresh = Payment::find((int) $p['id']);
                    if ($fresh !== null && $fresh['status'] === 'pending') {
                        Payment::setStatus((int) $p['id'], $p['viva_order_code'] === null ? 'failed' : 'expired');
                    }
                });
            } catch (\Throwable $e) {
                $out['errors']++;
                Logger::error('Reconcile failed', ['payment' => (int) $p['id'], 'error' => $e->getMessage()]);
            }
        }
        $out['expired'] = self::expireBookings();
        return $out;
    }

    /** Pending bookings whose hold lapsed and that have no payment still in flight. */
    public static function expireBookings(): int
    {
        return Database::immediate(static function (): int {
            $now = now_utc();
            return Database::query(
                "UPDATE bookings SET status = 'expired', updated_at = ? WHERE status = 'pending_payment' AND hold_expires_at <= ?
                 AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.booking_id = bookings.id AND p.status = 'pending')",
                [$now, $now]
            )->rowCount();
        });
    }

    /** "We are waiting for your payment" for bookings still unpaid after a while. @return int emails sent */
    public static function sendPendingNotices(): int
    {
        $before = gmdate('Y-m-d\TH:i:s\Z', time() - self::PENDING_NOTICE_SECONDS);
        $rows = Database::all(
            "SELECT id FROM bookings WHERE status = 'pending_payment' AND pending_notice_at IS NULL AND due_now_cents > 0
             AND created_at <= ? AND hold_expires_at > ? ORDER BY id LIMIT 50",
            [$before, now_utc()]
        );
        $sent = 0;
        foreach ($rows as $r) {
            Database::query('UPDATE bookings SET pending_notice_at = ? WHERE id = ?', [now_utc(), $r['id']]);
            $sent += BookingMailer::received((int) $r['id']) ? 1 : 0;
        }
        return $sent;
    }

    /** The crontab line for this installation (every 5 minutes). */
    public static function cronLine(string $sapi = PHP_SAPI): string
    {
        return '*/5 * * * * ' . self::phpBinary($sapi) . ' ' . BASE_PATH . '/bin/console cron > /dev/null 2>&1';
    }

    /**
     * The PHP binary for the cron line. Under open_basedir (Plesk's default) the binary is outside the
     * allowed paths: checking it would raise a warning, so keep the path of the running PHP version.
     */
    private static function phpBinary(string $sapi): string
    {
        if ($sapi === 'cli') {
            return PHP_BINARY;
        }
        $php = PHP_BINDIR . '/php';
        if ((string) ini_get('open_basedir') !== '') {
            return $php;
        }
        return is_file($php) ? $php : 'php';
    }

    /** Everything the cron does for payments. $source: cli (real cron) | dashboard. @return array<string,int> */
    public static function cron(string $source = 'cli'): array
    {
        $out = VivaClient::configured() ? self::reconcile() : ['confirmed' => 0, 'conflict' => 0, 'expired' => self::expireBookings(), 'errors' => 0];
        $out['notices'] = self::sendPendingNotices();
        \App\Models\Setting::set('cron.last_run', now_utc());
        if ($source === 'cli') {
            \App\Models\Setting::set('cron.last_cli_run', now_utc());
        }
        return $out;
    }
}
