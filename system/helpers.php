<?php

declare(strict_types=1);

use App\Core\Config;
use App\Core\Csrf;
use App\Core\Lang;
use App\Core\Request;
use App\Models\Setting;

/** Escape a value for HTML output. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Translate a key into the current locale, replacing :name placeholders. */
function t(string $key, array $params = []): string
{
    return Lang::get($key, $params);
}

/** Read a config value with dot notation, e.g. config('app.timezone'). */
function config(string $key, mixed $default = null): mixed
{
    return Config::get($key, $default);
}

/** Read a setting stored in the database (vendor-editable). */
function setting(string $key, mixed $default = null): mixed
{
    return Setting::get($key, $default);
}

/** Build a URL inside the installation, respecting a sub-folder install. */
function url(string $path = '/'): string
{
    return Request::basePath() . '/' . ltrim($path, '/');
}

/** URL of a file in public/assets, with the version as a cache buster. */
function asset(string $path): string
{
    return url('assets/' . ltrim($path, '/')) . '?v=' . rawurlencode(APP_VERSION);
}

function csrf_token(): string
{
    return Csrf::token();
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
}

/** Queue a toast for the next page view. Types: success, error, info, warning. */
function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

/** Return and clear queued toasts. */
function pull_flash(): array
{
    $messages = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $messages;
}

/** Previous form input, kept after a failed POST. */
function old(string $key, string $default = ''): string
{
    return (string) ($_SESSION['_old'][$key] ?? $default);
}

/** Format a UTC ISO 8601 string in the installation timezone. */
function format_datetime(?string $utc, string $format = 'd/m/Y H:i'): string
{
    if ($utc === null || $utc === '') {
        return '';
    }
    $tz = new DateTimeZone((string) config('app.timezone', 'Europe/Athens'));
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone($tz)->format($format);
}

/** Current time as a UTC ISO 8601 string, the storage format for all dates. */
function now_utc(): string
{
    return gmdate('Y-m-d\TH:i:s\Z');
}
