<?php

declare(strict_types=1);

namespace App\Core;

/** File sessions in storage/sessions with safe cookie settings. */
final class Session
{
    public static function start(bool $secure): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        if (PHP_SAPI === 'cli') {
            $_SESSION ??= []; // console and tests: an in-memory session
            return;
        }
        $dir = STORAGE_PATH . '/sessions';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        if (is_dir($dir) && is_writable($dir)) {
            session_save_path($dir);
        }
        $lifetime = (int) Config::get('session.lifetime', 7200);
        ini_set('session.gc_maxlifetime', (string) $lifetime);
        ini_set('session.use_strict_mode', '1');
        session_name((string) Config::get('session.name', 'gt_session'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => Request::basePath() === '' ? '/' : Request::basePath() . '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    /** New session id, e.g. after login, to prevent session fixation. */
    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }
}
