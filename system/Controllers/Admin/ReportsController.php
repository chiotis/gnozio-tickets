<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\App;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Models\Event;
use App\Services\Bookings\BookingReport;
use App\Services\Export\XlsxWriter;

/** The booker and code report, and the dashboard of one event (docs/ADMIN_BOOKINGS.md §6–7). */
final class ReportsController
{
    public function codes(Request $request): Response
    {
        $slug = preg_match('/^[a-z0-9-]{1,80}$/', $request->string('event')) ? $request->string('event') : '';
        $event = $slug !== '' ? Event::find($slug) : null;
        $report = BookingReport::codes($event !== null ? Event::id($slug) : null);
        if ($request->string('format') === 'xlsx') {
            $types = ['string', 'string', 'int', 'int', 'money', 'money', 'money', 'money'];
            $head = [t('reports.bookings'), t('reports.persons'), t('reports.total'), t('reports.collected'), t('reports.outstanding'), t('reports.discount')];
            $money = static fn (array $r): array => [$r['bookings'], $r['persons'], $r['total'], $r['paid'], $r['balance'], $r['discount']];
            $xlsx = (new XlsxWriter())
                ->sheet(t('reports.by_code'), [t('codes.code'), t('codes.booker'), ...$head], array_map(static fn ($r) => [$r['code'], (string) $r['booker'], ...$money($r)], $report['codes']), $types)
                ->sheet(t('reports.by_booker'), [t('codes.booker'), t('reports.codes'), ...$head], array_map(static fn ($r) => [$r['booker'], (string) $r['codes'], ...$money($r)], $report['bookers']), $types)
                ->toString();
            return Response::text($xlsx, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
                ->withHeader('Content-Disposition', 'attachment; filename="codes-report' . ($slug !== '' ? '-' . $slug : '') . '-' . gmdate('Ymd') . '.xlsx"');
        }
        return Response::view('admin/reports/codes', [
            'pageTitle' => t('reports.codes_title'),
            'active' => 'reports',
            'report' => $report,
            'slug' => $event !== null ? $slug : '',
            'events' => Database::all('SELECT slug, title FROM events_index ORDER BY starts_at DESC'),
        ]);
    }

    public function event(Request $request, string $slug): Response
    {
        $event = Event::find($slug);
        if ($event === null) {
            return App::notFound();
        }
        return Response::view('admin/reports/event', [
            'pageTitle' => tr($event['title']) ?: $slug,
            'active' => 'bookings',
            'event' => $event,
            'stats' => BookingReport::event($slug),
        ]);
    }
}
