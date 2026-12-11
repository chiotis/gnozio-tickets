<?php

declare(strict_types=1);

use App\Core\Database;
use App\Models\User;
use App\Services\Mail\Mailer;
use App\Services\Users\UserDirectory;

require_once __DIR__ . '/StaffBookingsTest.php';

function user_id(string $email): int
{
    return (int) Database::one('SELECT id FROM users WHERE email = ?', [$email])['id'];
}

test('users: admins list and search buyers and staff; staff cannot open the section', function () {
    $viva = viva_setup();
    paid_booking($viva, 'full');
    User::createBuyer('Giorgos Other', 'giorgos@example.com', null, 'el');
    $staff = as_staff('staff');
    assert_true(http('GET', '/admin/users')->status !== 200, 'staff are refused');
    assert_false(str_contains(http('GET', '/admin/bookings')->body, url('/admin/users')), 'no menu item for staff');

    post('/logout');
    sign_in_admin();
    $page = http('GET', '/admin/users')->body;
    foreach (['Maria Buyer', 'Giorgos Other', 'Stella Staff', 'admin@example.com', '€750'] as $text) {
        assert_contains($text, $page);
    }
    $buyers = http('GET', '/admin/users', [], ['type' => 'buyers'])->body;
    assert_contains('Maria Buyer', $buyers);
    assert_false(str_contains($buyers, 'Stella Staff'));
    $found = http('GET', '/admin/users', [], ['q' => 'giorg'])->body;
    assert_contains('Giorgos Other', $found);
    assert_false(str_contains($found, 'Maria Buyer'));
    assert_same(2, UserDirectory::search('', 'staff', 'all')['total'], 'the installer admin and Stella');
    assert_same($staff, (int) UserDirectory::search('stella')['rows'][0]['id']);
});

test('users: an account page shows the bookings and links to the booking panel', function () {
    $viva = viva_setup();
    $b = paid_booking($viva, 'full');
    as_staff('admin');
    $page = http('GET', '/admin/users/' . user_id('maria@example.com'))->body;
    assert_contains($b['ref'], $page);
    assert_contains('/admin/bookings?open=' . $b['id'], $page);
    assert_contains('tab=privacy&amp;email=maria%40example.com', $page);
    assert_same(404, http('GET', '/admin/users/9999')->status);
});

test('users: an invited staff member sets a password from the email and signs in to the admin', function () {
    installed_app();
    sign_in_admin();
    Mailer::fake();
    post('/admin/users', ['name' => 'Kostas Desk', 'email' => 'Kostas@Example.com', 'role' => 'staff', 'locale' => 'en']);
    $u = User::findByEmail('kostas@example.com');
    assert_same('staff', $u['role']);
    assert_same(null, $u['password_hash']);
    assert_same(['user_invite'], array_column(Mailer::sent(), 'template'));
    assert_same('kostas@example.com', Mailer::sent()[0]['to']);

    post('/admin/users', ['name' => 'Again', 'email' => 'kostas@example.com', 'role' => 'staff']);
    assert_same(1, (int) Database::one("SELECT COUNT(*) AS n FROM users WHERE email = 'kostas@example.com'")['n'], 'no duplicate');

    $link = last_email_link();
    post('/logout');
    $path = parse_url($link, PHP_URL_PATH);
    $res = post($path, ['password' => 'Kostas new password 2027']);
    assert_same('/admin', $res->headers['Location'] ?? '');
    assert_same(200, http('GET', '/admin/bookings')->status);
});

test('users: only a superadmin manages admins, and nobody changes their own account', function () {
    installed_app();
    $super = user_id('admin@example.com');
    $adminId = User::create('Anna Admin', 'anna@example.com', 'a long enough password', 'admin', 'en');
    $staffId = User::create('Stella Staff', 'stella@example.com', 'a long enough password', 'staff', 'en');
    post('/login', ['email' => 'anna@example.com', 'password' => 'a long enough password']);

    post('/admin/users', ['name' => 'X', 'email' => 'x@example.com', 'role' => 'admin']);
    assert_same(null, User::findByEmail('x@example.com'), 'an admin cannot create admins');
    post('/admin/users/' . $staffId, ['name' => 'Stella', 'role' => 'admin', 'locale' => 'en']);
    assert_same('staff', User::find($staffId)['role'], 'an admin cannot promote to admin');
    post('/admin/users/' . $staffId, ['name' => 'Stella S.', 'role' => 'checkin', 'locale' => 'el']);
    assert_same('checkin', User::find($staffId)['role']);
    assert_same('Stella S.', User::find($staffId)['name']);
    assert_same(404, post('/admin/users/' . $super . '/status', ['status' => 'disabled'])->status, 'an admin cannot touch the superadmin');
    assert_same(404, post('/admin/users/' . $adminId, ['name' => 'Anna', 'role' => 'superadmin'])->status, 'nor their own account');
    assert_same('active', User::find($super)['status']);

    post('/logout');
    sign_in_admin();
    post('/admin/users/' . $adminId, ['name' => 'Anna Admin', 'role' => 'staff', 'locale' => 'en']);
    assert_same('staff', User::find($adminId)['role'], 'a superadmin can demote an admin');
    assert_same(404, post('/admin/users/' . $super . '/status', ['status' => 'disabled'])->status, 'not even a superadmin disables themselves');
    assert_same(1, (int) Database::one("SELECT COUNT(*) AS n FROM audit_log WHERE entity = 'user' AND action = 'role_changed' AND entity_id = ?", [(string) $adminId])['n']);
});

test('users: a disabled account cannot sign in and loses its remember-me tokens', function () {
    installed_app();
    $id = User::createBuyer('Maria Buyer', 'maria@example.com', 'a long enough password', 'en');
    Database::query("INSERT INTO user_tokens (user_id, type, token_hash, expires_at, created_at) VALUES (?, 'remember', 'h', '2099-01-01T00:00:00Z', '2026-01-01T00:00:00Z')", [$id]);
    sign_in_admin();
    post('/admin/users/' . $id . '/status', ['status' => 'disabled']);
    assert_same('disabled', User::find($id)['status']);
    assert_same(0, (int) Database::one('SELECT COUNT(*) AS n FROM user_tokens WHERE user_id = ?', [$id])['n']);
    Mailer::fake();
    post('/admin/users/' . $id . '/password-link');
    assert_same([], Mailer::sent(), 'no link for a disabled account');

    post('/logout');
    post('/login', ['email' => 'maria@example.com', 'password' => 'a long enough password']);
    assert_same(302, http('GET', '/account')->status, 'sent back to sign in');

    sign_in_admin();
    post('/admin/users/' . $id . '/status', ['status' => 'active']);
    post('/admin/users/' . $id . '/password-link');
    assert_same(['password_reset'], array_column(Mailer::sent(), 'template'));
});
