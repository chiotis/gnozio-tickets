<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use App\Core\App;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Models\Booking;
use App\Models\Ticket;
use App\Services\Tickets\QrCode;
use App\Services\Tickets\TicketPdf;
use App\Services\Tickets\TicketService;

/**
 * The ticket page /t/<code> (mobile-friendly, shown at the door) and the PDFs. The 128-bit code
 * in the URL is the key, like a paper ticket: anyone holding the link can show the ticket.
 * PDF URLs end without ".pdf" so nginx in front of PHP cannot swallow them (hosting notes).
 */
final class TicketController
{
    public function show(Request $request, string $code): Response
    {
        [$ticket, $booking] = self::find($code);
        if ($ticket === null) {
            return App::notFound();
        }
        $event = Booking::event($booking);
        return Response::view('public/ticket', [
            'pageTitle' => t('tickets.page_title', ['code' => $ticket['short_code']]),
            'ticket' => $ticket,
            'booking' => $booking,
            'event' => $event,
            'dates' => Booking::dates(Booking::package($booking), $event),
            'qr' => $ticket['status'] === 'valid' ? QrCode::encode(TicketService::payload($ticket))->svg(t('tickets.qr_label')) : null,
            'replacement' => $ticket['status'] === 'void' ? self::replacement((int) $ticket['id']) : null,
        ], 'public')->withHeader('X-Robots-Tag', 'noindex')->withHeader('Cache-Control', 'private, no-store')->withHeader('Referrer-Policy', 'no-referrer');
    }

    public function pdf(Request $request, string $code): Response
    {
        [$ticket, $booking] = self::find($code);
        if ($ticket === null) {
            return App::notFound();
        }
        return self::download(TicketPdf::tickets($booking, [$ticket]), 'ticket-' . $ticket['short_code']);
    }

    /** The booking confirmation PDF, for its buyer and staff. */
    public function confirmation(Request $request, string $ref): Response
    {
        $booking = Booking::findByRef($ref);
        if ($booking === null || !Booking::canView($booking, Auth::user())
            || !in_array($booking['status'], array_merge(Booking::CONSUMING, ['conflict', 'cancelled']), true)) {
            return App::notFound();
        }
        TicketService::issueFor((int) $booking['id']);
        return self::download(TicketPdf::confirmation($booking), 'booking-' . $booking['ref']);
    }

    public static function download(string $pdf, string $name): Response
    {
        $file = preg_replace('/[^A-Za-z0-9_-]/', '', $name) . '.pdf';
        return Response::text($pdf, 'application/pdf')
            ->withHeader('Content-Disposition', 'inline; filename="' . $file . '"')
            ->withHeader('Cache-Control', 'private, no-store')
            ->withHeader('X-Robots-Tag', 'noindex');
    }

    /** @return array{0: ?array, 1: ?array} */
    private static function find(string $code): array
    {
        if (!preg_match('/^[A-Za-z2-7]{26}$/', $code)) {
            return [null, null];
        }
        $ticket = Ticket::findByCode($code);
        $booking = $ticket !== null ? Booking::find((int) $ticket['booking_id']) : null;
        return $booking === null ? [null, null] : [$ticket, $booking];
    }

    private static function replacement(int $ticketId): ?array
    {
        return Database::one("SELECT * FROM tickets WHERE replaces_id = ? AND status = 'valid'", [$ticketId]);
    }
}
