<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use App\Core\App;
use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Models\Event;

/** Public event page, add-to-calendar file, and the (sign-in protected) booking entry. */
final class EventController
{
    public function show(Request $request, string $slug): Response
    {
        $event = self::visible($slug);
        if ($event === null) {
            return App::notFound();
        }
        return Response::view('public/event', [
            'pageTitle' => tr($event['title']),
            'event' => $event,
            'state' => Event::bookingState($event),
            'canonical' => absolute_url('/e/' . $slug),
        ], 'public');
    }

    public function book(Request $request, string $slug): Response
    {
        $event = self::visible($slug);
        if ($event === null) {
            return App::notFound();
        }
        $state = Event::bookingState($event);
        if ($state !== 'open' && !Auth::isStaff(Auth::user())) {
            flash('info', t('event.booking_' . $state));
            return Response::redirect('/e/' . $slug);
        }
        return Response::view('public/book', [
            'pageTitle' => t('book.title', ['event' => tr($event['title'])]),
            'event' => $event,
            'user' => Auth::user(),
        ], 'public');
    }

    public function calendar(Request $request, string $slug): Response
    {
        $event = self::visible($slug);
        if ($event === null || !$event['starts_at']) {
            return App::notFound();
        }
        $esc = static fn (string $s): string => addcslashes(str_replace(["\r\n", "\n"], '\n', $s), ',;\\');
        $stamp = static fn (string $utc): string => gmdate('Ymd\THis\Z', strtotime($utc));
        $location = $event['locations'][0] ?? null;
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//GnozioTickets//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:' . $slug . '@' . (parse_url(absolute_url('/'), PHP_URL_HOST) ?: 'localhost'),
            'DTSTAMP:' . gmdate('Ymd\THis\Z'),
            'DTSTART:' . $stamp($event['starts_at']),
            'DTEND:' . $stamp($event['ends_at'] ?: $event['starts_at']),
            'SUMMARY:' . $esc(tr($event['title'])),
            'DESCRIPTION:' . $esc(trim(tr($event['summary']) . "\n" . absolute_url('/e/' . $slug))),
            'URL:' . absolute_url('/e/' . $slug),
        ];
        if ($location) {
            $lines[] = 'LOCATION:' . $esc(trim(tr($location['name'] ?? '') . ', ' . tr($location['address'] ?? ''), ', '));
        }
        array_push($lines, 'END:VEVENT', 'END:VCALENDAR');
        $folded = array_map(static fn ($l) => rtrim(chunk_split($l, 74, "\r\n "), "\r\n "), $lines);
        return Response::text(implode("\r\n", $folded) . "\r\n", 'text/calendar; charset=UTF-8')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $slug . '.ics"');
    }

    /** Published and archived events are public; drafts only for staff (preview). */
    public static function visible(string $slug): ?array
    {
        $event = Event::find($slug);
        if ($event === null) {
            return null;
        }
        if ($event['status'] === 'draft' && !Auth::isStaff(Auth::user())) {
            return null;
        }
        return $event;
    }
}
