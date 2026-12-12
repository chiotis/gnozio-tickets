<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\Setting;

/** Handles one web request: setup, install check, routing, middleware, errors. */
final class App
{
    /** Old form input as it was when this request started (see run()). */
    private static mixed $oldBefore = null;

    public static function run(): void
    {
        $request = Request::fromGlobals();
        Config::load(Config::localPath());
        self::registerErrorHandler();

        try {
            $response = self::handle($request);
        } catch (\Throwable $e) {
            $response = self::errorResponse($e, $request);
        }
        self::securityHeaders($response);
        $response->send();
        // Old input lives for one more request: the page after a redirect shows it, then it goes.
        if (($_SESSION['_old'] ?? null) === self::$oldBefore) {
            unset($_SESSION['_old']);
        }
    }

    public static function handle(Request $request): Response
    {
        $installed = Config::isInstalled();

        if ($request->path === '/health') {
            return self::health($installed);
        }
        if (self::inMaintenance()) {
            return Response::html(View::render('errors/maintenance', [], 'auth'), 503)->withHeader('Retry-After', '120');
        }

        Session::start($request->isSecure());
        self::$oldBefore = $_SESSION['_old'] ?? null;
        self::setLocale($request, $installed);

        if (!$installed && !str_starts_with($request->path, '/install')) {
            return Response::redirect('/install');
        }
        if ($installed && str_starts_with($request->path, '/install')) {
            return self::notFound();
        }

        $remember = $installed ? self::rememberedLogin($request) : null;
        $response = self::dispatch($request);
        if ($remember !== null) {
            $response->withCookie(Auth::REMEMBER_COOKIE, $remember, time() + Auth::REMEMBER_DAYS * 86400);
        }
        return $response;
    }

    /** Sign in from a "remember me" cookie when there is no session; returns the rotated token. */
    private static function rememberedLogin(Request $request): ?string
    {
        $token = $request->cookie(Auth::REMEMBER_COOKIE);
        if ($token === null || $token === '' || Auth::check()) {
            return null;
        }
        return Auth::loginWithRememberToken($token) ?? '';
    }

    private static function dispatch(Request $request): Response
    {
        $router = new Router();
        require SYSTEM_PATH . '/routes.php';

        $match = $router->match($request->method, $request->path);
        if ($match['status'] === 404) {
            return self::notFound();
        }
        if ($match['status'] === 405) {
            return Response::html(View::render('errors/error', ['code' => 405, 'message' => t('errors.405')], 'auth'), 405);
        }

        $blocked = self::runMiddleware($match['route']['middleware'], $request);
        if ($blocked !== null) {
            return $blocked;
        }

        [$class, $method] = $match['route']['handler'];
        return (new $class())->$method($request, ...array_values($match['params']));
    }

    private static function runMiddleware(array $middleware, Request $request): ?Response
    {
        foreach ($middleware as $name) {
            [$name, $arg] = array_pad(explode(':', $name, 2), 2, null);
            switch ($name) {
                case 'csrf':
                    $token = $request->post['_csrf'] ?? ($request->server['HTTP_X_CSRF_TOKEN'] ?? null);
                    if (!Csrf::verify(is_string($token) ? $token : null)) {
                        flash('error', t('errors.csrf'));
                        return Response::redirect($request->path);
                    }
                    break;
                case 'guest':
                    if (Auth::check()) {
                        $next = \App\Controllers\Public\AuthController::safeNext($request->string('next'));
                        return Response::redirect($next ?: (Auth::isStaff(Auth::user()) ? '/admin' : '/'));
                    }
                    break;
                case 'auth':
                    if (!Auth::check()) {
                        return Response::redirect('/login?next=' . rawurlencode($request->path));
                    }
                    break;
                case 'role':
                    if (!Auth::hasRole((string) $arg)) {
                        return Response::html(View::render('errors/error', ['code' => 403, 'message' => t('errors.403')], 'auth'), 403);
                    }
                    break;
                default:
                    throw new \LogicException('Unknown middleware: ' . $name);
            }
        }
        return null;
    }

    /** ?lang= switches and remembers; otherwise session, then the user's or site's default. */
    private static function setLocale(Request $request, bool $installed): void
    {
        $requested = $request->query['lang'] ?? null;
        if (is_string($requested) && Lang::isAvailable($requested)) {
            $_SESSION['locale'] = $requested;
        }
        $default = $installed ? (string) Setting::get('site.locale', Config::get('app.locale', 'en')) : 'en';
        Lang::setLocale((string) ($_SESSION['locale'] ?? $default));
    }

    /**
     * Maintenance mode is on while an update runs. A flag older than 30 minutes is left over
     * from an update that was killed (time limit, server restart), so it is removed.
     */
    public static function inMaintenance(): bool
    {
        $flag = STORAGE_PATH . '/maintenance.flag';
        if (!is_file($flag)) {
            return false;
        }
        if ((int) filemtime($flag) < time() - 1800) {
            Logger::error('Removed a stale maintenance flag');
            unlink($flag);
            return false;
        }
        return true;
    }

    private static function health(bool $installed): Response
    {
        $db = false;
        if ($installed) {
            try {
                $db = Database::one('SELECT 1 AS ok') !== null;
            } catch (\Throwable) {
                $db = false;
            }
        }
        $ok = $installed && $db;
        return Response::json([
            'status' => $ok ? 'ok' : 'error',
            'version' => APP_VERSION,
            'installed' => $installed,
            'database' => $db,
        ], $ok ? 200 : 503);
    }

    public static function notFound(): Response
    {
        return Response::html(View::render('errors/error', ['code' => 404, 'message' => t('errors.404')], 'auth'), 404);
    }

    private static function errorResponse(\Throwable $e, Request $request): Response
    {
        Logger::error($e->getMessage(), ['file' => $e->getFile() . ':' . $e->getLine(), 'path' => $request->path]);
        $message = Config::get('app.debug') ? $e::class . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() : t('errors.500');
        if ($request->wantsJson()) {
            return Response::json(['error' => $message], 500);
        }
        try {
            return Response::html(View::render('errors/error', ['code' => 500, 'message' => $message], 'auth'), 500);
        } catch (\Throwable) {
            return Response::html('<h1>500</h1><p>' . e($message) . '</p>', 500);
        }
    }

    private static function registerErrorHandler(): void
    {
        ini_set('display_errors', Config::get('app.debug') ? '1' : '0');
        error_reporting(E_ALL);
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });
    }

    private static function securityHeaders(Response $response): void
    {
        $response->headers += [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Content-Security-Policy' => Csp::header(),
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(self), microphone=(), geolocation=(), payment=(), usb=()',
        ];
        if (Request::$current?->isSecure()) {
            $response->headers += ['Strict-Transport-Security' => 'max-age=15552000'];
        }
        // Pages with personal data must not stay in shared caches or the back-button cache.
        if (isset($_SESSION['user_id']) && !isset($response->headers['Cache-Control'])) {
            $response->headers['Cache-Control'] = 'private, no-store';
        }
    }
}
