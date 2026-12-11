<?php

declare(strict_types=1);

use App\Core\Database;
use App\Models\Booking;
use App\Models\EventForm;
use App\Models\User;
use App\Services\Bookings\BookingActions;
use App\Services\Bookings\BookingExport;
use App\Services\Bookings\BookingQuery;
use App\Services\Bookings\BookingReport;
use App\Services\Bookings\BookingSearch;
use App\Services\Export\CsvWriter;
use App\Services\Export\XlsxWriter;
use App\Services\Mail\Mailer;

require_once __DIR__ . '/PaymentsTest.php';

/** A paid booking: 'deposit' (€300 of €750 paid) or 'full'. Returns the booking row. */
function paid_booking(FakeViva $viva, string $mode = 'deposit', array $attendees = [], array $extra = []): array
{
    post('/e/island-fest/book', ['answers' => $extra + [
        'package' => 'three_day', 'occupancy' => 'double_two', 'bed' => 'twins', 'payment_option' => $mode, 'terms' => '1',
        'attendees' => $attendees ?: [guest(['full_name' => 'Maria Buyer', 'email' => 'maria@example.com']), guest()],
    ]]);
    webhook($viva->pay($viva->lastOrderCode()));
    return the_booking();
}

/** Sign out the buyer and sign in as the installer's admin (or a new staff member). */
function as_staff(string $role = 'admin'): int
{
    post('/logout');
    if ($role === 'admin') {
        sign_in_admin();
        return (int) Database::one("SELECT id FROM users WHERE email = 'admin@example.com'")['id'];
    }
    $id = User::create('Stella Staff', 'stella@example.com', 'a long enough password', $role, 'en');
    post('/login', ['email' => 'stella@example.com', 'password' => 'a long enough password']);
    return $id;
}

/** Rows of the first sheet of an XLSX file, as lists of cell texts. */
function xlsx_rows(string $bytes, int $sheet = 1): array
{
    $tmp = tempnam(TEST_TMP, 'x');
    file_put_contents($tmp, $bytes);
    $zip = new ZipArchive();
    assert_true($zip->open($tmp) === true, 'a valid zip');
    $xml = simplexml_load_string((string) $zip->getFromName("xl/worksheets/sheet{$sheet}.xml"));
    $zip->close();
    unlink($tmp);
    $rows = [];
    foreach ($xml->sheetData->row as $row) {
        $cells = [];
        foreach ($row->c as $c) {
            $col = preg_replace('/\d+/', '', (string) $c['r']);
            $cells[$col] = isset($c->is) ? (string) $c->is->t : (string) $c->v;
        }
        $rows[] = $cells;
    }
    return $rows;
}

// ---------------------------------------------------------------- search and filters

test('back office: search finds bookings by attendee name without accents or case, and by Viva order code', function () {
    $viva = viva_setup();
    $b = paid_booking($viva, 'deposit', [guest(['full_name' => 'Μαρία Παπαδοπούλου']), guest(['full_name' => 'José Núñez'])]);
    assert_same('μαρια παπαδοπουλου', BookingSearch::normalise('ΜΑΡΊΑ  Παπαδοπούλου'));
    foreach (['παπαδοπουλου', 'ΠΑΠΑΔΟΠΟΎΛΟΥ', 'jose nunez', strtolower($b['ref']), $viva->lastOrderCode(), 'maria@example'] as $q) {
        assert_same([(int) $b['id']], BookingQuery::fromArray(['q' => $q])->ids(), "search '{$q}'");
    }
    assert_same([], BookingQuery::fromArray(['q' => '100%'])->ids(), 'LIKE wildcards are taken literally');
});

test('back office: filters by status, payment state, add-on, code and booker; expired hidden by default', function () {
    $viva = viva_setup();
    code_anna();
    $deposit = paid_booking($viva, 'deposit', [], ['code' => 'ANNA']);
    $full = paid_booking($viva, 'full', [guest(['bootcamp' => 'yes']), guest()]);
    post('/e/island-fest/book', ['answers' => ['package' => 'full', 'quantity' => '1', 'payment_option' => 'full', 'terms' => '1', 'attendees' => [guest()]]]);
    $expired = the_booking();
    Database::query("UPDATE bookings SET status = 'expired' WHERE id = ?", [$expired['id']]);

    $ids = static fn (array $f): array => BookingQuery::fromArray($f)->ids();
    assert_same([(int) $deposit['id'], (int) $full['id']], $ids([]));
    assert_same([(int) $expired['id']], $ids(['status' => 'expired']));
    assert_same([(int) $deposit['id']], $ids(['pay' => 'deposit']));
    assert_same([(int) $full['id']], $ids(['pay' => 'full']));
    assert_same([(int) $full['id']], $ids(['addon' => 'bootcamp']));
    assert_same([(int) $deposit['id']], $ids(['code' => 'anna']));
    assert_same([(int) $deposit['id']], $ids(['booker' => 'anna p.']));
    assert_same([(int) $deposit['id']], $ids(['status' => ['deposit_paid'], 'event' => 'island-fest']));
    assert_same([], $ids(['event' => 'no-such-event']));
    assert_same([(int) $full['id'], (int) $deposit['id']], array_map('intval', array_column(BookingQuery::fromArray(['sort' => 'balance', 'dir' => 'asc'])->rows(), 'id')));
    $totals = BookingQuery::fromArray([])->totals();
    assert_same([2, 4, 74500 + 79000, 30000 + 79000, 74500 - 30000], [$totals['bookings'], $totals['persons'], $totals['total'], $totals['paid'], $totals['balance']]);
    assert_same(['status' => 'paid,expired', 'sort' => 'total'], BookingQuery::fromArray(['status' => 'paid,expired,bogus', 'sort' => 'total', 'dir' => 'desc', 'per' => '7'])->toArray());
});

// ---------------------------------------------------------------- the table and the panel

test('back office: the table, the side panel and the role checks', function () {
    $viva = viva_setup();
    $b = paid_booking($viva);
    assert_same(403, http('GET', '/admin/bookings')->status, 'buyers are kept out');
    as_staff('staff');
    $page = http('GET', '/admin/bookings', [], ['q' => 'maria']);
    assert_same(200, $page->status);
    assert_contains($b['ref'], $page->body);
    assert_contains('3-Day Pass', $page->body);
    assert_contains('admin-bookings.js', $page->body);
    assert_contains('data-booking-row="' . $b['id'] . '"', $page->body);

    $panel = http('GET', '/admin/bookings/' . $b['id'] . '/panel', [], ['return' => '/admin/bookings?q=maria']);
    assert_same(200, $panel->status);
    assert_contains('Guest Person', $panel->body);
    assert_contains('Mark balance paid', $panel->body);
    assert_contains('X1••••••', $panel->body, 'ID numbers are masked');
    assert_false(str_contains($panel->body, 'X1234567'));
    assert_false(str_contains($panel->body, 'data-reveal='), 'staff cannot reveal');
    assert_contains('value="/admin/bookings?q=maria"', $panel->body);
    assert_same(403, post('/admin/bookings/' . $b['id'] . '/cancel')->status, 'staff cannot cancel');
    assert_same(403, http('GET', '/admin/settings')->status);
});

test('back office: admins reveal ID numbers, and every look is logged', function () {
    $viva = viva_setup();
    $b = paid_booking($viva);
    as_staff();
    $a = Database::one('SELECT id FROM attendees WHERE booking_id = ? AND position = 2', [$b['id']]);
    $res = http('POST', '/admin/bookings/' . $b['id'] . '/attendees/' . $a['id'] . '/reveal', [], [], [], ['HTTP_X_CSRF_TOKEN' => csrf_token()]);
    assert_same(['value' => 'X1234567', 'birth_date' => '1992-02-02', 'answers' => []], json_decode($res->body, true));
    assert_same('sensitive_revealed', Database::one("SELECT action FROM audit_log WHERE entity = 'booking' ORDER BY id DESC LIMIT 1")['action']);
});

// ---------------------------------------------------------------- money

test('back office: mark balance paid records the exact balance once, emails a receipt and keeps the table filters', function () {
    $viva = viva_setup();
    $b = paid_booking($viva);
    $admin = as_staff();
    Mailer::fake();
    $res = post('/admin/bookings/' . $b['id'] . '/balance', ['method' => 'cash', 'paid_on' => '2027-05-02', 'reference' => 'R-17', 'notify' => '1',
        'return' => '/admin/bookings?status=deposit_paid&open=9']);
    assert_same('/admin/bookings?status=deposit_paid&open=' . $b['id'] . '&tab=payments', $res->headers['Location']);
    $after = Booking::find((int) $b['id']);
    assert_same(['paid', 75000], [$after['status'], (int) $after['paid_cents']]);
    $p = Database::one("SELECT * FROM payments WHERE kind = 'balance'");
    assert_same(['cash', 'succeeded', 45000, 'R-17', $admin, '2027-05-02T09:00:00Z'], [$p['method'], $p['status'], (int) $p['amount_cents'], $p['reference'], (int) $p['recorded_by'], $p['paid_at']]);
    assert_same(['balance_recorded'], templates_sent());
    assert_contains('fully paid', Mailer::sent()[0]['subject']);
    assert_same('nothing_due', BookingActions::markBalancePaid((int) $b['id'], 'bank', now_utc(), null, $admin), 'never twice');
    assert_same(1, (int) Database::one("SELECT COUNT(*) AS n FROM payments WHERE kind = 'balance'")['n']);
    assert_same('balance_paid', Database::one("SELECT action FROM audit_log WHERE action = 'balance_paid'")['action']);
    assert_same('/admin/bookings', App\Controllers\Admin\BookingsController::safeReturn('https://evil.example/admin/bookings'));
    assert_same('/admin/bookings', App\Controllers\Admin\BookingsController::safeReturn('//evil.example'));
});

test('back office: 20 balances marked paid in one bulk action, with a confirm step', function () {
    $viva = viva_setup();
    $ids = [];
    for ($i = 0; $i < 20; $i++) {
        $ids[] = (int) paid_booking($viva)['id'];
    }
    $full = paid_booking($viva, 'full');
    as_staff('staff');
    Mailer::fake();
    $confirm = http('GET', '/admin/bookings/bulk', [], ['action' => 'mark_paid', 'all' => '1', 'status' => 'deposit_paid,paid', 'return' => '/admin/bookings']);
    assert_same(200, $confirm->status);
    assert_contains('This applies to 21 bookings.', $confirm->body);
    assert_contains('€9,000', $confirm->body, '20 × €450 outstanding');
    $res = post('/admin/bookings/bulk', ['action' => 'mark_paid', 'all' => '1', 'status' => 'deposit_paid,paid', 'method' => 'bank', 'notify' => '1', 'return' => '/admin/bookings']);
    assert_same('/admin/bookings', $res->headers['Location']);
    assert_same(20, (int) Database::one("SELECT COUNT(*) AS n FROM bookings WHERE status = 'paid' AND paid_cents = total_cents AND id IN (" . implode(',', $ids) . ')')['n']);
    assert_same(20, count(templates_sent()));
    assert_same('paid', Booking::find((int) $full['id'])['status'], 'the one already paid is skipped');
    $flash = $_SESSION['_flash'] ?? [];
    assert_contains('Done for 20 bookings; 1 skipped.', (string) end($flash)['message']);
});

test('back office: a manual payment confirms a booking still waiting for Viva, and cancels its Viva order', function () {
    $viva = viva_setup();
    book('deposit');
    $b = the_booking();
    $admin = as_staff();
    assert_same('invalid', BookingActions::recordPayment((int) $b['id'], 0, 'bank', now_utc(), null, null, $admin));
    assert_same(30000, App\Controllers\Admin\BookingsController::cents('300,00'));
    assert_same(125050, App\Controllers\Admin\BookingsController::cents('1.250,50'));
    post('/admin/bookings/' . $b['id'] . '/payments', ['amount' => '300', 'method' => 'bank', 'notify' => '1', 'return' => '/admin/bookings']);
    $after = Booking::find((int) $b['id']);
    assert_same(['deposit_paid', 30000, null], [$after['status'], (int) $after['paid_cents'], $after['hold_expires_at']]);
    assert_same('cancelled', Database::one("SELECT status FROM payments WHERE method = 'viva'")['status']);
    assert_same(['deposit_confirmed'], templates_sent());
});

test('back office: cancel frees the places, cancels open Viva orders and tells the buyer', function () {
    $viva = viva_setup('2027-01-10 12:00');
    $yaml = str_replace('quotas: {}', 'quotas: { bootcamp: 2 }', (string) EventForm::yaml('island-fest'));
    $yaml = str_replace("        input: yes_no\n        required: true\n      - type: addon", "        input: yes_no\n        required: true\n        quota: bootcamp\n      - type: addon", $yaml);
    EventForm::save('island-fest', $yaml);
    $b = paid_booking($viva, 'deposit', [guest(['bootcamp' => 'yes']), guest(['bootcamp' => 'yes'])]);
    $eventId = App\Models\Event::id('island-fest');
    assert_same(['bootcamp' => 0], Booking::remaining($eventId, EventForm::load('island-fest')));
    as_staff();
    Mailer::fake();
    post('/admin/bookings/' . $b['id'] . '/cancel', ['notify' => '1', 'return' => '/admin/bookings']);
    assert_same('cancelled', Booking::find((int) $b['id'])['status']);
    assert_same(['bootcamp' => 2], Booking::remaining($eventId, EventForm::load('island-fest')));
    assert_same(['booking_cancelled'], templates_sent());
    $admin = (int) Database::one("SELECT id FROM users WHERE email = 'admin@example.com'")['id'];
    assert_same('already', BookingActions::cancel((int) $b['id'], $admin));
    assert_same('invalid', BookingActions::recordPayment((int) $b['id'], 100, 'nope', now_utc(), null, null, $admin));
    assert_same('not_allowed', BookingActions::recordPayment((int) $b['id'], 100, 'cash', now_utc(), null, null, $admin));
});

test('back office: a conflict can be settled by hand, other status jumps are refused', function () {
    $viva = viva_setup();
    $b = paid_booking($viva, 'full');
    $admin = as_staff();
    assert_same('not_allowed', BookingActions::setStatus((int) $b['id'], 'deposit_paid', $admin));
    Database::query("UPDATE bookings SET status = 'conflict' WHERE id = ?", [$b['id']]);
    assert_same('ok', BookingActions::setStatus((int) $b['id'], 'paid', $admin));
    assert_same('paid', Booking::find((int) $b['id'])['status']);
});

// ---------------------------------------------------------------- edits, tags, notes, emails

test('back office: inline edits of attendees and booking details, tags and notes are audited', function () {
    $viva = viva_setup();
    $b = paid_booking($viva);
    as_staff('staff');
    $a = Database::one('SELECT * FROM attendees WHERE booking_id = ? AND position = 2', [$b['id']]);
    post('/admin/bookings/' . $b['id'] . '/attendees/' . $a['id'], ['name' => 'Ελένη Νέα', 'email' => 'eleni@example.com', 'answers' => ['tshirt' => 'XL'],
        'id_doc_number' => 'HACK', 'return' => '/admin/bookings']);
    $a2 = Database::one('SELECT * FROM attendees WHERE id = ?', [$a['id']]);
    assert_same(['Ελένη Νέα', 'eleni@example.com', 'XL'], [$a2['name'], $a2['email'], json_decode($a2['answers_json'], true)['tshirt']]);
    assert_same('X1234567', App\Services\Bookings\BookingFields::idNumber($a2), 'staff cannot change ID numbers');
    assert_same([(int) $b['id']], BookingQuery::fromArray(['q' => 'ελενη'])->ids(), 'the search follows the edit');
    post('/admin/bookings/' . $b['id'] . '/attendees/' . $a['id'], ['answers' => ['tshirt' => 'XXXXL'], 'return' => '/admin/bookings']);
    assert_same('XL', json_decode(Database::one('SELECT answers_json FROM attendees WHERE id = ?', [$a['id']])['answers_json'], true)['tshirt'], 'only listed options');

    post('/admin/bookings/' . $b['id'] . '/answers', ['answers' => ['bed' => 'double', 'occupancy' => 'single'], 'return' => '/admin/bookings']);
    $after = Booking::find((int) $b['id']);
    assert_same('double', json_decode($after['answers_json'], true)['bed']);
    assert_same('double_two', $after['occupancy_id'], 'pricing answers never change inline');

    post('/admin/bookings/' . $b['id'] . '/tags', ['tag' => 'VIP, needs invoice', 'return' => '/admin/bookings']);
    post('/admin/bookings/' . $b['id'] . '/tags', ['tag' => 'vip', 'return' => '/admin/bookings']);
    assert_same(['needs invoice', 'VIP'], BookingActions::tags((int) $b['id']));
    assert_same([(int) $b['id']], BookingQuery::fromArray(['tag' => 'vip'])->ids());
    post('/admin/bookings/' . $b['id'] . '/notes', ['body' => 'Arrives late on Friday.', 'return' => '/admin/bookings']);
    assert_same([(int) $b['id']], BookingQuery::fromArray(['notes' => '1'])->ids());
    $actions = array_column(Database::all("SELECT action FROM audit_log WHERE entity = 'booking' AND entity_id = ? ORDER BY id", [$b['ref']]), 'action');
    foreach (['attendee_updated', 'answers_updated', 'tag_added', 'note_added'] as $expected) {
        assert_true(in_array($expected, $actions, true), $expected);
    }
    $panel = http('GET', '/admin/bookings/' . $b['id'] . '/panel', [], ['tab' => 'notes']);
    assert_contains('Arrives late on Friday.', $panel->body);
    assert_contains('Attendee edited', $panel->body);
});

test('back office: resend and bulk custom emails with merge fields in the buyer\'s language', function () {
    $viva = viva_setup();
    $b = paid_booking($viva);
    as_staff();
    Mailer::fake();
    post('/admin/bookings/' . $b['id'] . '/email', ['template' => 'balance_reminder', 'return' => '/admin/bookings']);
    assert_same(['balance_reminder'], templates_sent());
    assert_contains('€450', Mailer::sent()[0]['html']);
    assert_contains('Pay the balance on arrival.', Mailer::sent()[0]['html']);
    post('/admin/bookings/' . $b['id'] . '/email', ['template' => 'cancelled', 'return' => '/admin/bookings']);
    assert_same(1, count(Mailer::sent()), 'a cancellation email only for cancelled bookings');

    post('/admin/bookings/bulk', ['action' => 'email', 'template' => 'custom', 'ids' => (string) $b['id'], 'return' => '/admin/bookings',
        'subject' => 'Ferry times for {{booking.ref}}', 'body' => "Hi {{buyer.name}},\nbalance {{booking.balance}} <b>",]);
    $mail = Mailer::sent()[1];
    assert_same('Ferry times for ' . $b['ref'], $mail['subject']);
    assert_contains('Hi Maria Buyer,<br />', $mail['html']);
    assert_contains('balance €450 &lt;b&gt;', $mail['html'], 'the text is escaped');
    assert_same(3, (int) Database::one('SELECT COUNT(*) AS n FROM email_log WHERE booking_id = ?', [$b['id']])['n'], 'logged per booking (with the confirmation)');
});

// ---------------------------------------------------------------- exports and reports

test('back office: the attendee export has one row per person with the ref first; sensitive data only for admins who ask', function () {
    $viva = viva_setup();
    code_anna();
    $b = paid_booking($viva, 'deposit', [guest(['full_name' => 'Maria Buyer', 'bootcamp' => 'yes']), guest(['full_name' => '=HYPERLINK("x")'])], ['code' => 'ANNA']);
    as_staff('staff');
    $res = http('GET', '/admin/bookings/export', [], ['type' => 'attendees', 'sensitive' => '1']);
    assert_same('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $res->headers['Content-Type']);
    assert_contains('attachment; filename="bookings-attendees-', $res->headers['Content-Disposition']);
    $rows = xlsx_rows($res->body);
    assert_same(3, count($rows), 'header + 2 people');
    assert_same(['Ref', '#', 'Name'], [$rows[0]['A'], $rows[0]['B'], $rows[0]['C']]);
    assert_same([$b['ref'], $b['ref']], [$rows[1]['A'], $rows[2]['A']]);
    assert_same(['Maria Buyer', '=HYPERLINK("x")'], [$rows[1]['C'], $rows[2]['C']], 'stored as text, never as a formula');
    $flat = implode('|', array_merge(...array_map('array_values', $rows)));
    assert_false(str_contains($flat, 'X1234567'), 'staff never get ID numbers');
    foreach (['T-shirt size', 'L', '4-hour bootcamp', 'Bed preference', 'Two singles', 'ANNA', 'Anna P.', '785', '300', '485', 'Deposit paid'] as $text) {
        assert_contains($text, $flat);
    }
    assert_same('export', Database::one("SELECT action FROM audit_log WHERE entity = 'bookings' ORDER BY id DESC LIMIT 1")['action']);

    post('/logout');
    sign_in_admin();
    $rows = xlsx_rows(http('GET', '/admin/bookings/export', [], ['type' => 'attendees', 'sensitive' => '1'])->body);
    assert_contains('X1234567', implode('|', $rows[1]));

    $csv = http('GET', '/admin/bookings/export', [], ['type' => 'attendees', 'format' => 'csv'])->body;
    assert_true(str_starts_with($csv, "\xEF\xBB\xBFRef,#,Name"), 'UTF-8 BOM and ref first');
    assert_contains("'=HYPERLINK", $csv, 'formula-like cells are defused in CSV');
    assert_contains(',+306900000001,', $csv, 'phone numbers stay as they are');
});

test('back office: rooming list, add-on list, bookings and payments exports', function () {
    $viva = viva_setup();
    $b = paid_booking($viva, 'deposit', [guest(['full_name' => 'Anna One', 'bootcamp' => 'yes']), guest(['full_name' => 'Ben Two'])]);
    post('/e/island-fest/book', ['answers' => ['package' => 'full', 'quantity' => '1', 'payment_option' => 'full', 'terms' => '1', 'attendees' => [guest(['full_name' => 'Unpaid Person'])]]]);
    $admin = as_staff();
    BookingActions::markBalancePaid((int) $b['id'], 'bank', now_utc(), 'TR-1', $admin, false);

    $rooming = BookingExport::build('rooming', BookingQuery::fromArray([]), false);
    assert_same(1, count($rooming['rows']), 'only confirmed bookings with a room');
    $row = array_combine($rooming['header'], $rooming['rows'][0]);
    assert_same(['2 people in a double', 'Anna One', 'Ben Two', 'Two singles', 2], [$row['Room'], $row['Guest 1'], $row['Guest 2'], $row['Bed preference'], $row['Nights']]);

    $addons = BookingExport::build('addons', BookingQuery::fromArray(['addon' => 'bootcamp']), false);
    assert_same([['4-hour bootcamp with guest instructor + show', $b['ref'], 'Anna One']], array_map(static fn ($r) => array_slice($r, 0, 3), $addons['rows']));

    $payments = BookingExport::build('payments', BookingQuery::fromArray(['status' => 'paid']), false);
    assert_same([['Online, deposit', 'Card (Viva)', 30000], ['Balance', 'Bank transfer', 49000]], array_map(static fn ($r) => [$r[2], $r[3], $r[5]], $payments['rows']));

    $bookings = BookingExport::build('bookings', BookingQuery::fromArray(['status' => 'pending_payment,paid']), false);
    assert_same(2, count($bookings['rows']));

    $res = http('GET', '/admin/bookings/export', [], ['type' => 'rooming', 'event' => 'island-fest']);
    assert_contains('bookings-rooming-island-fest-', $res->headers['Content-Disposition']);
    assert_same('Rooming list (for the hotel)', (string) simplexml_load_string((string) (static function () use ($res) {
        $tmp = tempnam(TEST_TMP, 'x');
        file_put_contents($tmp, $res->body);
        $z = new ZipArchive();
        $z->open($tmp);
        $xml = $z->getFromName('xl/workbook.xml');
        $z->close();
        return $xml;
    })())->sheets->sheet['name']);
});

test('back office: booker and code report counts each booking once per booker', function () {
    $viva = viva_setup();
    code_anna();
    App\Models\DiscountCode::save(['event_id' => null, 'code' => 'ANNA2', 'booker' => 'Anna P.', 'type' => 'fixed', 'amount' => 1000, 'per' => 'booking',
        'packages_json' => '[]', 'max_uses' => null, 'stackable' => 1, 'priority' => 5, 'active' => 1]);
    App\Models\DiscountCode::save(['event_id' => null, 'code' => 'UNUSED', 'booker' => 'Nikos', 'type' => 'percent', 'amount' => 10, 'per' => 'booking',
        'packages_json' => '[]', 'max_uses' => null, 'stackable' => 1, 'priority' => 0, 'active' => 1]);
    paid_booking($viva, 'deposit', [], ['code' => 'ANNA, ANNA2']);
    paid_booking($viva, 'full', [], ['code' => 'ANNA']);
    book('full'); // never paid: not counted

    $report = BookingReport::codes(null);
    $codes = array_column($report['codes'], null, 'code');
    assert_same([2, 4], [$codes['ANNA']['bookings'], $codes['ANNA']['persons']]);
    assert_same([1, 1000], [$codes['ANNA2']['bookings'], $codes['ANNA2']['discount']]);
    assert_same(0, $codes['UNUSED']['bookings'], 'unused codes are listed too');
    assert_same(1, count($report['bookers']));
    $anna = $report['bookers'][0];
    assert_same(['Anna P.', 2, 4, 2000, 30000 + 74500], [$anna['booker'], $anna['bookings'], $anna['persons'], $anna['discount'], $anna['paid']]);
    as_staff('staff');
    $page = http('GET', '/admin/reports/codes');
    assert_contains('Anna P.', $page->body);
    assert_contains('booker=Anna+P.', $page->body, 'a row opens the bookings table filtered by booker');
    $xlsx = http('GET', '/admin/reports/codes', [], ['format' => 'xlsx']);
    assert_same('ANNA', xlsx_rows($xlsx->body, 1)[1]['A']);
    assert_same('Anna P.', xlsx_rows($xlsx->body, 2)[1]['A']);
    $dash = http('GET', '/admin/events/island-fest/dashboard');
    assert_same(200, $dash->status);
    assert_contains('3-Day Pass', $dash->body);
    assert_contains('Top bookers', $dash->body);
});

test('back office: saved views and the column chooser are per user', function () {
    $viva = viva_setup();
    paid_booking($viva);
    as_staff('staff');
    post('/admin/bookings/views', ['name' => 'Open balances', 'return' => '/admin/bookings?status=deposit_paid&page=3&open=1']);
    $view = Database::one('SELECT * FROM saved_views');
    assert_same(['Open balances', 'status=deposit_paid', 0], [$view['name'], $view['query'], (int) $view['shared']]);
    post('/admin/bookings/columns', ['event' => 'island-fest', 'columns' => ['buyer', 'f:bed', 'a:tshirt', 'bogus;drop'], 'return' => '/admin/bookings?event=island-fest']);
    $page = http('GET', '/admin/bookings', [], ['event' => 'island-fest']);
    assert_contains('Bed preference', $page->body);
    assert_contains('Two singles', $page->body);
    assert_contains('L, L', $page->body, 't-shirt sizes of both attendees');
    assert_false(str_contains($page->body, 'sort=package'), 'unchosen columns are hidden');
    assert_contains('Open balances', $page->body);
});

test('back office: XLSX and CSV writers', function () {
    $x = (new XlsxWriter())->sheet('A/B: [test]', ['Text', 'Cents', 'N'], [["Tab\there & <tag>\x01", 12345, 7], [null, '', 0]], ['string', 'money', 'int']);
    $rows = xlsx_rows($x->toString());
    assert_same(['A' => "Tab\there & <tag>", 'B' => '123.45', 'C' => '7'], $rows[1]);
    assert_same('AA', XlsxWriter::column(27));
    assert_same("'=1+1", CsvWriter::safe('=1+1'));
    assert_same("'-cmd", CsvWriter::safe('-cmd'));
    assert_same('-12.50', CsvWriter::safe('-12.50'));
    assert_same("\xEF\xBB\xBFa,b\n1.50,\"x,y\"\n", CsvWriter::build(['a', 'b'], [[150, 'x,y']], ['money']));
});

test('back office: the search backfill migration fills bookings made before M4', function () {
    $viva = viva_setup();
    $b = paid_booking($viva);
    Database::query("UPDATE bookings SET search_text = ''");
    $fn = require SYSTEM_PATH . '/Migrations/0006_booking_search_backfill.php';
    $fn(Database::pdo());
    assert_contains(strtolower($b['ref']) . ' maria buyer maria@example.com', Booking::find((int) $b['id'])['search_text']);
});
