<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;

final class DashboardController
{
    public function index(Request $request): Response
    {
        return Response::view('admin/dashboard', [
            'pageTitle' => t('admin.dashboard'),
            'active' => 'dashboard',
        ]);
    }
}
