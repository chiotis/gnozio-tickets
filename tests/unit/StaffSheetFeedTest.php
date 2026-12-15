<?php

declare(strict_types=1);

use App\Core\Database;
use App\Models\Event;
use App\Models\SheetFeed;

require_once __DIR__ . '/StaffBookingsTest.php';

function sheet_token(): string
{
    return (string) (SheetFeed::forEvent(Event::id('island-fest'))['token'] ?? '');
}

test('google sheet: an admin turns the link on and the sheet reads every person with all fields', function () {
    $viva = viva_setup();
    $b = paid_booking($viva, 'deposit', [guest(['full_name' => 'Maria Buyer', 'email' => 'maria@example.com']), guest(['full_name' => '=HYPERLINK("x")'])]);
    as_staff('admin');
    assert_same('', sheet_token(), 'off by default');
    assert_same(404, http('GET', '/sheet/' . str_repeat('a', 48))->status);

    post('/admin/events/island-fest/sheet', ['action' => 'enable']);
    $token = sheet_token();
    assert_same(48, strlen($token));
    $tab = http('GET', '/admin/events/island-fest', [], ['tab' => 'sheet'])->body;
    assert_contains('/sheet/' . $token, $tab, 'the link is shown');
    assert_contains('function syncBookings', $tab, 'with the Apps Script, link filled in');
    assert_false(str_contains($tab, '__FEED_URL__'));

    post('/logout');
    $res = http('GET', '/sheet/' . $token);
    assert_same(200, $res->status, 'no sign-in needed: the token is the credential');
    assert_same('no-store', $res->headers['Cache-Control']);
    $data = json_decode($res->body, true);
    assert_same(['Ref', '#', 'Name'], array_slice($data['header'], 0, 3));
    assert_same(2, count($data['rows']), 'one row per person');
    assert_same([$b['ref'], $b['ref']], array_column($data['rows'], 0));
    assert_same('=HYPERLINK("x")', $data['rows'][1][2], 'raw text; the script defuses formulas');
    $flat = json_encode($data['rows'], JSON_UNESCAPED_UNICODE);
    assert_contains('X1234567', $flat, 'sensitive fields are included (client decision)');
    $total = array_search('Total', $data['header'], true);
    assert_true(750 == $data['rows'][0][$total], 'money as euros, not cents');
    assert_same('money', $data['types'][$total]);
    $feed = SheetFeed::forEvent(Event::id('island-fest'));
    assert_same(1, (int) $feed['fetch_count']);
    assert_true($feed['last_fetch_at'] !== null);
});

test('google sheet: a new link stops the old one, switching off stops both; staff cannot change it', function () {
    viva_setup();
    as_staff('admin');
    post('/admin/events/island-fest/sheet', ['action' => 'enable']);
    $old = sheet_token();
    post('/admin/events/island-fest/sheet', ['action' => 'rotate']);
    $new = sheet_token();
    assert_true($old !== $new);
    assert_same(404, http('GET', '/sheet/' . $old)->status, 'the old link is dead at once');
    assert_same(200, http('GET', '/sheet/' . $new)->status);
    assert_same('sheet_rotate', Database::one("SELECT action FROM audit_log WHERE entity = 'event' ORDER BY id DESC LIMIT 1")['action']);

    as_staff('staff');
    assert_true(post('/admin/events/island-fest/sheet', ['action' => 'disable'])->status !== 302 || sheet_token() === $new, 'staff are refused');
    assert_same($new, sheet_token());

    as_staff('admin');
    post('/admin/events/island-fest/sheet', ['action' => 'disable']);
    assert_same('', sheet_token());
    assert_same(404, http('GET', '/sheet/' . $new)->status);
    assert_same(404, http('GET', '/sheet/not-a-token')->status);
});
