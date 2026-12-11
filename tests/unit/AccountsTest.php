<?php

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Database;
use App\Models\User;
use App\Models\UserToken;
use App\Services\Auth\PasswordPolicy;
use App\Services\Mail\Mailer;

function register(array $overrides = []): \App\Core\Response
{
    return post('/register', $overrides + ['name' => 'Eleni', 'email' => 'eleni@example.com', 'password' => 'dance all night long', 'terms' => '1']);
}

test('password policy: length, common passwords and the email itself', function () {
    assert_same('validation.password_length', PasswordPolicy::check('short'));
    assert_same('validation.password_common', PasswordPolicy::check('1234567890'));
    assert_same('validation.password_common', PasswordPolicy::check('Password123'));
    assert_same('validation.password_common', PasswordPolicy::check('aaaaaaaaaaaa'));
    assert_same('validation.password_common', PasswordPolicy::check('eleni@example.com', 'eleni@example.com'));
    assert_same(null, PasswordPolicy::check('dance all night long', 'eleni@example.com'));
});

test('sign-up creates a buyer, signs in, records consent and sends a verify email', function () {
    installed_app();
    $res = register(['next' => '/e/island-fest/book']);
    assert_same('/e/island-fest/book', $res->headers['Location']);
    $user = User::findByEmail('eleni@example.com');
    assert_same('buyer', $user['role']);
    assert_same(null, $user['email_verified_at']);
    assert_true($user['terms_accepted_at'] !== null);
    assert_same((int) $user['id'], (int) Auth::user()['id']);

    $sent = Mailer::sent();
    assert_same(1, count($sent));
    assert_same('eleni@example.com', $sent[0]['to']);
    assert_same('account_verify', $sent[0]['template']);
    assert_contains('https://tickets.example.com/verify-email/', last_email_link());
    assert_same('sent', Database::one('SELECT status FROM email_log')['status']);
});

test('sign-up validates name, email, password, terms and duplicates', function () {
    installed_app();
    $res = register(['name' => '', 'email' => 'nope', 'password' => 'short', 'terms' => '']);
    assert_same(422, $res->status);
    assert_same(null, User::findByEmail('nope'));
    register();
    Auth::logout();
    $dup = register(['email' => 'ELENI@example.com']);
    assert_same(422, $dup->status);
    assert_contains(e(t('auth.email_taken')), $dup->body);
});

test('the verification link confirms the email once', function () {
    installed_app();
    register();
    $path = parse_url(last_email_link(), PHP_URL_PATH);
    assert_same('/account', http('GET', $path)->headers['Location']);
    assert_true(User::findByEmail('eleni@example.com')['email_verified_at'] !== null);
    http('GET', $path);
    assert_same('error', end($_SESSION['_flash'])['type'], 'a used link is refused');
});

test('an expired verification link is refused', function () {
    installed_app();
    register();
    $path = parse_url(last_email_link(), PHP_URL_PATH);
    Database::query("UPDATE user_tokens SET expires_at = '2000-01-01T00:00:00Z'");
    http('GET', $path);
    assert_same(null, User::findByEmail('eleni@example.com')['email_verified_at']);
});

test('resending the verification email is limited to 3 per hour', function () {
    installed_app();
    register();
    post('/account/verify');
    post('/account/verify');
    post('/account/verify');
    assert_same(3, count(Mailer::sent()));
});

test('password reset: same answer for unknown emails, link works once', function () {
    installed_app();
    User::createBuyer('Nikos', 'nikos@example.com', 'old password is long', 'el');

    assert_same('/login', post('/forgot-password', ['email' => 'nobody@example.com'])->headers['Location']);
    assert_same(0, count(Mailer::sent()));

    post('/forgot-password', ['email' => 'nikos@example.com']);
    assert_same('password_reset', Mailer::sent()[0]['template']);
    $path = parse_url(last_email_link(), PHP_URL_PATH);
    assert_same(200, http('GET', $path)->status);

    assert_same(422, post($path, ['password' => '123'])->status, 'weak password refused');
    $res = post($path, ['password' => 'a brand new password']);
    assert_same('/', $res->headers['Location']);
    assert_true(Auth::check());
    assert_same(Auth::OK, Auth::attempt('nikos@example.com', 'a brand new password', '9.9.9.9'));
    assert_true(User::findByEmail('nikos@example.com')['email_verified_at'] !== null);

    assert_same('/forgot-password', http('GET', $path)->headers['Location'], 'link is single use');
});

test('password reset links expire after an hour and are throttled', function () {
    installed_app();
    User::createBuyer('Nikos', 'nikos@example.com', 'old password is long', 'el');
    for ($i = 0; $i < 5; $i++) {
        post('/forgot-password', ['email' => 'nikos@example.com']);
    }
    assert_same(3, count(Mailer::sent()));
    $path = parse_url(last_email_link(), PHP_URL_PATH);
    Database::query("UPDATE user_tokens SET expires_at = '2000-01-01T00:00:00Z'");
    assert_same('/forgot-password', http('GET', $path)->headers['Location']);
});

test('remember me signs in without a session, rotates the token, and logout forgets it', function () {
    installed_app();
    User::createBuyer('Nikos', 'nikos@example.com', 'old password is long', 'el');
    $res = post('/login', ['email' => 'nikos@example.com', 'password' => 'old password is long', 'remember' => '1']);
    $token = $res->cookies[Auth::REMEMBER_COOKIE]['value'];
    assert_same(64, strlen($token));

    $_SESSION = []; // browser closed
    $res = http('GET', '/account', [], [], [Auth::REMEMBER_COOKIE => $token]);
    assert_same(200, $res->status);
    $rotated = $res->cookies[Auth::REMEMBER_COOKIE]['value'];
    assert_true($rotated !== $token);

    $_SESSION = [];
    $res = http('GET', '/account', [], [], [Auth::REMEMBER_COOKIE => $token]);
    assert_same(302, $res->status, 'the old token no longer works');
    assert_same('', $res->cookies[Auth::REMEMBER_COOKIE]['value'], 'and its cookie is cleared');

    $_SESSION = [];
    http('GET', '/account', [], [], [Auth::REMEMBER_COOKIE => $rotated]);
    post('/logout');
    assert_same(0, (int) Database::one("SELECT COUNT(*) AS n FROM user_tokens WHERE type = 'remember'")['n']);
});

test('tokens are stored hashed', function () {
    fresh_db();
    $id = User::createBuyer('A', 'a@example.com', 'long enough password', 'el');
    $raw = UserToken::create($id, 'verify', 60);
    $row = Database::one('SELECT token_hash FROM user_tokens');
    assert_same(hash('sha256', $raw), $row['token_hash']);
    assert_true(UserToken::findValid('reset', $raw) === null, 'type must match');
});

test('account page: profile and password changes', function () {
    installed_app();
    register();
    assert_contains('eleni@example.com', http('GET', '/account')->body);
    post('/account/profile', ['name' => 'Eleni P.', 'phone' => '+30 690 000 0000', 'locale' => 'en']);
    $user = User::findByEmail('eleni@example.com');
    assert_same('Eleni P.', $user['name']);
    assert_same('en', $user['locale']);

    post('/account/password', ['current_password' => 'wrong one here', 'password' => 'another long password']);
    assert_true(isset($_SESSION['_errors']['current_password']));
    post('/account/password', ['current_password' => 'dance all night long', 'password' => 'another long password']);
    assert_same(Auth::OK, Auth::attempt('eleni@example.com', 'another long password', '8.8.8.8'));
});

test('booking needs sign-in and returns to the booking page after login', function () {
    installed_app();
    sample_event();
    $res = http('GET', '/e/island-fest/book');
    assert_same('/login?next=%2Fe%2Fisland-fest%2Fbook', $res->headers['Location']);

    $login = http('GET', '/login', [], ['next' => '/e/island-fest/book']);
    assert_contains('Φεστιβάλ Νησιού', $login->body, 'the login page shows the event');

    User::createBuyer('Nikos', 'nikos@example.com', 'old password is long', 'el');
    $res = post('/login', ['email' => 'nikos@example.com', 'password' => 'old password is long', 'next' => '/e/island-fest/book']);
    assert_same('/e/island-fest/book', $res->headers['Location']);
    $page = http('GET', '/e/island-fest/book');
    assert_same(200, $page->status);
    assert_contains('Οι κρατήσεις για αυτή την εκδήλωση ανοίγουν σύντομα', $page->body, 'no booking form yet');
});

test('a signed-in user opening /login?next= goes straight on', function () {
    installed_app();
    register();
    assert_same('/e/x/book', http('GET', '/login', [], ['next' => '/e/x/book'])->headers['Location']);
    assert_same('/', http('GET', '/login', [], ['next' => '//evil.test'])->headers['Location']);
});

