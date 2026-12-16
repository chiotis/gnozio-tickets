<?php

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Database;
use App\Models\EventForm;
use App\Models\User;
use App\Services\Mail\Mailer;

/** The festival event and form, no one signed in, the clock on $at (Athens). */
function guest_setup(string $at = '2027-02-10 12:00'): void
{
    installed_app();
    sample_event(['starts_at' => '2027-06-09T07:00:00Z', 'ends_at' => '2027-06-13T20:00:00Z']);
    EventForm::save('island-fest', (string) file_get_contents(BASE_PATH . '/tests/fixtures/forms/island-dance-festival.yaml'));
    Clock::freeze(new DateTimeImmutable($at, new DateTimeZone('Europe/Athens')));
    post('/logout');
    http('GET', '/', [], ['lang' => 'en']);
}

function guest_card(array $extra = []): array
{
    return $extra + ['full_name' => 'Nikos Guest', 'id_document' => 'X1234567', 'birth_date' => '1992-02-02', 'email' => 'Nikos@Example.com',
        'phone' => '+306900000009', 'tshirt' => 'L', 'bootcamp' => 'no', 'boat_trip' => 'no'];
}

function guest_full_pass(array $card = []): array
{
    return ['package' => 'full', 'quantity' => '1', 'terms' => '1', 'attendees' => [guest_card($card)]];
}

test('guest booking: the form opens without signing in, with a sign-in link instead of a prefilled card', function () {
    guest_setup();
    $page = http('GET', '/e/island-fest/book', [], ['lang' => 'en']);
    assert_same(200, $page->status);
    assert_contains('data-booking', $page->body);
    assert_contains('/login?next=', $page->body, 'buyers with an account can still sign in');
    assert_false(str_contains($page->body, 'Signed in as'));
});

test('guest booking: autosave keeps the draft in the session, never in the database, and without ID numbers', function () {
    guest_setup();
    $res = post('/e/island-fest/book/quote', ['step' => 'people', 'answers' => guest_full_pass()]);
    assert_same(200, $res->status);
    assert_same('€110', json_decode($res->body, true)['total']);
    assert_same(0, (int) Database::one('SELECT COUNT(*) AS n FROM booking_drafts')['n']);
    $page = http('GET', '/e/island-fest/book');
    assert_contains('data-start-step="people"', $page->body);
    assert_contains('value="Nikos Guest"', $page->body);
    assert_false(str_contains($page->body, 'X1234567'), 'ID numbers are never kept in drafts');
});

test('guest booking: submitting creates a silent account from the first attendee and does not sign the guest in', function () {
    guest_setup();
    $res = post('/e/island-fest/book', ['answers' => guest_full_pass()]);
    $location = $res->headers['Location'] ?? '';
    assert_true(str_starts_with($location, '/bookings/GT-'), 'redirects to the booking, got ' . $location);
    $user = User::findByEmail('nikos@example.com');
    assert_true($user !== null, 'an account is created');
    assert_same('buyer', $user['role']);
    assert_same('Nikos Guest', $user['name']);
    assert_same('+306900000009', $user['phone']);
    assert_same(null, $user['password_hash'], 'no password: nobody can sign in with it until a reset');
    assert_same(null, $user['email_verified_at']);
    $b = Database::one('SELECT * FROM bookings');
    assert_same((int) $user['id'], (int) $b['user_id']);
    assert_same([], Mailer::sent(), 'no welcome or verification email: the buyer only gets the booking emails');
    assert_false(Auth::check(), 'a guest is never signed in by a booking');

    assert_same(200, http('GET', $location, [], ['lang' => 'en'])->status, 'the same browser sees its booking');
    assert_same(200, http('GET', '/bookings/' . $b['ref'] . '/status')->status);
    assert_same(1, (int) Database::one("SELECT COUNT(*) AS n FROM audit_log WHERE action = 'auto_account'")['n']);
});

test('guest booking: an email that already has an account gets the booking, with no new account', function () {
    guest_setup();
    $id = User::createBuyer('Existing', 'nikos@example.com', 'a long enough password', 'en');
    post('/e/island-fest/book', ['answers' => guest_full_pass()]);
    assert_same(1, (int) Database::one("SELECT COUNT(*) AS n FROM users WHERE email = 'nikos@example.com'")['n']);
    assert_same($id, (int) Database::one('SELECT user_id FROM bookings')['user_id']);
    assert_same('Existing', User::find($id)['name'], 'an existing account is not changed');
    assert_false(Auth::check());
});

test('guest booking: another browser cannot see the booking and is sent to sign in', function () {
    guest_setup();
    post('/e/island-fest/book', ['answers' => guest_full_pass()]);
    $ref = Database::one('SELECT ref FROM bookings')['ref'];
    $_SESSION = [];
    $res = http('GET', '/bookings/' . $ref);
    assert_same(302, $res->status);
    assert_true(str_starts_with($res->headers['Location'] ?? '', '/login?next='));
    assert_same(404, http('GET', '/bookings/' . $ref . '/status')->status);
    assert_same(302, post('/bookings/' . $ref . '/pay')->status);
    assert_same(0, (int) Database::one('SELECT COUNT(*) AS n FROM payments')['n']);
});

test('guest booking: errors keep the answers and create no account', function () {
    guest_setup();
    $res = post('/e/island-fest/book', ['answers' => guest_full_pass(['email' => 'bad'])]);
    assert_same('/e/island-fest/book', $res->headers['Location']);
    assert_same(0, (int) Database::one("SELECT COUNT(*) AS n FROM users WHERE role = 'buyer'")['n']);
    assert_contains('data-error-for="attendees.0.email"', http('GET', '/e/island-fest/book', [], ['lang' => 'en'])->body);
});

test('guest booking: settings.require_login keeps the old sign-in-first flow', function () {
    guest_setup();
    $yaml = str_replace("settings:\n", "settings:\n  require_login: true\n", (string) EventForm::yaml('island-fest'));
    EventForm::save('island-fest', $yaml);
    assert_true(EventForm::load('island-fest')->setting('require_login') === true);
    assert_same('/login?next=' . rawurlencode('/e/island-fest/book'), http('GET', '/e/island-fest/book')->headers['Location']);
    post('/e/island-fest/book', ['answers' => guest_full_pass()]);
    assert_same(0, (int) Database::one('SELECT COUNT(*) AS n FROM bookings')['n']);
});

test('guest booking: a signed-in buyer books as before, on their own account', function () {
    guest_setup();
    User::createBuyer('Maria Buyer', 'maria@example.com', 'a long enough password', 'en');
    post('/login', ['email' => 'maria@example.com', 'password' => 'a long enough password']);
    post('/e/island-fest/book', ['answers' => guest_full_pass()]);
    assert_same((int) User::findByEmail('maria@example.com')['id'], (int) Database::one('SELECT user_id FROM bookings')['user_id']);
    assert_same(null, User::findByEmail('nikos@example.com'), 'no account for an attendee of a signed-in buyer');
});

test('language: a new installation starts in English', function () {
    $page = http('GET', '/install');
    assert_same(200, $page->status);
    assert_contains('<html lang="en"', $page->body);
    assert_contains('<option value="en" selected', $page->body);
});

test('event page: a package card opens the booking form with that package chosen', function () {
    guest_setup();
    $page = http('GET', '/e/island-fest', [], ['lang' => 'en']);
    assert_contains('href="/e/island-fest/book?package=five_day"', $page->body);
    assert_contains('Book this package', $page->body);
    $form = http('GET', '/e/island-fest/book', [], ['package' => 'five_day']);
    assert_true((bool) preg_match('/<input[^>]*value="five_day"[^>]*checked|<input[^>]*checked[^>]*value="five_day"/', $form->body), 'the package is chosen');
    $love = http('GET', '/e/island-fest/book', [], ['package' => 'five_day_love']);
    assert_false((bool) preg_match('/value="five_day_love"[^>]*checked/', $love->body), 'a package not on sale today is ignored');
});

test('event page: package cards are not links while booking is closed', function () {
    guest_setup();
    $event = App\Models\Event::find('island-fest');
    App\Models\Event::save(['booking_closes_at' => '2020-01-01T00:00:00Z'] + $event);
    $page = http('GET', '/e/island-fest', [], ['lang' => 'en']);
    assert_contains('5-Day Pass', $page->body);
    assert_false(str_contains($page->body, 'data-package-link'));
});

test('event page: the packages section takes its heading from the form step that holds the packages', function () {
    guest_setup();
    $yaml = (string) file_get_contents(BASE_PATH . '/tests/fixtures/forms/island-dance-festival.yaml');
    $step = App\Models\EventForm::load('island-fest')->steps()[0]['title'];
    $en = is_array($step) ? (string) $step['en'] : (string) $step;
    $page = http('GET', '/e/island-fest', [], ['lang' => 'en']);
    assert_contains('>' . e($en) . '<', $page->body, 'the step title is the heading');
    $renamed = preg_replace('/^(\s+title:\s*).*$/m', '$1{ el: "Κλείσε το pass σου", en: "Book your pass" }', $yaml, 1);
    EventForm::save('island-fest', $renamed);
    assert_contains('Book your pass', http('GET', '/e/island-fest', [], ['lang' => 'en'])->body);
    assert_contains('Κλείσε το pass σου', http('GET', '/e/island-fest', [], ['lang' => 'el'])->body);
});
