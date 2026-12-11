<?php

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Config;
use App\Core\Database;
use App\Core\Migrator;
use App\Models\Setting;

require __DIR__ . '/FakeViva.php';

final class TestRegistry
{
    /** @var list<array{string, callable}> */
    public static array $tests = [];
}

final class AssertionFailed extends RuntimeException
{
}

function test(string $name, callable $fn): void
{
    TestRegistry::$tests[] = [$name, $fn];
}

function assert_same(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new AssertionFailed(trim($message . ' expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)));
    }
}

function assert_true(mixed $actual, string $message = ''): void
{
    assert_same(true, $actual, $message);
}

function assert_false(mixed $actual, string $message = ''): void
{
    assert_same(false, $actual, $message);
}

function assert_contains(string $needle, string $haystack, string $message = ''): void
{
    if (!str_contains($haystack, $needle)) {
        throw new AssertionFailed(trim($message . " expected to find '{$needle}'"));
    }
}

/** @param class-string<Throwable> $class */
function assert_throws(string $class, callable $fn, string $message = ''): Throwable
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $class) {
            return $e;
        }
        throw new AssertionFailed(trim($message . " expected {$class}, got " . $e::class . ': ' . $e->getMessage()));
    }
    throw new AssertionFailed(trim($message . " expected {$class}, nothing was thrown"));
}

/** A fresh in-memory database with all migrations applied, set as the app database. */
function fresh_db(): PDO
{
    $pdo = Database::connect(':memory:');
    (new Migrator($pdo, SYSTEM_PATH . '/Migrations'))->migrate();
    Database::set($pdo);
    Setting::flush();
    return $pdo;
}

/** A new empty temporary directory under the run's temp folder. */
function temp_dir(string $name = 'dir'): string
{
    $dir = TEST_TMP . '/' . $name . '-' . bin2hex(random_bytes(4));
    mkdir($dir, 0775, true);
    return $dir;
}

/** Installer form input that passes validation. */
function valid_install_input(): array
{
    return [
        'site_name' => 'Island Dance Festival',
        'app_url' => 'https://tickets.example.com/',
        'timezone' => 'Europe/Athens',
        'locale' => 'el',
        'admin_name' => 'Test Admin',
        'admin_email' => 'admin@example.com',
        'admin_password' => 'a long enough password',
        'admin_password_confirm' => 'a long enough password',
    ];
}

function reset_test_state(): void
{
    Database::set(null);
    Setting::flush();
    Auth::reset();
    \App\Services\Mail\Mailer::fake();
    \App\Services\Http\HttpClient::fake(static fn () => throw new RuntimeException('Network is off in tests'));
    \App\Core\Csp::reset();
    \App\Core\Clock::freeze(null);
    Config::set(require SYSTEM_PATH . '/config.default.php');
    $_SESSION = [];
    remove_dir(STORAGE_PATH);
    remove_dir(CONTENT_PATH);
}

function remove_dir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($dir);
}

/** Run one request through the app (no web server). */
function http(string $method, string $path, array $post = [], array $query = [], array $cookies = [], array $server = []): \App\Core\Response
{
    \App\Core\Auth::reset();
    return \App\Core\App::handle(new \App\Core\Request($method, $path, $query, $post, $server + ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'tickets.test'], $cookies));
}

/** A request with a raw body and no session token, as a webhook arrives. */
function http_raw(string $method, string $path, string $body): \App\Core\Response
{
    \App\Core\Auth::reset();
    return \App\Core\App::handle(new \App\Core\Request($method, $path, [], [], ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'tickets.test'], [], [], $body));
}

/** A POST with the session's CSRF token. */
function post(string $path, array $data = []): \App\Core\Response
{
    return http('POST', $path, $data + ['_csrf' => \App\Core\Csrf::token()]);
}

function installed_app(): void
{
    (new \App\Services\Install\Installer(STORAGE_PATH, CONTENT_PATH, BASE_PATH))->install(valid_install_input());
    Config::load(Config::localPath());
}

function sign_in_admin(): void
{
    post('/login', ['email' => 'admin@example.com', 'password' => 'a long enough password']);
}

/** The first link in the last captured email. */
function last_email_link(): string
{
    $sent = \App\Services\Mail\Mailer::sent();
    $last = end($sent);
    preg_match('#href="([^"]+)"#', $last['html'] ?? '', $m);
    return html_entity_decode($m[1] ?? '');
}

/** A sample event saved to content/events. */
function sample_event(array $overrides = []): array
{
    $event = array_replace(\App\Models\Event::defaults(), [
        'slug' => 'island-fest',
        'title' => ['el' => 'Φεστιβάλ Νησιού', 'en' => 'Island Fest'],
        'summary' => ['el' => 'Πέντε μέρες χορού.', 'en' => 'Five days of dance.'],
        'status' => 'published',
        'starts_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 30 * 86400),
        'ends_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 35 * 86400),
        'from_price_cents' => 9500,
        'locations' => [['name' => ['el' => 'Παραλία', 'en' => 'Beach'], 'address' => ['el' => 'Νάξος', 'en' => 'Naxos'], 'lat' => 37.1, 'lng' => 25.4]],
        'body' => \App\Models\Event::buildBody(['el' => 'Καλώς ήρθατε **όλοι**.', 'en' => 'Welcome **all**.']),
    ], $overrides);
    \App\Models\Event::save($event);
    return \App\Models\Event::find($event['slug']);
}
