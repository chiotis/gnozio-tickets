<?php

declare(strict_types=1);

use App\Core\Clock;
use App\Core\Crypto;
use App\Core\Database;
use App\Models\Booking;
use App\Models\DiscountCode;
use App\Models\EventForm;
use App\Models\User;

/** An installed app with the festival event and form, a signed-in buyer and the clock on $at (Athens). */
function booking_setup(string $at = '2027-02-10 12:00', array $eventOverrides = []): void
{
    installed_app();
    sample_event(['starts_at' => '2027-06-09T07:00:00Z', 'ends_at' => '2027-06-13T20:00:00Z', 'balance_instructions' => ['el' => 'Εξόφληση στην άφιξη.', 'en' => 'Pay the balance on arrival.']] + $eventOverrides);
    EventForm::save('island-fest', (string) file_get_contents(BASE_PATH . '/tests/fixtures/forms/island-dance-festival.yaml'));
    Clock::freeze(new DateTimeImmutable($at, new DateTimeZone('Europe/Athens')));
    User::createBuyer('Maria Buyer', 'maria@example.com', 'a long enough password', 'en');
    post('/login', ['email' => 'maria@example.com', 'password' => 'a long enough password']);
    http('GET', '/', [], ['lang' => 'en']);
}

function guest(array $extra = []): array
{
    return $extra + ['full_name' => 'Guest Person', 'id_document' => 'X1234567', 'birth_date' => '1992-02-02', 'email' => 'guest@example.com', 'phone' => '+306900000001', 'tshirt' => 'L', 'bootcamp' => 'no', 'boat_trip' => 'no'];
}

function code_anna(): void
{
    DiscountCode::save(['event_id' => null, 'code' => 'ANNA', 'booker' => 'Anna P.', 'type' => 'fixed', 'amount' => 500, 'per' => 'booking',
        'packages_json' => '[]', 'max_uses' => null, 'stackable' => 1, 'priority' => 10, 'active' => 1]);
}

test('booking: the form page lists packages with today\'s price and the next one', function () {
    booking_setup('2027-02-10 12:00');
    $page = http('GET', '/e/island-fest/book', [], ['lang' => 'en']);
    assert_same(200, $page->status);
    assert_contains('data-booking', $page->body);
    assert_contains('5-Day Pass', $page->body);
    assert_contains('€575', $page->body);
    assert_contains('Price increases to €580 on 1 March 2027', $page->body);
    assert_contains('Or pay a deposit of €250 per person now', $page->body);
    assert_contains('The deposit stays the same whenever you book', $page->body, 'buyers see that tiers never move the deposit');
    assert_false(str_contains($page->body, 'LOVE OFFER'), 'the love offer is only on 14/2');
    assert_contains('value="Maria Buyer"', $page->body, 'card 1 is prefilled from the account');
    Clock::freeze(new DateTimeImmutable('2027-02-14 10:00', new DateTimeZone('Europe/Athens')));
    $page = http('GET', '/e/island-fest/book');
    assert_true(strpos($page->body, '5-Day Pass LOVE OFFER') < strpos($page->body, 'value="full"'), 'offers are pinned on top');
});

test('booking: the quote endpoint prices the answers and autosaves the draft without ID numbers', function () {
    booking_setup('2027-02-10 12:00');
    code_anna();
    $res = post('/e/island-fest/book/quote', ['step' => 'review', 'answers' => [
        'package' => 'five_day', 'occupancy' => 'double_two', 'bed' => 'any', 'code' => 'anna', 'payment_option' => 'deposit',
        'attendees' => [guest(), guest()],
    ]]);
    $data = json_decode($res->body, true);
    assert_same('€1,145', $data['total']);
    assert_same('€500', $data['due_now']);
    assert_same(['ANNA'], $data['codes']);
    assert_true($data['payment']['deposit_allowed']);
    assert_contains('Code ANNA', $data['summary_html']);
    $draft = Booking::draft((int) Database::one("SELECT id FROM users WHERE email = 'maria@example.com'")['id'], App\Models\Event::id('island-fest'));
    assert_same('review', $draft['step']);
    assert_same('five_day', $draft['answers']['package']);
    assert_false(isset($draft['answers']['attendees'][0]['id_document']), 'ID numbers are never kept in drafts');
    $page = http('GET', '/e/island-fest/book');
    assert_contains('data-start-step="review"', $page->body, 'the buyer continues where they left off');
});

test('booking: a bad code is reported next to the code field', function () {
    booking_setup();
    $data = json_decode(post('/e/island-fest/book/quote', ['answers' => ['package' => 'full', 'quantity' => '1', 'code' => 'NOPE']])->body, true);
    assert_same(['The code NOPE is not valid.'], $data['code_errors']);
    assert_same('€110', $data['total']);
});

test('booking: continue to payment creates a pending booking with the price snapshot', function () {
    booking_setup('2027-02-14 20:00');
    code_anna();
    $res = post('/e/island-fest/book', ['answers' => [
        'package' => 'five_day_love', 'occupancy' => 'double_two', 'bed' => 'double', 'code' => 'ANNA', 'payment_option' => 'deposit', 'terms' => '1',
        'attendees' => [guest(['full_name' => 'Maria Buyer', 'email' => 'maria@example.com']), guest(['bootcamp' => 'yes'])],
    ]]);
    assert_true(str_starts_with($res->headers['Location'] ?? '', '/bookings/GT-'), 'redirects to the booking');
    $b = Database::one('SELECT * FROM bookings');
    assert_same('pending_payment', $b['status']);
    assert_same(113500, (int) $b['total_cents'], '2×575 − 50 − 5 + 40');
    assert_same(30000, (int) $b['due_now_cents']);
    assert_same('deposit', $b['payment_mode']);
    assert_same(EventForm::load('island-fest')->hash, $b['form_hash']);
    assert_true(is_file(CONTENT_PATH . '/events/island-fest/forms/' . $b['form_hash'] . '.yaml'), 'the form version is kept');
    assert_true($b['consent_at'] !== null);
    $items = Database::all('SELECT kind, total_cents FROM booking_items ORDER BY id');
    assert_same(['package', 'addon', 'discount', 'code'], array_column($items, 'kind'));
    $code = Database::one('SELECT * FROM booking_codes');
    assert_same('Anna P.', $code['booker']);
    $people = Booking::attendees((int) $b['id']);
    assert_same(2, count($people));
    assert_same('Maria Buyer', $people[0]['name']);
    assert_true(str_starts_with((string) $people[0]['id_doc_number'], 'v1:'), 'ID numbers are encrypted');
    assert_same('X1234567', Crypto::decrypt($people[0]['id_doc_number']));
    assert_same('yes', json_decode($people[1]['answers_json'], true)['bootcamp']);
    assert_same(null, Database::one('SELECT * FROM booking_drafts'), 'the draft is gone');

    $page = http('GET', $res->headers['Location'], [], ['lang' => 'en']);
    assert_same(200, $page->status);
    assert_contains($b['ref'], $page->body);
    assert_contains('Pay the balance on arrival.', $page->body);
});

test('booking: errors send the buyer back to the right step with their answers', function () {
    booking_setup('2027-02-10 12:00');
    $res = post('/e/island-fest/book', ['answers' => ['package' => 'three_day', 'occupancy' => 'triple', 'attendees' => [guest(), guest(['email' => 'bad'])], 'terms' => '1']]);
    assert_same('/e/island-fest/book', $res->headers['Location']);
    assert_same(0, (int) Database::one('SELECT COUNT(*) AS n FROM bookings')['n']);
    $page = http('GET', '/e/island-fest/book', [], ['lang' => 'en']);
    assert_contains('data-error-for="attendees.1.email"', $page->body);
    assert_contains('data-error-for="attendees.2.full_name"', $page->body);
    assert_contains('data-start-step="people"', $page->body);
});

test('booking: the love offer is refused the day after, and other buyers cannot see a booking', function () {
    booking_setup('2027-02-15 08:00');
    post('/e/island-fest/book', ['answers' => ['package' => 'five_day_love', 'occupancy' => 'double_two', 'bed' => 'double', 'attendees' => [guest(), guest()], 'terms' => '1']]);
    assert_same(0, (int) Database::one('SELECT COUNT(*) AS n FROM bookings')['n']);

    post('/e/island-fest/book', ['answers' => ['package' => 'full', 'quantity' => '1', 'attendees' => [guest()], 'terms' => '1']]);
    $ref = Database::one('SELECT ref FROM bookings')['ref'];
    post('/logout');
    User::createBuyer('Other', 'other@example.com', 'a long enough password', 'en');
    post('/login', ['email' => 'other@example.com', 'password' => 'a long enough password']);
    assert_same(404, http('GET', '/bookings/' . $ref)->status);
});

test('booking: quotas are held by pending bookings until the hold expires', function () {
    booking_setup('2027-01-10 12:00');
    $yaml = str_replace(["quotas: {}", "        hold_minutes: 30"], ["quotas: { bootcamp: 2 }", "        hold_minutes: 30"], (string) EventForm::yaml('island-fest'));
    $yaml = str_replace("        input: yes_no\n        required: true\n      - type: addon", "        input: yes_no\n        required: true\n        quota: bootcamp\n      - type: addon", $yaml);
    EventForm::save('island-fest', $yaml);
    $answers = ['package' => 'three_day', 'occupancy' => 'double_two', 'bed' => 'any', 'terms' => '1', 'attendees' => [guest(['bootcamp' => 'yes']), guest(['bootcamp' => 'yes'])]];
    post('/e/island-fest/book', ['answers' => $answers]);
    assert_same(1, (int) Database::one('SELECT COUNT(*) AS n FROM bookings')['n']);
    $form = EventForm::load('island-fest');
    $eventId = App\Models\Event::id('island-fest');
    assert_same(['bootcamp' => 0], Booking::remaining($eventId, $form));
    $data = json_decode(post('/e/island-fest/book/quote', ['answers' => $answers])->body, true);
    assert_false($data['ok']);
    post('/e/island-fest/book', ['answers' => $answers]);
    assert_same(1, (int) Database::one('SELECT COUNT(*) AS n FROM bookings')['n'], 'sold out');
    assert_same(['bootcamp' => 2], Booking::remaining($eventId, $form, gmdate('Y-m-d\TH:i:s\Z', time() + 3600)), 'released after the hold');
});

test('booking: closed events and events without a form', function () {
    booking_setup('2027-02-10 12:00', ['booking_closes_at' => '2020-01-01T00:00:00Z']);
    assert_same('/e/island-fest', http('GET', '/e/island-fest/book')->headers['Location']);
    assert_same(409, post('/e/island-fest/book/quote', ['answers' => []])->status);
});

test('crypto: round trip, tamper detection and masking', function () {
    installed_app();
    $c = Crypto::encrypt('AB123456');
    assert_true($c !== Crypto::encrypt('AB123456'), 'random IV');
    assert_same('AB123456', Crypto::decrypt($c));
    $raw = base64_decode(substr($c, 3));
    $raw[30] = $raw[30] === 'a' ? 'b' : 'a';
    assert_same(null, Crypto::decrypt('v1:' . base64_encode($raw)));
    assert_same('AB••••••', Crypto::mask('AB123456'));
});

test('booking: the event page lists the form\'s packages with today\'s prices', function () {
    booking_setup('2027-02-10 12:00');
    $page = http('GET', '/e/island-fest', [], ['lang' => 'en']);
    assert_contains('3-Day Pass', $page->body);
    assert_contains('€375', $page->body);
    assert_contains('Price increases to €380 on 1 March 2027', $page->body);
    assert_contains('Or pay a deposit of €150 per person now', $page->body, 'the event page shows the fixed deposit too');
    assert_contains('The deposit stays the same whenever you book', $page->body);
});
