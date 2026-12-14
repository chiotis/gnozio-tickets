<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\App;
use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Models\EmailLog;

/**
 * The stored copy of a sent email, shown inside a sandboxed iframe in the email preview panel.
 * Emails of a booking: staff. Other emails (sign-in links, invitations, tests): admins only.
 */
final class EmailsController
{
    /** The page may only be framed by us, runs no script and loads nothing but its own styles and images. */
    public const PREVIEW_CSP = "default-src 'none'; style-src 'unsafe-inline'; img-src 'self' https: data:; "
        . "frame-ancestors 'self'; form-action 'none'; base-uri 'none'";

    public function preview(Request $request, string $id): Response
    {
        $row = ctype_digit($id) ? EmailLog::find((int) $id) : null;
        if ($row === null || ($row['booking_id'] === null && !Auth::hasRole('admin'))) {
            return App::notFound();
        }
        $html = $row['html'] ?? null;
        if ($html === null || $html === '') {
            $html = '<!DOCTYPE html><html><body style="font-family:sans-serif;color:#6b7280;padding:24px;font-size:14px;">'
                . e(t('emails.preview_missing')) . '</body></html>';
        }
        // Links open in a new tab instead of inside the panel.
        $html = preg_replace('/<head([^>]*)>/i', '<head$1><base target="_blank">', $html, 1) ?? $html;
        $response = Response::html($html);
        $response->headers['Content-Security-Policy'] = self::PREVIEW_CSP;
        $response->headers['X-Frame-Options'] = 'SAMEORIGIN';
        return $response;
    }
}
