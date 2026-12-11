<?php

declare(strict_types=1);

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Migrator;
use App\Models\Event;
use App\Models\EventForm;
use App\Models\Setting;
use App\Services\Privacy\Anonymiser;
use App\Services\Privacy\Retention;
use App\Services\Privacy\SensitiveFields;

require_once __DIR__ . '/StaffBookingsTest.php';

/** The festival form with a sensitive free-text answer on each attendee card (allergies). */
function sensitive_form(): void
{
    $yaml = (string) file_get_contents(BASE_PATH . '/tests/fixtures/forms/island-dance-festival.yaml');
    $phone = '          - { type: phone, id: phone, label: { el: "Κινητό", en: "Mobile" }, required: true }';
    assert_contains($phone, $yaml);
    $yaml = str_replace($phone, $phone . "\n" . '          - { type: text, id: allergies, label: { el: "Αλλεργίες", en: "Allergies" }, sensitive: true }', $yaml);
    EventForm::save('island-fest', $yaml);
}

/** A paid booking by Maria (the signed-in buyer) whose second guest has a sensitive answer. */
function private_booking(FakeViva $viva): array
{
    sensitive_form();
    return paid_booking($viva, 'deposit', [
        guest(['full_name' => 'Maria Buyer', 'email' => 'maria@example.com', 'allergies' => '']),
        guest(['full_name' => 'Nikos Guest', 'email' => 'nikos@example.com', 'allergies' => 'Peanuts']),
    ]);
}

/** Move the event into the past, so its bookings no longer stop an account deletion. */
function event_is_over(): void
{
    Database::query("UPDATE events_index SET starts_at = '2020-06-01T07:00:00Z', ends_at = '2020-06-05T20:00:00Z'");
}

test('privacy: sealed answers round trip and are recognised', function () {
    installed_app();
    $sealed = SensitiveFields::seal(['a' => 'Peanuts', 'b' => 'keep', 'c' => '', 'd' => ['x', 'y']], ['a', 'c', 'd']);
    assert_true(SensitiveFields::isSealed($sealed['a']));
    assert_same('keep', $sealed['b']);
    assert_same('', $sealed['c'], 'empty answers stay empty');
    assert_false(str_contains((string) json_encode($sealed), 'Peanuts'));
    assert_same($sealed, SensitiveFields::seal($sealed, ['a', 'd']), 'sealing twice changes nothing');
    assert_same(['a' => 'Peanuts', 'b' => 'keep', 'c' => '', 'd' => ['x', 'y']], SensitiveFields::open($sealed));
    assert_false(SensitiveFields::isSealed(['$enc' => 'x', 'other' => 1]));
});

test('privacy: sensitive answers are encrypted at rest, masked for staff and in default exports', function () {
    $viva = viva_setup();
    $b = private_booking($viva);
    $raw = (string) Database::one('SELECT answers_json FROM attendees WHERE booking_id = ? AND position = 2', [$b['id']])['answers_json'];
    assert_false(str_contains($raw, 'Peanuts'), 'not stored in clear');
    assert_contains('$enc', $raw);

    as_staff('staff');
    $panel = http('GET', '/admin/bookings/' . $b['id'] . '/panel')->body;
    assert_false(str_contains($panel, 'Peanuts'));
    assert_contains('data-reveal-answer="allergies"', $panel);
    assert_false(str_contains($panel, 'name="answers[allergies]"'), 'not editable inline');
    $rows = xlsx_rows(http('GET', '/admin/bookings/export', [], ['type' => 'attendees'])->body);
    assert_false(in_array('Allergies', $rows[0], true), 'no sensitive column in the default export');

    post('/logout');
    sign_in_admin();
    $a = Database::one('SELECT id FROM attendees WHERE booking_id = ? AND position = 2', [$b['id']]);
    $res = http('POST', '/admin/bookings/' . $b['id'] . '/attendees/' . $a['id'] . '/reveal', [], [], [], ['HTTP_X_CSRF_TOKEN' => csrf_token()]);
    assert_same('Peanuts', json_decode($res->body, true)['answers']['allergies']);
    $rows = xlsx_rows(http('GET', '/admin/bookings/export', [], ['type' => 'attendees', 'sensitive' => '1'])->body);
    assert_true(in_array('Allergies', $rows[0], true));
    assert_contains('Peanuts', implode('|', $rows[2]));
});

test('privacy: the 0008 migration seals old answers and can be undone', function () {
    $viva = viva_setup();
    $b = private_booking($viva);
    $plain = json_encode(['allergies' => 'Peanuts', 'tshirt' => 'L']);
    Database::query('UPDATE attendees SET answers_json = ? WHERE booking_id = ? AND position = 2', [$plain, $b['id']]);
    $migration = require SYSTEM_PATH . '/Migrations/0008_seal_sensitive_answers.php';
    $migration(Database::pdo());
    $stored = json_decode((string) Database::one('SELECT answers_json FROM attendees WHERE booking_id = ? AND position = 2', [$b['id']])['answers_json'], true);
    assert_true(SensitiveFields::isSealed($stored['allergies']));
    assert_same('L', $stored['tshirt']);

    $migrator = new Migrator(Database::pdo(), SYSTEM_PATH . '/Migrations');
    $down = $migrator->downScripts(['0008_seal_sensitive_answers.php', '0007_privacy.sql']);
    assert_same(['0008_seal_sensitive_answers.php', '0007_privacy.sql'], array_keys($down), 'newest first');
    $down['0008_seal_sensitive_answers.php'](Database::pdo());
    assert_same(json_decode($plain, true), json_decode((string) Database::one('SELECT answers_json FROM attendees WHERE booking_id = ? AND position = 2', [$b['id']])['answers_json'], true));
});

test('privacy: a buyer downloads their data, including their people\'s ID numbers and sensitive answers', function () {
    $viva = viva_setup();
    $b = private_booking($viva);
    $res = http('GET', '/account/data');
    assert_contains('attachment; filename="my-data-', $res->headers['Content-Disposition']);
    $data = json_decode($res->body, true);
    assert_same('maria@example.com', $data['account']['email']);
    assert_false(isset($data['account']['password_hash']));
    assert_same($b['ref'], $data['bookings'][0]['ref']);
    assert_same('X1234567', $data['bookings'][0]['people'][1]['id_number']);
    assert_same('Peanuts', $data['bookings'][0]['people'][1]['answers']['Allergies']);
    assert_true(count($data['bookings'][0]['payments']) >= 1);
    assert_true(count($data['emails']) >= 1);
});

test('privacy: a buyer cannot delete their account before the event, and can afterwards', function () {
    $viva = viva_setup();
    $b = private_booking($viva);
    assert_contains(e(t('account.delete_blocked')), http('GET', '/account')->body);
    post('/account/delete', ['delete_password' => 'a long enough password']);
    assert_same('active', Database::one("SELECT status FROM users WHERE email = 'maria@example.com'")['status']);

    event_is_over();
    post('/account/delete', ['delete_password' => 'wrong password']);
    assert_same('active', Database::one("SELECT status FROM users WHERE email = 'maria@example.com'")['status'], 'needs the password');

    $res = post('/account/delete', ['delete_password' => 'a long enough password']);
    assert_same(302, $res->status);
    $user = Database::one('SELECT * FROM users WHERE id = ?', [$b['user_id']]);
    assert_same('disabled', $user['status']);
    assert_same(null, $user['password_hash']);
    assert_true($user['deleted_at'] !== null);
    assert_false(str_contains($user['email'], 'maria'));

    $after = Database::one('SELECT * FROM bookings WHERE id = ?', [$b['id']]);
    assert_true($after['anonymised_at'] !== null);
    assert_same($b['total_cents'], $after['total_cents'], 'amounts stay');
    assert_same($b['paid_cents'], $after['paid_cents']);
    foreach (Database::all('SELECT * FROM attendees WHERE booking_id = ?', [$b['id']]) as $a) {
        assert_same([null, null, null, null, null], [$a['name'], $a['email'], $a['phone'], $a['birth_date'], $a['id_doc_number']]);
        $answers = json_decode((string) $a['answers_json'], true);
        assert_same('L', $answers['tshirt'] ?? null, 'choices stay for the vendor\'s lists');
        assert_false(isset($answers['allergies']));
    }
    assert_false(str_contains((string) Database::one('SELECT search_text FROM bookings WHERE id = ?', [$b['id']])['search_text'], 'maria'));
    assert_same(0, (int) Database::one("SELECT COUNT(*) AS n FROM email_log WHERE \"to\" = 'maria@example.com'")['n']);
    assert_same(0, (int) Database::one('SELECT COUNT(*) AS n FROM payments WHERE booking_id = ? AND raw_json IS NOT NULL', [$b['id']])['n']);
    assert_same(302, post('/login', ['email' => 'maria@example.com', 'password' => 'a long enough password'])->status);
    assert_same(null, App\Core\Auth::user(), 'cannot sign in any more');
});

test('privacy: admins find a person by email, download their data and erase it', function () {
    $viva = viva_setup();
    $b = private_booking($viva);
    as_staff('admin');
    $html = http('GET', '/admin/settings', [], ['tab' => 'privacy', 'email' => 'nikos@example.com'])->body;
    assert_contains(t('privacy.no_account'), $html);
    assert_contains(e(t('privacy.attendee_cards', ['count' => 1])), $html);

    $data = json_decode(http('GET', '/admin/privacy/export', [], ['email' => 'nikos@example.com'])->body, true);
    assert_same('Nikos Guest', $data['attendee_in_other_bookings'][0]['name']);
    assert_same($b['ref'], $data['attendee_in_other_bookings'][0]['booking_ref']);

    post('/admin/privacy/erase', ['email' => 'nikos@example.com']);
    assert_same('Nikos Guest', Database::one('SELECT name FROM attendees WHERE booking_id = ? AND position = 2', [$b['id']])['name'], 'needs the tick');
    post('/admin/privacy/erase', ['email' => 'nikos@example.com', 'confirm' => '1']);
    assert_same(null, Database::one('SELECT name FROM attendees WHERE booking_id = ? AND position = 2', [$b['id']])['name']);
    assert_same('Maria Buyer', Database::one('SELECT name FROM attendees WHERE booking_id = ? AND position = 1', [$b['id']])['name'], 'only that person');
    assert_same(null, Database::one('SELECT anonymised_at FROM bookings WHERE id = ?', [$b['id']])['anonymised_at']);

    $html = http('GET', '/admin/settings', [], ['tab' => 'privacy', 'email' => 'maria@example.com'])->body;
    assert_contains(e(t('privacy.active_warning', ['count' => 1])), $html);
    post('/admin/privacy/erase', ['email' => 'maria@example.com', 'confirm' => '1']);
    assert_true(Database::one('SELECT anonymised_at FROM bookings WHERE id = ?', [$b['id']])['anonymised_at'] !== null);
    $audit = Database::one("SELECT * FROM audit_log WHERE entity = 'privacy' ORDER BY id DESC LIMIT 1");
    assert_false(str_contains((string) json_encode($audit), 'maria@'), 'the audit log does not keep the erased email');

    post('/admin/privacy/erase', ['email' => 'admin@example.com', 'confirm' => '1']);
    assert_same('active', Database::one("SELECT status FROM users WHERE email = 'admin@example.com'")['status'], 'staff accounts are not erased here');
});

test('privacy: retention erases the people of past events after the chosen months', function () {
    $viva = viva_setup();
    $b = private_booking($viva);
    Database::query("INSERT INTO booking_drafts (user_id, event_id, answers_json, updated_at) VALUES (?, ?, '{}', '2020-01-01T00:00:00Z')", [$b['user_id'], $b['event_id'] + 100]);

    // Nothing is set: data is kept.
    assert_same(0, Retention::apply('2030-01-01T00:00:00Z'));
    assert_same(0, (int) Database::one('SELECT COUNT(*) AS n FROM booking_drafts')['n'], 'stale drafts are removed anyway');

    Setting::set('privacy.retention_months', '12');
    $event = Event::find('island-fest');
    assert_same('2028-06-13T20:00:00Z', Retention::cutoff($event));
    assert_same(0, Retention::apply('2028-06-01T00:00:00Z'), 'not yet');
    assert_same(1, Retention::apply('2028-06-14T00:00:00Z'));
    assert_true(Database::one('SELECT anonymised_at FROM bookings WHERE id = ?', [$b['id']])['anonymised_at'] !== null);
    assert_same(0, Retention::apply('2028-06-15T00:00:00Z'), 'only once');

    // The event's own value wins over the default.
    $event['retention_months'] = 1;
    Event::save($event);
    assert_same('2027-07-13T20:00:00Z', Retention::cutoff(Event::find('island-fest')));
});

test('privacy: the event form and Settings → Privacy validate the retention months', function () {
    installed_app();
    sign_in_admin();
    post('/admin/settings/privacy', ['retention_months' => '0']);
    assert_same(null, Setting::get('privacy.retention_months'));
    post('/admin/settings/privacy', ['retention_months' => '24']);
    assert_same('24', Setting::get('privacy.retention_months'));
    assert_contains(t('privacy.request_title'), http('GET', '/admin/settings', [], ['tab' => 'privacy'])->body);
});
