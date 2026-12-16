<?php

declare(strict_types=1);

namespace App\Services\Content;

/** Privacy-friendly embed URLs for videos and maps (hosts allowed in App\Core\Csp::FRAMES). */
final class Embed
{
    /** YouTube or Vimeo page URL → embed URL, or null when not recognised. */
    public static function video(string $url): ?string
    {
        if (preg_match('#^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|shorts/|embed/)|youtu\.be/)([A-Za-z0-9_-]{11})#', $url, $m)) {
            return 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?autoplay=1&rel=0';
        }
        if (preg_match('#^https?://(?:www\.)?(?:player\.)?vimeo\.com/(?:video/)?(\d+)#', $url, $m)) {
            return 'https://player.vimeo.com/video/' . $m[1] . '?autoplay=1&dnt=1';
        }
        return null;
    }

    /** True for a portrait video (a YouTube Short), which the event page shows in a 9:16 frame. */
    public static function isVertical(string $url): bool
    {
        return preg_match('#^https?://(?:www\.|m\.)?youtube\.com/shorts/[A-Za-z0-9_-]{11}#', $url) === 1;
    }

    /** OpenStreetMap embed around a point (no API key, no script). */
    public static function map(float $lat, float $lng, float $span = 0.01): string
    {
        $bbox = implode(',', array_map(static fn ($v) => sprintf('%.5F', $v), [$lng - $span * 1.6, $lat - $span, $lng + $span * 1.6, $lat + $span]));
        return 'https://www.openstreetmap.org/export/embed.html?bbox=' . $bbox . '&layer=mapnik&marker=' . sprintf('%.5F,%.5F', $lat, $lng);
    }

    /** Link that opens directions in the visitor's map app (Google Maps works on all phones). */
    public static function directions(?float $lat, ?float $lng, string $address): string
    {
        $q = $lat !== null && $lng !== null ? sprintf('%.6F,%.6F', $lat, $lng) : $address;
        return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($q);
    }
}
