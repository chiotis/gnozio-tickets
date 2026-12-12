<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use App\Core\App;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\Payments\PaymentService;
use App\Services\Payments\PaymentUnavailable;
use App\Services\Payments\VivaClient;
use App\Services\Payments\VivaException;

/**
 * Viva Smart Checkout endpoints (docs/PAYMENTS_VIVA.md §4–5). The return pages only show
 * state; money is confirmed only with a transaction fetched from Viva's API.
 */
final class PaymentController
{
    private const TRANSACTION_PAYMENT_CREATED = 1796;

    /** POST /bookings/{ref}/pay: send the buyer (back) to Viva for the amount due now. */
    public function pay(Request $request, string $ref): Response
    {
        $booking = self::own($ref);
        if ($booking === null) {
            return Auth::check() ? App::notFound() : Response::redirect('/login?next=' . rawurlencode('/bookings/' . $ref));
        }
        return self::goPay($booking);
    }

    /** Redirect to Viva, or back to the booking page with a friendly message. */
    public static function goPay(array $booking): Response
    {
        try {
            return Response::redirect(PaymentService::start($booking));
        } catch (PaymentUnavailable $e) {
            $message = t('pay.error.' . $e->reason);
            if ($e->reason === 'not_configured' && Auth::hasRole('superadmin')) {
                $message .= ' (' . implode(', ', VivaClient::missing()) . ')';
            }
            flash('error', $message);
            return Response::redirect('/bookings/' . $booking['ref']);
        }
    }

    /** GET /payments/viva/success?s={orderCode}: ask Viva once, then show the booking (which polls). */
    public function success(Request $request): Response
    {
        $payment = self::returnedPayment($request);
        if ($payment === null) {
            return Response::redirect('/account');
        }
        PaymentService::checkReturn($payment);
        $booking = Booking::find((int) $payment['booking_id']);
        return Response::redirect('/bookings/' . $booking['ref'] . '?paying=1');
    }

    /** GET /payments/viva/failure?s={orderCode}: cancel the Viva order (unless it was paid) and offer a retry. */
    public function failure(Request $request): Response
    {
        $payment = self::returnedPayment($request);
        if ($payment === null) {
            return Response::redirect('/account');
        }
        $outcome = PaymentService::returnedUnpaid($payment);
        $booking = Booking::find((int) $payment['booking_id']);
        if ($outcome === 'paid') {
            return Response::redirect('/bookings/' . $booking['ref'] . '?paying=1');
        }
        flash($outcome === 'cancelled' ? 'error' : 'info', t($outcome === 'cancelled' ? 'pay.failed' : 'pay.unknown'));
        return Response::redirect('/bookings/' . $booking['ref'] . ($outcome === 'unknown' ? '?paying=1' : ''));
    }

    /** GET /bookings/{ref}/status: polled by the booking page while a payment is being confirmed. */
    public function status(Request $request, string $ref): Response
    {
        $booking = self::own($ref);
        if ($booking === null) {
            return Response::json(['error' => 'not_found'], 404);
        }
        return Response::json(['ref' => $booking['ref'], 'status' => $booking['status']]);
    }

    /** GET /payments/viva/webhook: Viva asks for the verification key when the webhook is registered. */
    public function webhookKey(Request $request): Response
    {
        // Logged like the POSTs, so Settings → Payments shows whether Viva reached us and why it failed.
        try {
            $key = VivaClient::webhookKey();
            $error = null;
        } catch (\Throwable $e) {
            $key = null;
            $error = $e->getMessage();
            Logger::error('Viva webhook key failed', ['error' => $error]);
        }
        Database::query('INSERT INTO webhook_log (source, event_type, payload, result, processed_at, error, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            ['viva', 'verify', '', $key !== null ? 'key_sent' : null, now_utc(), $error, now_utc()]);
        return $key !== null ? Response::json(['Key' => $key]) : Response::json(['error' => 'unavailable'], 503);
    }

    /**
     * POST /payments/viva/webhook: "Transaction Payment Created". The body is only a hint about
     * which transaction to look at. 200 = handled or safely ignored, 422 = forged or malformed,
     * 503 = Viva could not be asked (Viva retries).
     */
    public function webhook(Request $request): Response
    {
        $raw = $request->body(65536);
        $data = json_decode($raw, true);
        $type = is_array($data) ? (int) ($data['EventTypeId'] ?? 0) : 0;
        Database::query('INSERT INTO webhook_log (source, event_type, payload, created_at) VALUES (?, ?, ?, ?)', ['viva', (string) $type, $raw, now_utc()]);
        $logId = (int) Database::pdo()->lastInsertId();

        if ($type !== self::TRANSACTION_PAYMENT_CREATED) {
            return self::done($logId, 'ignored', null, 200); // failed payments, reversals…: logged only
        }
        $txId = (string) ($data['EventData']['TransactionId'] ?? '');
        if (!preg_match('/^[A-Za-z0-9-]{8,64}$/', $txId)) {
            return self::done($logId, 'rejected', 'missing or malformed TransactionId', 422);
        }
        try {
            $result = PaymentService::handleWebhook($txId);
        } catch (VivaException $e) {
            return self::done($logId, null, $e->getMessage(), 503);
        }
        $rejected = $result === 'rejected';
        return self::done($logId, $result, $rejected ? 'transaction not confirmed by Viva' : null, $rejected ? 422 : 200);
    }

    private static function done(int $logId, ?string $result, ?string $error, int $status): Response
    {
        Database::query('UPDATE webhook_log SET result = ?, processed_at = ?, error = ? WHERE id = ?',
            [$result, $status === 503 ? null : now_utc(), $error, $logId]);
        return Response::json(['status' => $result ?? 'retry'], $status);
    }

    /** The payment named by Viva's ?s= when it belongs to this buyer. */
    private static function returnedPayment(Request $request): ?array
    {
        $payment = Payment::findByOrderCode(preg_replace('/\D/', '', $request->string('s')) ?? '');
        if ($payment === null) {
            return null;
        }
        $booking = Booking::find((int) $payment['booking_id']);
        return $booking !== null && Booking::canView($booking, Auth::user()) ? $payment : null;
    }

    /** A booking of the signed-in buyer or of this guest session (staff may see any). */
    private static function own(string $ref): ?array
    {
        $booking = Booking::findByRef($ref);
        return $booking !== null && Booking::canView($booking, Auth::user()) ? $booking : null;
    }
}
