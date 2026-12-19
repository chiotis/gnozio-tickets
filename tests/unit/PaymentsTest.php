<?php

declare(strict_types=1);

use App\Core\Database;
use App\Models\Booking;
use App\Models\EventForm;
use App\Models\Payment;
use App\Models\Setting;
use App\Services\Mail\Mailer;
use App\Services\Payments\PaymentService;
use App\Services\Payments\VivaClient;
use App\Services\Payments\VivaException;

require_once __DIR__ . '/BookingTest.php';

/** The festival with a signed-in buyer and the fake Viva configured. */
function viva_setup(string $at = '2027-02-10 12:00'): FakeViva
{
    booking_setup($at);
    return FakeViva::install();
}

/** Submit a booking: 'full' (3-day pass, €750 for two) or 'deposit' (€150 × 2 now). Returns the redirect. */
function book(string $mode = 'full', array $attendees = []): App\Core\Response
{
    return post('/e/island-fest/book', ['answers' => [
        'package' => 'three_day', 'occupancy' => 'double_two', 'bed' => 'any', 'payment_option' => $mode, 'terms' => '1',
        'attendees' => $attendees ?: [guest(['full_name' => 'Maria Buyer', 'email' => 'maria@example.com']), guest()],
    ]]);
}

function the_booking(): array
{
    return Database::one('SELECT * FROM bookings ORDER BY id DESC LIMIT 1');
}

function webhook(string $txId, int $type = 1796): App\Core\Response
{
    return http_raw('POST', '/payments/viva/webhook', (string) json_encode(['EventTypeId' => $type, 'EventData' => ['TransactionId' => $txId]]));
}

function templates_sent(): array
{
    return array_column(Mailer::sent(), 'template');
}

// ---------------------------------------------------------------- VivaClient

test('viva client: the token is cached and fetched again once after a 401', function () {
    installed_app();
    $viva = FakeViva::install();
    VivaClient::createOrder(1000, 'GT-AAAAAA', 'test', ['name' => 'A', 'email' => 'a@example.com'], 600, 'en');
    VivaClient::createOrder(1000, 'GT-AAAAAB', 'test', ['name' => 'A', 'email' => 'a@example.com'], 600, 'en');
    assert_same(1, $viva->tokensIssued, 'the token is reused');
    $viva->unauthorized = 1;
    $code = VivaClient::createOrder(1000, 'GT-AAAAAC', 'test', ['name' => 'A', 'email' => 'a@example.com'], 600, 'el');
    assert_same(2, $viva->tokensIssued, 'a revoked token is replaced once');
    assert_same('1234567890123403', $code, '16-digit order codes stay exact strings');
    assert_same('el-GR', $viva->orders[$code]['request']['customer']['requestLang']);
    assert_same(600, $viva->orders[$code]['request']['paymentTimeout']);
    assert_same('1234', $viva->orders[$code]['request']['sourceCode']);
    assert_same(FakeViva::BASE . '/web/checkout?ref=' . $code . '&lang=en-US', VivaClient::checkoutUrl($code, 'en'));
});

test('viva client: amounts in euros become cents, both API shapes, and missing settings are listed', function () {
    installed_app();
    $n = VivaClient::normalise(['transactionId' => 'abc', 'orderCode' => 1234567890123456, 'amount' => 575.1, 'statusId' => 'F'], '');
    assert_same(['id' => 'abc', 'order_code' => '1234567890123456', 'amount_cents' => 57510, 'status' => 'F', 'merchant_trns' => ''], $n);
    $n = VivaClient::normalise(['TransactionId' => 'x', 'OrderCode' => 99, 'Amount' => 0.29, 'StatusId' => 'E', 'MerchantTrns' => 'GT-1'], '');
    assert_same(29, $n['amount_cents']);
    assert_same('GT-1', $n['merchant_trns']);
    assert_same(VivaClient::REQUIRED, VivaClient::missing());
    assert_false(VivaClient::configured());
});

test('viva client: transport errors and 5xx become VivaException', function () {
    installed_app();
    $viva = FakeViva::install();
    $viva->down = true;
    assert_throws(VivaException::class, fn () => VivaClient::transaction('abcdef12'));
    assert_throws(VivaException::class, fn () => VivaClient::webhookKey());
    assert_false(VivaClient::cancelOrder('1'), 'cancel is best effort');
});

// ---------------------------------------------------------------- checkout

test('payments: continue to payment sends the buyer to Viva for the amount due now', function () {
    $viva = viva_setup();
    $res = book('deposit');
    $code = $viva->lastOrderCode();
    assert_same(FakeViva::BASE . '/web/checkout?ref=' . $code . '&lang=en-US', $res->headers['Location']);
    $b = the_booking();
    assert_same(30000, $viva->orders[$code]['amount'], 'only the deposit is charged online');
    assert_same($b['ref'], $viva->orders[$code]['merchantTrns']);
    assert_contains($b['ref'] . ' · Island Fest · 3-Day Pass', $viva->orders[$code]['customerTrns']);
    assert_same('maria@example.com', $viva->orders[$code]['request']['customer']['email']);
    $p = Database::one('SELECT * FROM payments');
    assert_same(['deposit', 'pending', 30000, $code], [$p['kind'], $p['status'], (int) $p['amount_cents'], $p['viva_order_code']]);
    assert_true($b['hold_expires_at'] > $p['expires_at'], 'places stay held while the buyer can pay');

    // A double click or the back button reuses the same order.
    $again = post('/bookings/' . $b['ref'] . '/pay');
    assert_same($res->headers['Location'], $again->headers['Location']);
    assert_same(1, count($viva->orders));
});

test('payments: Viva down while creating the order keeps the booking and offers a retry', function () {
    $viva = viva_setup();
    $viva->down = true;
    $res = book();
    $b = the_booking();
    assert_same('/bookings/' . $b['ref'], $res->headers['Location']);
    assert_same('pending_payment', $b['status']);
    assert_same('failed', Database::one('SELECT status FROM payments')['status']);
    $page = http('GET', '/bookings/' . $b['ref']);
    assert_contains('We could not reach the payment service', $page->body);
    assert_contains('/bookings/' . $b['ref'] . '/pay', $page->body, 'a pay button to try again');
    $viva->down = false;
    assert_true(str_starts_with(post('/bookings/' . $b['ref'] . '/pay')->headers['Location'], FakeViva::BASE));
});

test('payments: without Viva settings the buyer gets a generic message; a superadmin sees what is missing', function () {
    booking_setup();
    book();
    $b = the_booking();
    $page = http('GET', '/bookings/' . $b['ref']);
    assert_contains('Online payment is not available right now', $page->body);
    assert_false(str_contains($page->body, 'viva.client_id'));
    assert_same('pending_payment', $b['status']);
});

// ---------------------------------------------------------------- webhook

test('payments: a 1796 webhook confirms a full payment once, however often it arrives', function () {
    $viva = viva_setup();
    book('full');
    $tx = $viva->pay($viva->lastOrderCode());
    $res = webhook($tx);
    assert_same(200, $res->status);
    assert_same('confirmed', json_decode($res->body, true)['status']);
    $b = the_booking();
    assert_same('paid', $b['status']);
    assert_same(75000, (int) $b['paid_cents']);
    assert_same(null, $b['hold_expires_at']);
    $p = Database::one('SELECT * FROM payments');
    assert_same(['succeeded', $tx], [$p['status'], $p['viva_transaction_id']]);
    assert_same(['booking_confirmed'], templates_sent());
    $mail = Mailer::sent()[0];
    assert_same('maria@example.com', $mail['to']);
    assert_contains($b['ref'], $mail['subject']);
    assert_contains('€750', $mail['html']);
    assert_false(str_contains($mail['html'], 'is a deposit'), 'no deposit text after a full payment');

    assert_same('already', json_decode(webhook($tx)->body, true)['status'], 'duplicates are harmless');
    assert_same(['booking_confirmed'], templates_sent(), 'no second email');
    assert_same(75000, (int) the_booking()['paid_cents']);
    $log = Database::all('SELECT * FROM webhook_log ORDER BY id');
    assert_same(2, count($log));
    assert_true($log[0]['processed_at'] !== null);
});

test('payments: the confirmation shows the pass\'s own dates and what it includes, in the email and the PDF', function () {
    $viva = viva_setup();
    book('deposit');
    webhook($viva->pay($viva->lastOrderCode()));
    $mail = Mailer::sent()[0];
    assert_contains('11–13 June 2027', $mail['html'], 'the 3-day pass dates, not the event\'s');
    assert_false(str_contains($mail['html'], '9–13 June 2027'), 'not the event dates');
    assert_contains('What 3-Day Pass includes', $mail['html']);
    assert_contains('2 nights B&amp;B with half board', $mail['html']);
    assert_contains('Ferry Piraeus–island–Piraeus', $mail['html']);
    $pdf = App\Services\Tickets\TicketPdf::confirmation(the_booking());
    assert_true(str_starts_with($pdf, '%PDF'), 'the PDF still builds');
});

test('payments: dates added to a pass later show on earlier bookings; a pass without dates shows the event\'s', function () {
    $viva = viva_setup();
    $yaml = (string) file_get_contents(BASE_PATH . '/tests/fixtures/forms/island-dance-festival.yaml');
    EventForm::save('island-fest', str_replace("            starts_on: \"2027-06-11\"\n            ends_on: \"2027-06-13\"\n", '', $yaml));
    book('deposit');
    EventForm::save('island-fest', $yaml);
    $b = the_booking();
    assert_same('11–13 June 2027', Booking::dates(Booking::package($b), Booking::event($b)));
    assert_contains('9–13 June 2027', Booking::dates(null, Booking::event($b)));
});

test('payments: a deposit ends as deposit_paid with the cancellation notice and balance instructions', function () {
    $viva = viva_setup();
    book('deposit');
    webhook($viva->pay($viva->lastOrderCode()));
    $b = the_booking();
    assert_same('deposit_paid', $b['status']);
    assert_same(30000, (int) $b['paid_cents']);
    assert_same(['booking_confirmed'], templates_sent());
    $html = Mailer::sent()[0]['html'];
    assert_contains('If you cancel by 31 March, the deposit is refunded.', $html);
    assert_contains('font-weight:700', $html);
    assert_contains('Pay the balance on arrival.', $html);
    assert_contains('€450', $html, 'the balance');
    assert_contains('The amount you paid is a deposit. The balance of €450 is paid directly to the organiser.', $html, 'one email, with the deposit text added');
    assert_contains('Booking confirmed: ' . $b['ref'], Mailer::sent()[0]['subject']);
    $page = http('GET', '/bookings/' . $b['ref']);
    assert_contains('Deposit of €300 received', $page->body);
    assert_contains('If you cancel by 31 March', $page->body);
});

test('payments: forged, foreign, malformed and other webhook calls', function () {
    $viva = viva_setup();
    book();
    assert_same(422, webhook('deadbeef-0000')->status, 'Viva does not know it');
    assert_same(422, webhook('bad id!')->status);
    assert_same(200, webhook('whatever', 1797)->status, 'other events are logged only');
    // A payment of another shop on the same Viva account.
    $viva->orders['9999999999999999'] = ['amount' => 100, 'merchantTrns' => '', 'customerTrns' => '', 'cancelled' => false, 'request' => []];
    $res = webhook($viva->pay('9999999999999999'));
    assert_same([200, 'ignored'], [$res->status, json_decode($res->body, true)['status']]);
    assert_same('pending_payment', the_booking()['status']);
    assert_same(4, (int) Database::one('SELECT COUNT(*) AS n FROM webhook_log')['n']);
    assert_same([], templates_sent());
});

test('payments: Viva unreachable during a webhook answers 503 so Viva retries', function () {
    $viva = viva_setup();
    book();
    $tx = $viva->pay($viva->lastOrderCode());
    $viva->down = true;
    $res = webhook($tx);
    assert_same(503, $res->status);
    assert_same(null, Database::one('SELECT processed_at FROM webhook_log')['processed_at']);
    assert_same('pending_payment', the_booking()['status']);
    $viva->down = false;
    assert_same(200, webhook($tx)->status);
    assert_same('paid', the_booking()['status']);
});

test('payments: a wrong amount or an unfinished transaction never confirms', function () {
    $viva = viva_setup();
    book();
    $code = $viva->lastOrderCode();
    assert_same(422, webhook($viva->pay($code, 100))->status);
    assert_same(422, webhook($viva->pay($code, null, 'E'))->status);
    assert_same('pending_payment', the_booking()['status']);
    assert_same(2, (int) Database::one("SELECT COUNT(*) AS n FROM audit_log WHERE action = 'payment_rejected'")['n']);
});

test('payments: the webhook GET returns the verification key', function () {
    viva_setup();
    $res = http('GET', '/payments/viva/webhook');
    assert_same(['Key' => 'WEBHOOK-KEY-123'], json_decode($res->body, true));
    assert_same(['verify', 'key_sent'], array_values(Database::one('SELECT event_type, result FROM webhook_log')));
    Setting::set('viva.api_key', App\Core\Crypto::encrypt('wrong'));
    assert_same(503, http('GET', '/payments/viva/webhook')->status, 'wrong Basic credentials: Viva cannot verify us');
    assert_contains('HTTP 401', (string) Database::one('SELECT error FROM webhook_log ORDER BY id DESC')['error']);
});

// ---------------------------------------------------------------- returns

test('payments: the success page asks Viva and shows the confirmed booking; the query string alone does nothing', function () {
    $viva = viva_setup();
    book();
    $code = $viva->lastOrderCode();
    $b = the_booking();
    $res = http('GET', '/payments/viva/success', [], ['s' => $code, 't' => 'forged']);
    assert_same('/bookings/' . $b['ref'] . '?paying=1', $res->headers['Location']);
    assert_same('pending_payment', the_booking()['status'], 'not paid on Viva: nothing changes');
    $page = http('GET', '/bookings/' . $b['ref'], [], ['paying' => '1']);
    assert_contains('data-poll-status', $page->body);
    assert_same('pending_payment', json_decode(http('GET', '/bookings/' . $b['ref'] . '/status')->body, true)['status']);

    $viva->pay($code);
    http('GET', '/payments/viva/success', [], ['s' => $code]);
    assert_same('paid', the_booking()['status']);
    assert_same('paid', json_decode(http('GET', '/bookings/' . $b['ref'] . '/status')->body, true)['status']);
    assert_contains('Paid in full', http('GET', '/bookings/' . $b['ref'])->body);
});

test('payments: the failure page cancels the Viva order and a retry opens a new one', function () {
    $viva = viva_setup();
    book();
    $first = $viva->lastOrderCode();
    $b = the_booking();
    $res = http('GET', '/payments/viva/failure', [], ['s' => $first]);
    assert_same('/bookings/' . $b['ref'], $res->headers['Location']);
    assert_true($viva->orders[$first]['cancelled'], 'the old order can no longer be paid');
    assert_same('cancelled', Payment::findByOrderCode($first)['status']);
    assert_contains('The payment was not completed', http('GET', '/bookings/' . $b['ref'])->body);
    post('/bookings/' . $b['ref'] . '/pay');
    assert_true($viva->lastOrderCode() !== $first);
    assert_same(2, count(Payment::forBooking((int) $b['id'])));
});

test('payments: the failure page confirms when Viva has the money after all', function () {
    $viva = viva_setup();
    book();
    $code = $viva->lastOrderCode();
    $viva->pay($code);
    http('GET', '/payments/viva/failure', [], ['s' => $code]);
    assert_same('paid', the_booking()['status']);
    assert_false($viva->orders[$code]['cancelled']);
});

test('payments: another buyer cannot use someone else\'s order code', function () {
    $viva = viva_setup();
    book();
    $code = $viva->lastOrderCode();
    $viva->pay($code);
    post('/logout');
    App\Models\User::createBuyer('Other', 'other@example.com', 'a long enough password', 'en');
    post('/login', ['email' => 'other@example.com', 'password' => 'a long enough password']);
    assert_same('/account', http('GET', '/payments/viva/success', [], ['s' => $code])->headers['Location']);
    assert_same('pending_payment', the_booking()['status']);
    assert_same(404, http('GET', '/bookings/' . the_booking()['ref'] . '/status')->status);
});

// ---------------------------------------------------------------- cron

test('payments: reconcile confirms a paid order whose webhook never came and expires an unpaid one', function () {
    $viva = viva_setup();
    book();
    $paid = the_booking();
    $paidCode = $viva->lastOrderCode();
    $viva->pay($paidCode);
    book();
    $unpaid = the_booking();
    $past = gmdate('Y-m-d\TH:i:s\Z', time() - 600);
    Database::query('UPDATE payments SET expires_at = ?', [$past]);
    Database::query('UPDATE bookings SET hold_expires_at = ? WHERE id = ?', [$past, $unpaid['id']]);

    $viva->down = true;
    $out = PaymentService::reconcile();
    assert_same(2, $out['errors'], 'Viva down: try again next run');
    assert_same('pending_payment', Booking::find((int) $unpaid['id'])['status'], 'nothing expires while Viva cannot be asked');

    $viva->down = false;
    $out = PaymentService::reconcile();
    assert_same(1, $out['confirmed']);
    assert_same(1, $out['expired']);
    assert_same('paid', Booking::find((int) $paid['id'])['status']);
    assert_same('expired', Booking::find((int) $unpaid['id'])['status']);
    assert_same('expired', Database::one('SELECT status FROM payments WHERE booking_id = ?', [$unpaid['id']])['status']);
});

test('payments: each confirmed booking emails the event\'s notification addresses, once', function () {
    $viva = viva_setup();
    $event = App\Models\Event::find('island-fest');
    App\Models\Event::save(['notify_emails' => 'office@example.com, boss@example.com'] + $event);
    Mailer::fake();
    book('deposit');
    $tx = $viva->pay($viva->lastOrderCode());
    webhook($tx);
    $b = the_booking();
    assert_same(['booking_confirmed', 'staff_new_booking', 'staff_new_booking'], templates_sent());
    assert_same(['maria@example.com', 'office@example.com', 'boss@example.com'], array_column(Mailer::sent(), 'to'));
    $staff = Mailer::sent()[1];
    assert_contains($b['ref'], $staff['subject']);
    assert_contains('Φεστιβάλ Νησιού', $staff['subject'], 'in the site\'s language');
    assert_contains('με προκαταβολή', $staff['html']);
    assert_contains('/admin/bookings?open=' . $b['id'], $staff['html']);
    assert_false(str_contains($staff['html'], '/t/'), 'no ticket links in the staff copy');

    webhook($tx);
    assert_same(3, count(Mailer::sent()), 'a repeated webhook sends nothing again');
});

test('payments: without notification addresses no staff email goes out for a new booking', function () {
    $viva = viva_setup();
    Setting::set('site.contact_email', 'office@example.com');
    Mailer::fake();
    book('full');
    webhook($viva->pay($viva->lastOrderCode()));
    assert_same(['booking_confirmed'], templates_sent());
});

test('payments: paid after the places went to someone else ends as conflict and staff are told', function () {
    $viva = viva_setup('2027-01-10 12:00');
    $yaml = str_replace('quotas: {}', 'quotas: { bootcamp: 2 }', (string) EventForm::yaml('island-fest'));
    $yaml = str_replace("        input: yes_no\n        required: true\n      - type: addon", "        input: yes_no\n        required: true\n        quota: bootcamp\n      - type: addon", $yaml);
    EventForm::save('island-fest', $yaml);
    Setting::set('site.contact_email', 'office@example.com');
    App\Models\Event::save(['notify_emails' => 'Office@example.com, events@example.com'] + App\Models\Event::find('island-fest'));
    $people = [guest(['bootcamp' => 'yes', 'full_name' => 'Maria Buyer']), guest(['bootcamp' => 'yes'])];
    book('full', $people);
    $late = the_booking();
    $lateCode = $viva->lastOrderCode();
    // The hold lapses, someone else takes both bootcamp places and pays.
    Database::query('UPDATE bookings SET hold_expires_at = ? WHERE id = ?', [gmdate('Y-m-d\TH:i:s\Z', time() - 60), $late['id']]);
    book('full', $people);
    webhook($viva->pay($viva->lastOrderCode()));
    Mailer::fake();

    webhook($viva->pay($lateCode));
    assert_same('conflict', Booking::find((int) $late['id'])['status']);
    assert_same((int) $late['total_cents'], (int) Booking::find((int) $late['id'])['paid_cents']);
    assert_same(['booking_conflict', 'staff_payment_problem', 'staff_payment_problem'], templates_sent());
    assert_same(['office@example.com', 'events@example.com'], array_column(array_slice(Mailer::sent(), 1), 'to'), 'the event\'s addresses too, without duplicates');
    assert_contains('bootcamp', Mailer::sent()[1]['html']);
    $eventId = App\Models\Event::id('island-fest');
    assert_same(['bootcamp' => 0], Booking::remaining($eventId, EventForm::load('island-fest')), 'no overbooking is counted');
});

test('payments: a late payment takes its places back when they are still free', function () {
    $viva = viva_setup();
    book();
    $code = $viva->lastOrderCode();
    Database::query("UPDATE bookings SET status = 'expired', hold_expires_at = ?", [gmdate('Y-m-d\TH:i:s\Z', time() - 60)]);
    webhook($viva->pay($code));
    assert_same('paid', the_booking()['status']);
});

test('payments: a second paid order of a confirmed booking is flagged for a refund', function () {
    $viva = viva_setup();
    Setting::set('site.contact_email', 'office@example.com');
    book();
    $b = the_booking();
    $first = $viva->lastOrderCode();
    // A second order exists (e.g. an old tab); both get paid.
    $second = Payment::create($b, 'full', 75000, gmdate('Y-m-d\TH:i:s\Z', time() + 600));
    Payment::setStatus((int) $second['id'], 'pending', ['viva_order_code' => '5555555555555555']);
    $viva->orders['5555555555555555'] = ['amount' => 75000, 'merchantTrns' => $b['ref'], 'customerTrns' => '', 'cancelled' => false, 'request' => []];
    webhook($viva->pay($first));
    assert_true($viva->orders['5555555555555555']['cancelled'], 'the other order is cancelled at Viva');
    $res = webhook($viva->pay('5555555555555555'));
    assert_same('duplicate', json_decode($res->body, true)['status']);
    assert_same(['booking_confirmed', 'staff_payment_problem'], templates_sent());
    assert_same(150000, (int) the_booking()['paid_cents']);
});

test('payments: buyers who have not paid after 15 minutes get one reminder', function () {
    $viva = viva_setup();
    book();
    $b = the_booking();
    Database::query('UPDATE bookings SET created_at = ?', [gmdate('Y-m-d\TH:i:s\Z', time() - 1000)]);
    assert_same(1, PaymentService::sendPendingNotices());
    assert_same(0, PaymentService::sendPendingNotices());
    assert_same(['booking_received'], templates_sent());
    assert_contains('/bookings/' . $b['ref'], Mailer::sent()[0]['html']);
});

test('payments: a booking with nothing to pay now is confirmed at once', function () {
    viva_setup();
    book();
    $b = the_booking();
    Database::query('UPDATE bookings SET due_now_cents = 0');
    PaymentService::confirmFree(Booking::find((int) $b['id']));
    assert_same('confirmed', the_booking()['status']);
    assert_same(['booking_confirmed'], templates_sent());
});

// ---------------------------------------------------------------- pages and settings

test('my bookings lists the buyer\'s bookings with their status', function () {
    $viva = viva_setup();
    book('deposit');
    webhook($viva->pay($viva->lastOrderCode()));
    $page = http('GET', '/account');
    assert_contains(the_booking()['ref'], $page->body);
    assert_contains('Island Fest', $page->body);
    assert_contains('Deposit paid', $page->body);
    assert_contains('€450 to settle', $page->body);
});

test('settings: payments tab stores Viva secrets encrypted and tests the connection', function () {
    installed_app();
    sign_in_admin();
    $page = http('GET', '/admin/settings', [], ['tab' => 'payments', 'lang' => 'en']);
    assert_contains('/payments/viva/webhook', $page->body);
    assert_contains('Not set up', $page->body);
    post('/admin/settings/payments', ['viva_env' => 'demo', 'viva_merchant_id' => 'merchant-1', 'viva_api_key' => 'api-key',
        'viva_client_id' => 'client-1', 'viva_client_secret' => 'client-secret', 'viva_source_code' => '1234', 'viva_payment_minutes' => '20']);
    Setting::flush();
    assert_true(str_starts_with((string) Setting::get('viva.client_secret'), 'v1:'), 'encrypted at rest');
    assert_same('client-secret', VivaClient::setting('viva.client_secret'));
    assert_same(20, PaymentService::paymentMinutes());
    // An empty secret keeps the saved one.
    post('/admin/settings/payments', ['viva_env' => 'live', 'viva_merchant_id' => 'merchant-1', 'viva_api_key' => '',
        'viva_client_id' => 'client-1', 'viva_client_secret' => '', 'viva_source_code' => '1234', 'viva_payment_minutes' => '20']);
    Setting::flush();
    assert_same('api-key', VivaClient::setting('viva.api_key'));
    assert_same('live', VivaClient::env());

    $viva = FakeViva::install();
    $own = ['status' => 200, 'body' => '{"Key":"WEBHOOK-KEY-123"}'];
    App\Services\Http\HttpClient::fake(function (string $method, string $url, ...$rest) use ($viva, &$own) {
        if ($url === 'https://tickets.example.com/payments/viva/webhook') {
            return ['status' => $own['status'], 'headers' => [], 'body' => $own['body']]; // our own public address
        }
        return $viva->handle($method, $url, ...$rest);
    });
    post('/admin/settings/payments/test');
    assert_contains('credentials work', json_encode($_SESSION['_flash'] ?? [], JSON_UNESCAPED_UNICODE));
    assert_true(in_array('GET /api/messages/config/token', $viva->calls, true));
    $_SESSION['_flash'] = [];
    $own = ['status' => 403, 'body' => '<h1>Forbidden</h1>'];
    post('/admin/settings/payments/test');
    assert_contains('answered HTTP 403', json_encode($_SESSION['_flash'] ?? [], JSON_UNESCAPED_UNICODE));

    post('/admin/settings/payments', ['viva_env' => 'demo', 'viva_source_code' => '12', 'viva_payment_minutes' => '500']);
    assert_same(['viva_source_code', 'viva_payment_minutes'], array_keys($_SESSION['_errors'] ?? []));
});

test('cron: the console command and the dashboard run the payment housekeeping', function () {
    viva_setup();
    book();
    Database::query('UPDATE bookings SET hold_expires_at = ?', [gmdate('Y-m-d\TH:i:s\Z', time() - 60)]);
    Database::query("UPDATE payments SET status = 'cancelled'");
    $out = PaymentService::cron('dashboard');
    assert_same(1, $out['expired']);
    assert_true(Setting::get('cron.last_run') !== null);
    assert_same(null, Setting::get('cron.last_cli_run'), 'the dashboard does not count as a cron job');
    post('/logout');
    sign_in_admin();
    $page = http('GET', '/admin/settings', [], ['tab' => 'system', 'lang' => 'en']);
    assert_contains('/bin/console cron &gt; /dev/null 2&gt;&amp;1', $page->body);
    assert_contains('Not set up yet', $page->body);
    PaymentService::cron('cli');
    assert_contains('Running, last', http('GET', '/admin/settings', [], ['tab' => 'system'])->body);
});

test('The cron line works under open_basedir (Plesk) without touching paths outside it', function () {
    $script = 'define("BASE_PATH", ' . var_export(BASE_PATH, true) . '); require BASE_PATH . "/system/bootstrap.php";'
        . 'set_error_handler(function ($s, $m) { throw new ErrorException($m); });'
        . 'echo App\Services\Payments\PaymentService::cronLine("fpm-fcgi");';
    $cmd = escapeshellarg(PHP_BINARY) . ' -d open_basedir=' . escapeshellarg(BASE_PATH . PATH_SEPARATOR . sys_get_temp_dir())
        . ' -r ' . escapeshellarg($script) . ' 2>&1';
    $out = (string) shell_exec($cmd);
    assert_contains(PHP_BINDIR . '/php ' . BASE_PATH . '/bin/console cron', $out);
});
