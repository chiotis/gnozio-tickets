<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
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
