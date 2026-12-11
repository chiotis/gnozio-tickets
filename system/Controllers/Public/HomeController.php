<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use App\Core\Request;
use App\Core\Response;
use App\Models\Event;

/** The installation home: the list of published events. */
final class HomeController
{
    public function index(Request $request): Response
    {
        $events = Event::published();
        return Response::view('public/home', [
            'pageTitle' => (string) setting('site.name', config('app.name')),
            'upcoming' => $events['upcoming'],
            'past' => $events['past'],
            'canonical' => absolute_url('/'),
        ], 'public');
    }
}
