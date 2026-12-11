<?php

declare(strict_types=1);

/**
 * Routes. $router is provided by App::handle().
 * POST routes get the 'csrf' middleware automatically.
 *
 * @var App\Core\Router $router
 */

use App\Controllers\Admin\DashboardController;
use App\Controllers\Admin\SettingsController;
use App\Controllers\Public\AuthController;
use App\Controllers\Public\HomeController;
use App\Controllers\Public\InstallController;

$router->get('/install', [InstallController::class, 'show']);
$router->post('/install', [InstallController::class, 'store']);

$router->get('/', [HomeController::class, 'index']);

$router->get('/login', [AuthController::class, 'showLogin'], ['guest']);
$router->post('/login', [AuthController::class, 'login'], ['guest']);
$router->post('/logout', [AuthController::class, 'logout'], ['auth']);

$router->get('/admin', [DashboardController::class, 'index'], ['auth', 'role:checkin']);
$router->get('/admin/settings', [SettingsController::class, 'index'], ['auth', 'role:admin']);
$router->post('/admin/settings/{tab}', [SettingsController::class, 'update'], ['auth', 'role:admin']);
