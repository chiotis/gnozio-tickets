<?php

declare(strict_types=1);

/*
 * Zero-dependency test runner.
 *   php tests/run.php            run every tests/unit/*Test.php
 *   php tests/run.php Router     run only files or tests whose name contains "Router"
 *
 * A test file calls test('description', function () { ... }) and uses the assert_* helpers
 * from tests/lib.php. Exit code 0 when all pass, 1 otherwise.
 */

define('BASE_PATH', dirname(__DIR__));
define('TEST_TMP', sys_get_temp_dir() . '/gnozio-tests-' . getmypid());
define('STORAGE_PATH', TEST_TMP . '/storage');
define('CONTENT_PATH', TEST_TMP . '/content');

require BASE_PATH . '/system/bootstrap.php';
require __DIR__ . '/lib.php';

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$filter = $argv[1] ?? '';
$files = glob(__DIR__ . '/unit/*Test.php') ?: [];
sort($files);

$passed = 0;
$failed = [];
$start = microtime(true);

foreach ($files as $file) {
    $fileMatches = $filter === '' || stripos(basename($file), $filter) !== false;
    TestRegistry::$tests = [];
    require $file;
    foreach (TestRegistry::$tests as [$name, $fn]) {
        if (!$fileMatches && stripos($name, $filter) === false) {
            continue;
        }
        reset_test_state();
        try {
            $fn();
            $passed++;
            echo '.';
        } catch (Throwable $e) {
            $failed[] = sprintf("%s › %s\n    %s: %s\n    at %s:%d", basename($file, '.php'), $name,
                $e::class, $e->getMessage(), $e->getFile(), $e->getLine());
            echo 'F';
        }
    }
}

remove_dir(TEST_TMP);
echo "\n\n";
foreach ($failed as $i => $message) {
    echo ($i + 1) . ') ' . $message . "\n\n";
}
printf("%d passed, %d failed (%.2fs, PHP %s)\n", $passed, count($failed), microtime(true) - $start, PHP_VERSION);
exit($failed || $passed === 0 ? 1 : 0);
