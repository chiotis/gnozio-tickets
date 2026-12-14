<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Content-Security-Policy for every HTML response. Scripts only from our own origin; the one
 * inline <style> we need (an event's accent colour) carries a per-request nonce.
 * Maps and videos are embedded from the hosts listed in FRAMES, and only on event pages; our own
 * frames are the admin's email previews (EmailsController sends those with their own policy).
 */
final class Csp
{
    /** "Continue to payment" posts a form whose answer redirects to Viva's checkout page. */
    public const FORM_TARGETS = ['https://accounts.google.com', 'https://www.vivapayments.com', 'https://demo.vivapayments.com'];

    public const FRAMES = ['https://www.openstreetmap.org', 'https://www.youtube-nocookie.com', 'https://player.vimeo.com'];

    private static ?string $nonce = null;

    public static function nonce(): string
    {
        return self::$nonce ??= base64_encode(random_bytes(16));
    }

    public static function header(): string
    {
        return "default-src 'self'; img-src 'self' data:; script-src 'self'; style-src 'self' 'nonce-" . self::nonce() . "'; "
            . "frame-src 'self' " . implode(' ', self::FRAMES) . "; frame-ancestors 'none'; base-uri 'self'; form-action 'self' " . implode(' ', self::FORM_TARGETS) . self::fakeViva();
    }

    /** The fake Viva of local development, when configured. */
    private static function fakeViva(): string
    {
        $fake = (string) Config::get('viva.fake_base', '');
        return preg_match('#^https?://[^/\s;\']+#', $fake, $m) ? ' ' . $m[0] : '';
    }

    public static function reset(): void
    {
        self::$nonce = null;
    }
}
