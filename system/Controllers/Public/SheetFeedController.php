<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use App\Core\Request;
use App\Core\Response;
use App\Models\Event;
use App\Models\SheetFeed;
use App\Services\Export\SheetFeedBuilder;

/**
 * GET /sheet/{token}: the bookings of one event for its Google Sheet (docs/GOOGLE_SHEET.md).
 * The token is the only credential. A wrong or switched-off token gets a plain 404, the same
 * as a page that does not exist.
 */
final class SheetFeedController
{
    public function show(Request $request, string $token): Response
    {
        $feed = SheetFeed::byToken($token);
        $event = $feed !== null ? Event::find((string) $feed['slug']) : null;
        if ($feed === null || $event === null) {
            return Response::json(['error' => 'not_found'], 404)
                ->withHeader('Cache-Control', 'no-store')
                ->withHeader('X-Robots-Tag', 'noindex');
        }
        SheetFeed::touch((int) $feed['event_id']);
        return Response::json(SheetFeedBuilder::build((string) $feed['slug'], tr($event['title']) ?: (string) $feed['slug']))
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Robots-Tag', 'noindex');
    }
}
