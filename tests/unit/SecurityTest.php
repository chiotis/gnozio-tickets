<?php

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Database;
use App\Services\Mail\Mailer;

test('security: failed sign-ins from one address are limited across all emails', function () {
    installed_app();
    App\Core\Config::set(['auth' => ['max_attempts_per_ip' => 3] + (array) App\Core\Config::get('auth', [])]);
    foreach (['a@x.gr', 'b@x.gr', 'c@x.gr'] as $email) {
        assert_same(Auth::FAILED, Auth::attempt($email, 'nope nope nope', '10.0.0.9'));
    }
    assert_same(Auth::THROTTLED, Auth::attempt('admin@example.com', 'a long enough password', '10.0.0.9'), 'even with the right password');
    assert_same(Auth::OK, Auth::attempt('admin@example.com', 'a long enough password', '10.0.0.10'), 'other addresses are not affected');
});

test('security: sign-ups and reset requests are limited per address', function () {
    installed_app();
    for ($i = 0; $i < 10; $i++) {
        Auth::hit('127.0.0.1', '#register');
    }
    post('/register', ['name' => 'Spam', 'email' => 'spam@example.com', 'password' => 'a long enough password', 'terms' => '1']);
    assert_same(null, Database::one("SELECT id FROM users WHERE email = 'spam@example.com'"));

    for ($i = 0; $i < 20; $i++) {
        Auth::hit('127.0.0.1', '#forgot');
    }
    post('/forgot-password', ['email' => 'admin@example.com']);
    assert_same([], Mailer::sent(), 'no reset email once the address is over its limit');
    assert_false(Auth::ipThrottled('127.0.0.1'), 'markers do not count as failed sign-ins');
});
