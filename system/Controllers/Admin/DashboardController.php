<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Services\Update\ReleaseChecker;

final class DashboardController
{
    public function index(Request $request): Response
    {
        return Response::view('admin/dashboard', [
            'pageTitle' => t('admin.dashboard'),
            'active' => 'dashboard',
            // Cached answer only: the dashboard never waits for GitHub.
            'update' => Auth::hasRole('admin') ? ((new ReleaseChecker(STORAGE_PATH))->cached()['latest'] ?? null) : null,
        ]);
    }
}
