<?php

declare(strict_types=1);

use App\Controllers\Public\AuthController;
use App\Core\Request;

test('base path at the domain root is empty', function () {
    assert_same('', Request::detectBasePath('/index.php', '/admin'));
});

test('base path in a sub-folder', function () {
    assert_same('/tickets', Request::detectBasePath('/tickets/public/index.php', '/tickets/admin'));
    assert_same('/tickets', Request::detectBasePath('/tickets/index.php', '/tickets/login'));
});

test('base path hides /public when the root .htaccess forwards into it', function () {
    assert_same('', Request::detectBasePath('/public/index.php', '/login'));
});

test('paths are normalised', function () {
    assert_same('/', Request::normalise(''));
    assert_same('/admin/settings', Request::normalise('//admin///settings/'));
});

test('only same-site next values are accepted after login', function () {
    assert_same('/e/naxos/book', AuthController::safeNext('/e/naxos/book'));
    assert_same('/e/x?step=2', AuthController::safeNext('/e/x?step=2'));
    foreach (['https://evil.example', '//evil.example', '/\\evil.example', 'admin', "/a\r\nLocation: x", ''] as $bad) {
        assert_same('', AuthController::safeNext($bad), $bad);
    }
});
