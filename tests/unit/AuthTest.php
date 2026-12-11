<?php

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Database;
use App\Models\User;

test('signs in with the right password and records the login', function () {
    fresh_db();
    $id = User::create('Maria', 'Maria@Example.com', 'correct horse battery', 'admin');
    assert_same(Auth::OK, Auth::attempt('maria@example.com', 'correct horse battery', '1.1.1.1'));
    assert_same($id, (int) Auth::user()['id']);
    assert_true(User::find($id)['last_login_at'] !== null);
});

test('stores passwords hashed, never in plain text', function () {
    fresh_db();
    $id = User::create('A', 'a@example.com', 'correct horse battery', 'staff');
    $hash = User::find($id)['password_hash'];
    assert_false(str_contains($hash, 'correct horse'));
    assert_true(password_verify('correct horse battery', $hash));
});

test('rejects a wrong password, an unknown email and a disabled user', function () {
    fresh_db();
    $id = User::create('A', 'a@example.com', 'correct horse battery', 'staff');
    assert_same(Auth::FAILED, Auth::attempt('a@example.com', 'wrong password!', '1.1.1.1'));
    assert_same(Auth::FAILED, Auth::attempt('nobody@example.com', 'correct horse battery', '1.1.1.1'));
    Database::query("UPDATE users SET status = 'disabled' WHERE id = ?", [$id]);
    assert_same(Auth::FAILED, Auth::attempt('a@example.com', 'correct horse battery', '1.1.1.1'));
    assert_false(Auth::check());
});

test('throttles after 5 failures per email and IP', function () {
    fresh_db();
    User::create('A', 'a@example.com', 'correct horse battery', 'staff');
    for ($i = 0; $i < 5; $i++) {
        assert_same(Auth::FAILED, Auth::attempt('a@example.com', 'wrong', '2.2.2.2'));
    }
    assert_same(Auth::THROTTLED, Auth::attempt('a@example.com', 'correct horse battery', '2.2.2.2'));
    assert_same(Auth::OK, Auth::attempt('a@example.com', 'correct horse battery', '3.3.3.3'), 'other IP is not blocked');
});

test('old failures outside the window do not count', function () {
    fresh_db();
    User::create('A', 'a@example.com', 'correct horse battery', 'staff');
    $old = gmdate('Y-m-d\TH:i:s\Z', time() - 16 * 60);
    for ($i = 0; $i < 5; $i++) {
        Database::query('INSERT INTO login_attempts (email, ip, created_at) VALUES (?, ?, ?)', ['a@example.com', '2.2.2.2', $old]);
    }
    assert_same(Auth::OK, Auth::attempt('a@example.com', 'correct horse battery', '2.2.2.2'));
});

test('role hierarchy', function () {
    assert_true(Auth::roleAtLeast('superadmin', 'admin'));
    assert_true(Auth::roleAtLeast('staff', 'checkin'));
    assert_false(Auth::roleAtLeast('staff', 'admin'));
    assert_false(Auth::roleAtLeast('buyer', 'checkin'));
    assert_false(Auth::roleAtLeast('buyer', 'nonsense'));
    assert_false(Auth::isStaff(['role' => 'buyer']));
    assert_true(Auth::isStaff(['role' => 'checkin']));
});

test('user creation validates input', function () {
    fresh_db();
    assert_throws(InvalidArgumentException::class, fn () => User::create('A', 'not-an-email', 'long enough pw', 'staff'));
    assert_throws(InvalidArgumentException::class, fn () => User::create('A', 'a@example.com', 'short', 'staff'));
    assert_throws(InvalidArgumentException::class, fn () => User::create('A', 'a@example.com', 'long enough pw', 'king'));
});

test('logout clears the user', function () {
    fresh_db();
    User::create('A', 'a@example.com', 'correct horse battery', 'staff');
    Auth::attempt('a@example.com', 'correct horse battery', '1.1.1.1');
    Auth::logout();
    assert_false(Auth::check());
});
