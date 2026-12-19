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

/** An email text (Settings → Email templates): the admin's wording if set, else t(). */
function mail_text(string $key, array $params = []): string
{
    return \App\Services\Mail\EmailTexts::get($key, $params);
}

/** mail_text() escaped for an email body, line breaks kept. */
function mail_html(string $key, array $params = []): string
{
    return nl2br(e(mail_text($key, $params)), false);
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

/** Absolute URL for emails, Open Graph tags and redirects to other sites (app.url, else this request). */
function absolute_url(string $path = '/'): string
{
    $base = rtrim((string) config('app.url', ''), '/');
    if ($base === '') {
        $base = (Request::$current?->origin() ?? 'http://localhost') . Request::basePath();
    }
    return $base . '/' . ltrim($path, '/');
}

/**
 * The configured app.url when its host is not the one this page was opened on (e.g. after the
 * site moved to a new domain); null when they match or app.url is empty. Links in emails,
 * payment returns, sign-in callbacks and the update health check all use app.url.
 */
function app_url_mismatch(): ?string
{
    $url = rtrim((string) config('app.url', ''), '/');
    $host = strtolower((string) (Request::$current?->server['HTTP_HOST'] ?? ''));
    if ($url === '' || $host === '') {
        return null;
    }
    $configured = strtolower((string) parse_url($url, PHP_URL_HOST));
    $port = parse_url($url, PHP_URL_PORT);
    $configured .= $port ? ':' . $port : '';
    return $configured === $host || $configured === preg_replace('/:(80|443)$/', '', $host) ? null : $url;
}

/**
 * Pick the current language from a translatable value: a plain string, or a map like
 * ['el' => '...', 'en' => '...']. Falls back to the other language, then to ''.
 */
function tr(mixed $value): string
{
    if (is_array($value)) {
        $locale = Lang::locale();
        foreach (array_merge([$locale], array_keys(Lang::AVAILABLE)) as $code) {
            if (isset($value[$code]) && is_scalar($value[$code]) && trim((string) $value[$code]) !== '') {
                return (string) $value[$code];
            }
        }
        return '';
    }
    return is_scalar($value) ? (string) $value : '';
}

/** Format integer cents as money in the current language, e.g. 9500 EUR → "95 €" / "€95". */
function money(int $cents, string $currency = 'EUR'): string
{
    $amount = $cents / 100;
    $decimals = $cents % 100 === 0 ? 0 : 2;
    $symbol = ['EUR' => '€', 'USD' => '$', 'GBP' => '£'][$currency] ?? $currency;
    if (Lang::locale() === 'el') {
        return number_format($amount, $decimals, ',', '.') . ' ' . $symbol;
    }
    return $symbol . number_format($amount, $decimals, '.', ',');
}

/** A UTC time as a DateTimeImmutable in the given (or installation) timezone. */
function local_time(string $utc, ?string $tz = null): DateTimeImmutable
{
    $tz = new DateTimeZone($tz ?: (string) config('app.timezone', 'Europe/Athens'));
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone($tz);
}

/** "20 June 2027" / "20 Ιουνίου 2027" (month names from the language files, no intl needed). */
function format_day(DateTimeImmutable $date, bool $weekday = false, bool $year = true): string
{
    $months = explode(',', t('date.months'));
    $text = $date->format('j') . ' ' . ($months[(int) $date->format('n') - 1] ?? $date->format('F')) . ($year ? ' ' . $date->format('Y') : '');
    if ($weekday) {
        $days = explode(',', t('date.weekdays'));
        $text = ($days[(int) $date->format('w')] ?? $date->format('l')) . ' ' . $text;
    }
    return $text;
}

/** Calendar days without a time zone, "2027-06-11" to "2027-06-13": "11–13 June 2027". */
function format_days(string $from, ?string $to = null): string
{
    $utc = static fn (string $d): string => substr($d, 0, 10) . 'T00:00:00Z';
    return format_date_range($utc($from), $to !== null && $to !== '' ? $utc($to) : null, 'UTC');
}

/** Human date range of an event: "20–25 June 2027", "28 June – 2 July 2027", "20 June 2027, 18:00". */
function format_date_range(?string $startUtc, ?string $endUtc, ?string $tz = null): string
{
    if (!$startUtc) {
        return '';
    }
    $start = local_time($startUtc, $tz);
    $end = $endUtc ? local_time($endUtc, $tz) : null;
    if ($end === null || $start->format('Y-m-d') === $end->format('Y-m-d')) {
        $time = $start->format('H:i') !== '00:00' ? ', ' . $start->format('H:i') . ($end && $end > $start ? '–' . $end->format('H:i') : '') : '';
        return format_day($start) . $time;
    }
    if ($start->format('Y-m') === $end->format('Y-m')) {
        return $start->format('j') . '–' . format_day($end);
    }
    if ($start->format('Y') === $end->format('Y')) {
        return format_day($start, false, false) . ' – ' . format_day($end);
    }
    return format_day($start) . ' – ' . format_day($end);
}
