<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Services\Payments\PaymentService;
use App\Services\Update\ReleaseChecker;

final class DashboardController
{
    public function index(Request $request): Response
    {
        self::poorMansCron();
        return Response::view('admin/dashboard', [
            'pageTitle' => t('admin.dashboard'),
            'active' => 'dashboard',
            // Cached answer only: the dashboard never waits for GitHub.
            'update' => Auth::hasRole('admin') ? ((new ReleaseChecker(STORAGE_PATH))->cached()['latest'] ?? null) : null,
            'events' => Auth::hasRole('staff') ? Database::all(
                "SELECT e.slug, e.title, e.starts_at, COUNT(b.id) AS bookings, COALESCE(SUM(b.persons), 0) AS persons,
                    COALESCE(SUM(MAX(b.total_cents - b.paid_cents, 0)), 0) AS balance
                 FROM events_index e LEFT JOIN bookings b ON b.event_id = e.id AND b.status IN ('confirmed', 'deposit_paid', 'paid', 'conflict')
                 GROUP BY e.id ORDER BY e.starts_at DESC LIMIT 10"
            ) : [],
        ]);
    }

    /** Without a real cron job, staff visits run the payment housekeeping at most every 10 minutes. */
    private static function poorMansCron(): void
    {
        $last = (string) setting('cron.last_run', '');
        if ($last !== '' && strtotime($last) > time() - 600) {
            return;
        }
        try {
            PaymentService::cron('dashboard');
        } catch (\Throwable $e) {
            Logger::error('Cron from the dashboard failed', ['error' => $e->getMessage()]);
        }
    }
}
