<?php

declare(strict_types=1);

// PHP's built-in dev server (php -S ... public/index.php): let it serve real files itself.
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}
if (PHP_SAPI === 'cli-server') {
    $_SERVER['SCRIPT_NAME'] = '/index.php'; // the dev server reports the requested path here for dotted URLs
}

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/system/bootstrap.php';

App\Core\App::run();
