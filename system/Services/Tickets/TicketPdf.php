<?php

declare(strict_types=1);

namespace App\Services\Tickets;

use App\Core\Lang;
use App\Models\Booking;
use App\Models\Ticket;
use App\Services\Mail\BookingMailer;
use App\Services\Pdf\PdfDocument;

/**
 * The PDFs buyers get: tickets (two per A4 page, cut along the dashed line) and the booking
 * confirmation (summary, prices, attendees, then the tickets). Rendered in the booking's
 * language with the vendored DejaVu Sans, so Greek prints correctly.
 */
final class TicketPdf
{
    private const MARGIN = 42.0;
    private const INK = '#111827';
    private const MUTED = '#6b7280';
    private const LINE = '#e5e7eb';

    /** Tickets only. @param list<array> $tickets */
    public static function tickets(array $booking, array $tickets): string
    {
        return self::inLocale($booking, static function () use ($booking, $tickets): string {
            $event = Booking::event($booking);
            $pdf = new PdfDocument(t('tickets.pdf_title', ['ref' => $booking['ref']]), self::siteName());
            self::ticketPages($pdf, $booking, $event, $tickets);
            return $pdf->output();
        });
    }

    /** The booking confirmation, with the booking's valid tickets after it. */
    public static function confirmation(array $booking): string
    {
        return self::inLocale($booking, static function () use ($booking): string {
            $event = Booking::event($booking);
            $data = BookingMailer::data((int) $booking['id']) ?? ['items' => [], 'attendees' => [], 'name' => '', 'to' => '', 'notices' => []];
            $pdf = new PdfDocument(t('tickets.confirmation_title', ['ref' => $booking['ref']]), self::siteName());
            $pdf->addPage();
            $m = self::MARGIN;
            $right = PdfDocument::WIDTH - $m;
            $width = $right - $m;
            $cur = (string) $booking['currency'];
            $accent = self::accent($event);

            $pdf->rect(0, 0, PdfDocument::WIDTH, 8, $accent);
            $pdf->text($m, 36, self::siteName(), 10, true, self::MUTED);
            $pdf->textRight($right, 36, t('tickets.confirmation'), 10, true, self::MUTED);
            $y = 58 + $pdf->paragraph($m, 58, $width, $event !== null ? tr($event['title']) : '', 20, true, self::INK, 1.25);
            $when = (string) ($data['dates'] ?? Booking::dates(null, $event));
            $where = self::venue($event);
            foreach (array_filter([$when, $where]) as $line) {
                $y += $pdf->paragraph($m, $y, $width, $line, 10.5, false, self::MUTED);
            }

            $y += 14;
            $pdf->rect($m, $y, $width, 58, '#f9fafb', self::LINE);
            $col = $width / 3;
            $facts = [
                [t('book.reference'), (string) $booking['ref']],
                [t('tickets.status'), t('bookings.status.' . $booking['status'])],
                [t('tickets.booked_on'), format_datetime((string) ($booking['confirmed_at'] ?: $booking['created_at']), 'd/m/Y H:i')],
            ];
            foreach ($facts as $i => [$label, $value]) {
                $pdf->text($m + 12 + $i * $col, $y + 12, $label, 8.5, false, self::MUTED);
                $pdf->text($m + 12 + $i * $col, $y + 27, $value, 12, true);
            }
            $y += 74;
            $pdf->text($m, $y, t('tickets.booked_by'), 8.5, false, self::MUTED);
            $pdf->text($m, $y + 13, trim($data['name'] . ($data['to'] !== '' ? ' · ' . $data['to'] : ''), ' ·'), 10.5);
            $y += 40;

            // Line items.
            $pdf->text($m, $y, t('tickets.what_you_booked'), 12, true);
            $y += 20;
            foreach ($data['items'] as $item) {
                $label = $item['kind'] === 'code' ? t('book.code_line', ['code' => $item['label']]) : (string) $item['label'];
                if ((int) $item['quantity'] > 1) {
                    $label .= ' × ' . (int) $item['quantity'];
                }
                $total = (int) $item['total_cents'];
                $amount = $total === 0 ? t('book.free') : ($total < 0 ? '−' . money(-$total, $cur) : money($total, $cur));
                $h = $pdf->paragraph($m, $y, $width - 110, $label, 10);
                $pdf->textRight($right, $y, $amount, 10);
                $y += max($h, 13.5) + 4;
                $pdf->line($m, $y - 2, $right, $y - 2, self::LINE, 0.5);
                $y = self::pageBreak($pdf, $y + 2);
            }
            $paid = (int) $booking['paid_cents'];
            $balance = max(0, (int) $booking['total_cents'] - $paid);
            $y += 4;
            $pdf->text($m, $y, t('book.total'), 11, true);
            $pdf->textRight($right, $y, money((int) $booking['total_cents'], $cur), 11, true);
            $y += 17;
            $pdf->text($m, $y, t('bookings.paid'), 10);
            $pdf->textRight($right, $y, money($paid, $cur), 10);
            $y += 15;
            if ($balance > 0 && in_array($booking['status'], Booking::CONSUMING, true)) {
                $pdf->text($m, $y, t('book.balance_offline'), 10, true);
                $pdf->textRight($right, $y, money($balance, $cur), 10, true);
                $y += 17;
                $instructions = $event !== null ? tr($event['balance_instructions'] ?? '') : '';
                if ($instructions !== '') {
                    $y += $pdf->paragraph($m, $y, $width, $instructions, 9.5, false, self::MUTED) + 6;
                }
            }
            // What the pass includes and does not, so the buyer remembers months later.
            $package = $data['package'] ?? null;
            $lines = [];
            foreach ((array) ($package['includes'] ?? []) as $l) {
                if (trim(tr($l)) !== '') {
                    $lines[] = ['✓  ' . tr($l), self::INK];
                }
            }
            foreach ((array) ($package['excludes'] ?? []) as $l) {
                if (trim(tr($l)) !== '') {
                    $lines[] = ['✗  ' . t('email.booking.not_included', ['item' => tr($l)]), self::MUTED];
                }
            }
            if ($lines !== []) {
                $y = self::pageBreak($pdf, $y + 10, 60);
                $pdf->text($m, $y, t('email.booking.your_pass', ['pass' => tr($package['label'] ?? '')]), 11, true);
                $y += 18;
                foreach ($lines as [$text, $color]) {
                    $y = self::pageBreak($pdf, $y + $pdf->paragraph($m, $y, $width, $text, 9.5, false, $color) + 3);
                }
            }
            foreach ($data['notices'] as $notice) {
                $y = self::pageBreak($pdf, $y + 6);
                $lines = $pdf->wrap(tr($notice), $width - 20, 10, true);
                $h = count($lines) * 13.5 + 16;
                $pdf->rect($m, $y, $width, $h, '#fef3c7', '#fcd34d');
                $pdf->paragraph($m + 10, $y + 8, $width - 20, tr($notice), 10, true, '#78350f');
                $y += $h + 6;
            }

            // Attendees.
            if ($data['attendees'] !== []) {
                $y = self::pageBreak($pdf, $y + 14, 80);
                $pdf->text($m, $y, t('book.attendees'), 12, true);
                $y += 20;
                foreach ($data['attendees'] as $i => $a) {
                    $pdf->text($m, $y, ($i + 1) . '.', 10, false, self::MUTED);
                    $pdf->text($m + 18, $y, trim((string) $a['name']) !== '' ? (string) $a['name'] : '—', 10, true);
                    if ((string) $a['email'] !== '') {
                        $pdf->textRight($right, $y, (string) $a['email'], 9.5, false, self::MUTED);
                    }
                    $y = self::pageBreak($pdf, $y + 16);
                }
            }

            $tickets = Ticket::forBooking((int) $booking['id'], true);
            $y = self::pageBreak($pdf, $y + 14, 40);
            $link = absolute_url('/bookings/' . $booking['ref']);
            $pdf->paragraph($m, $y, $width, $tickets !== [] ? t('tickets.confirmation_tickets_follow', ['n' => count($tickets)]) : t('tickets.confirmation_footer'), 9.5, false, self::MUTED);
            $pdf->text($m, $y + 16, $link, 9.5, false, '#2563eb');
            $pdf->link($m, $y + 14, $pdf->width($link, 9.5), 14, $link);

            if ($tickets !== []) {
                self::ticketPages($pdf, $booking, $event, $tickets);
            }
            return $pdf->output();
        });
    }

    /** Two tickets per page. @param list<array> $tickets */
    private static function ticketPages(PdfDocument $pdf, array $booking, ?array $event, array $tickets): void
    {
        $half = PdfDocument::HEIGHT / 2;
        foreach (array_values($tickets) as $i => $ticket) {
            if ($i % 2 === 0) {
                $pdf->addPage();
            } else {
                $pdf->line(20, $half, PdfDocument::WIDTH - 20, $half, '#9ca3af', 0.75, true);
            }
            self::ticket($pdf, $booking, $event, $ticket, $i % 2 === 0 ? 30.0 : $half + 30);
        }
    }

    private static function ticket(PdfDocument $pdf, array $booking, ?array $event, array $ticket, float $top): void
    {
        $m = self::MARGIN;
        $right = PdfDocument::WIDTH - $m;
        $h = PdfDocument::HEIGHT / 2 - 60;
        $accent = self::accent($event);
        $void = $ticket['status'] !== 'valid';
        $pdf->rect($m, $top, $right - $m, $h, '#ffffff', '#d1d5db', 1);
        $pdf->rect($m, $top, $right - $m, 34, $void ? '#9ca3af' : $accent);
        $pdf->text($m + 16, $top + 10, mb_strtoupper(self::siteName()), 10, true, '#ffffff');
        $pdf->textRight($right - 16, $top + 10, $void ? t('tickets.void_stamp') : t('tickets.ticket'), 10, true, '#ffffff');

        $qrSize = 190.0;
        $qrX = $right - 16 - $qrSize;
        $textW = $qrX - $m - 32;
        $x = $m + 16;
        $y = $top + 52;
        $y += $pdf->paragraph($x, $y, $textW, $event !== null ? tr($event['title']) : '', 17, true, self::INK, 1.2) + 4;
        $when = Booking::dates(Booking::package($booking), $event);
        foreach (array_filter([$when, self::venue($event)]) as $line) {
            $y += $pdf->paragraph($x, $y, $textW, $line, 9.5, false, self::MUTED);
        }
        $y += 14;
        $rows = [
            [t('tickets.holder'), trim((string) $ticket['holder_name']) !== '' ? (string) $ticket['holder_name'] : '—'],
            [t('tickets.type'), (string) $ticket['type_label']],
            [t('book.reference'), $booking['ref'] . ' · ' . t('tickets.n_of', ['n' => (int) $ticket['position'], 'total' => self::count($booking)])],
        ];
        foreach ($rows as [$label, $value]) {
            $pdf->text($x, $y, $label, 8.5, false, self::MUTED);
            $y += 12 + $pdf->paragraph($x, $y + 12, $textW, $value, 12, true, self::INK, 1.2) + 6;
        }
        $pdf->qr(QrCode::encode(TicketService::payload($ticket)), $qrX, $top + 50, $qrSize);
        $pdf->text($qrX + ($qrSize - $pdf->width((string) $ticket['short_code'], 12, true)) / 2, $top + 50 + $qrSize + 4, (string) $ticket['short_code'], 12, true);
        $url = absolute_url('/t/' . $ticket['code']);
        $foot = $top + $h - 26;
        $pdf->line($m, $foot - 8, $right, $foot - 8, self::LINE, 0.5);
        $pdf->text($x, $foot, t('tickets.pdf_footer'), 8.5, false, self::MUTED);
        $pdf->link($m, $top, $right - $m, $h, $url);
        if ($void) {
            $pdf->text($x, $foot - 26, t('tickets.void_notice'), 11, true, '#b91c1c');
        }
    }

    private static function pageBreak(PdfDocument $pdf, float $y, float $need = 30): float
    {
        if ($y + $need > PdfDocument::HEIGHT - self::MARGIN) {
            $pdf->addPage();
            return self::MARGIN;
        }
        return $y;
    }

    /** Tickets a booking has in total (valid ones), for "2 of 3". */
    private static function count(array $booking): int
    {
        static $cache = [];
        return $cache[$booking['id']] ??= max(1, count(Ticket::forBooking((int) $booking['id'], true)));
    }

    private static function venue(?array $event): string
    {
        $venue = $event['locations'][0] ?? null;
        if (!is_array($venue)) {
            return '';
        }
        return trim(tr($venue['name'] ?? '') . (tr($venue['address'] ?? '') !== '' ? ', ' . tr($venue['address']) : ''), ', ');
    }

    private static function accent(?array $event): string
    {
        $c = (string) ($event['accent'] ?? '');
        return preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? $c : '#111827';
    }

    private static function siteName(): string
    {
        return (string) setting('site.name', config('app.name', 'GnozioTickets'));
    }

    private static function inLocale(array $booking, callable $fn): string
    {
        $previous = Lang::locale();
        Lang::setLocale((string) ($booking['locale'] ?: $previous));
        try {
            return $fn();
        } finally {
            Lang::setLocale($previous);
        }
    }
}
