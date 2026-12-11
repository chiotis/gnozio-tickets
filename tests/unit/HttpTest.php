<?php

declare(strict_types=1);

use App\Core\App;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Request;
use App\Services\Install\Installer;

function http(string $method, string $path, array $post = [], array $query = []): \App\Core\Response
{
    return App::handle(new Request($method, $path, $query, $post, ['REMOTE_ADDR' => '127.0.0.1']));
}

function installed_app(): void
{
    (new Installer(STORAGE_PATH, CONTENT_PATH, BASE_PATH))->install(valid_install_input());
    Config::load(Config::localPath());
}

test('before install every page redirects to /install', function () {
    $res = http('GET', '/admin');
    assert_same(302, $res->status);
    assert_same('/install', $res->headers['Location']);
    assert_same(200, http('GET', '/install')->status);
});

test('health reports the version and 503 before install', function () {
    $res = http('GET', '/health');
    assert_same(503, $res->status);
    assert_contains('"version":"' . APP_VERSION . '"', $res->body);
});

test('the installer form posts, installs and sends to login', function () {
    $res = http('POST', '/install', valid_install_input() + ['_csrf' => Csrf::token()]);
    assert_same('/login', $res->headers['Location']);
    assert_true(Config::isInstalled());
});

test('the installer rejects a post without the csrf token', function () {
    $res = http('POST', '/install', valid_install_input());
    assert_same(302, $res->status);
    assert_false(Config::isInstalled());
});

test('after install /install is gone and health is ok', function () {
    installed_app();
    assert_same(404, http('GET', '/install')->status);
    $health = http('GET', '/health');
    assert_same(200, $health->status);
    assert_contains('"status":"ok"', $health->body);
});

test('admin requires sign-in and keeps the return address', function () {
    installed_app();
    $res = http('GET', '/admin/settings');
    assert_same('/login?next=%2Fadmin%2Fsettings', $res->headers['Location']);
});

test('staff sign in, see the dashboard and settings, and sign out', function () {
    installed_app();
    $res = http('POST', '/login', ['email' => 'admin@example.com', 'password' => 'a long enough password', '_csrf' => Csrf::token()]);
    assert_same('/admin', $res->headers['Location']);

    $dash = http('GET', '/admin');
    assert_same(200, $dash->status);
    assert_contains('Test Admin', $dash->body);

    foreach (['general', 'email', 'system'] as $tab) {
        $page = http('GET', '/admin/settings', [], ['tab' => $tab]);
        assert_same(200, $page->status, $tab);
    }

    $save = http('POST', '/admin/settings/general', [
        'site_name' => 'New Name', 'site_locale' => 'en', 'contact_email' => 'info@example.com', '_csrf' => Csrf::token(),
    ]);
    assert_same('/admin/settings?tab=general', $save->headers['Location']);
    assert_same('New Name', setting('site.name'));

    $out = http('POST', '/logout', ['_csrf' => Csrf::token()]);
    assert_same('/login', $out->headers['Location']);
    assert_same(302, http('GET', '/admin')->status);
});

test('invalid settings are not saved', function () {
    installed_app();
    http('POST', '/login', ['email' => 'admin@example.com', 'password' => 'a long enough password', '_csrf' => Csrf::token()]);
    http('POST', '/admin/settings/email', ['from_email' => 'nope', 'smtp_port' => 'abc', 'smtp_encryption' => 'tls', '_csrf' => Csrf::token()]);
    assert_same(null, setting('mail.from_email'));
    assert_true(isset($_SESSION['_errors']['from_email'], $_SESSION['_errors']['smtp_port']));
});

test('a buyer cannot open the admin', function () {
    installed_app();
    \App\Models\User::create('Buyer', 'buyer@example.com', 'a long enough password', 'buyer');
    $res = http('POST', '/login', ['email' => 'buyer@example.com', 'password' => 'a long enough password', '_csrf' => Csrf::token()]);
    assert_same('/', $res->headers['Location']);
    assert_same(403, http('GET', '/admin')->status);
});

test('a staff member cannot open settings', function () {
    installed_app();
    \App\Models\User::create('Staff', 'staff@example.com', 'a long enough password', 'staff');
    http('POST', '/login', ['email' => 'staff@example.com', 'password' => 'a long enough password', '_csrf' => Csrf::token()]);
    assert_same(200, http('GET', '/admin')->status);
    assert_same(403, http('GET', '/admin/settings')->status);
});

test('pages render in both languages', function () {
    installed_app();
    $_SESSION['locale'] = 'en';
    assert_contains('Sign in', http('GET', '/login')->body);
    $el = http('GET', '/login', [], ['lang' => 'el']);
    assert_contains('Σύνδεση', $el->body);
});

test('maintenance mode returns 503 but health still answers', function () {
    installed_app();
    touch(STORAGE_PATH . '/maintenance.flag');
    assert_same(503, http('GET', '/')->status);
    assert_same(200, http('GET', '/health')->status);
});
