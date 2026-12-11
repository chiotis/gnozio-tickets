<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Content-Security-Policy for every HTML response. Scripts only from our own origin; the one
 * inline <style> we need (an event's accent colour) carries a per-request nonce.
 * Maps and videos are embedded from the hosts listed in FRAMES, and only on event pages.
 */
final class Csp
{
    public const FRAMES = ['https://www.openstreetmap.org', 'https://www.youtube-nocookie.com', 'https://player.vimeo.com'];

    private static ?string $nonce = null;

    public static function nonce(): string
    {
        return self::$nonce ??= base64_encode(random_bytes(16));
    }

    public static function header(): string
    {
        return "default-src 'self'; img-src 'self' data:; script-src 'self'; style-src 'self' 'nonce-" . self::nonce() . "'; "
            . 'frame-src ' . implode(' ', self::FRAMES) . "; frame-ancestors 'none'; base-uri 'self'; form-action 'self' https://accounts.google.com";
    }

    public static function reset(): void
    {
        self::$nonce = null;
    }
}
