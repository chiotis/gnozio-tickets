<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;

/** Public home. The events list replaces this placeholder in M1. */
final class HomeController
{
    public function index(Request $request): Response
    {
        return Response::view('public/home', [
            'pageTitle' => (string) setting('site.name', config('app.name')),
            'user' => Auth::user(),
        ], 'auth');
    }
}
