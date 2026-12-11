<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use App\Core\App;
use App\Core\Request;
use App\Core\Response;
use App\Models\Event;

/** Serves uploaded images from storage/uploads (which is never web-accessible itself). */
final class MediaController
{
    private const TYPES = ['jpg' => 'image/jpeg', 'png' => 'image/png'];

    public function event(Request $request, string $slug, string $file): Response
    {
        if (!Event::isValidSlug($slug) || !preg_match('/^img-[a-f0-9]{10}(-(480|960|1600|og))?\.(jpg|png)$/', $file, $m)) {
            return App::notFound();
        }
        $path = Event::uploadsDir($slug) . '/' . $file;
        if (!is_file($path)) {
            return App::notFound();
        }
        $etag = '"' . substr(md5($file . filemtime($path) . filesize($path)), 0, 16) . '"';
        $headers = ['Content-Type' => self::TYPES[$m[3]], 'Cache-Control' => 'public, max-age=31536000, immutable', 'ETag' => $etag];
        if (($request->server['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
            return new Response('', 304, $headers);
        }
        return new Response((string) file_get_contents($path), 200, $headers);
    }
}
