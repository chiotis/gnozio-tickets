<?php

declare(strict_types=1);

/*
 * Loaded by public/index.php, bin/console and tests/run.php.
 * Defines paths, the autoloader and the global helpers. It does not handle a request.
 */

defined('BASE_PATH') || define('BASE_PATH', dirname(__DIR__));
define('SYSTEM_PATH', BASE_PATH . '/system');
defined('STORAGE_PATH') || define('STORAGE_PATH', BASE_PATH . '/storage');
defined('CONTENT_PATH') || define('CONTENT_PATH', BASE_PATH . '/content');
define('APP_VERSION', trim((string) @file_get_contents(BASE_PATH . '/VERSION')) ?: '0.0.0');
define('MIN_PHP', '8.2.0');

// All dates are stored in UTC; views convert to the installation timezone.
date_default_timezone_set('UTC');

// App\Core\Router -> system/Core/Router.php
spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }
    $file = SYSTEM_PATH . '/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require SYSTEM_PATH . '/helpers.php';
