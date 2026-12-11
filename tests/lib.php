<?php

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Config;
use App\Core\Database;
use App\Core\Migrator;
use App\Models\Setting;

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
