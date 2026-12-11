<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/system/bootstrap.php';

App\Core\App::run();
