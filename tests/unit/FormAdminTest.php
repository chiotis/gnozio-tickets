<?php

declare(strict_types=1);

use App\Core\Database;
use App\Models\DiscountCode;
use App\Models\EventForm;

test('form admin: a new event shows the starter form, which is valid', function () {
    installed_app();
    sample_event();
    sign_in_admin();
    $page = http('GET', '/admin/events/island-fest/form');
    assert_same(200, $page->status);
    assert_contains('data-form-builder', $page->body);
    assert_contains('package_select', $page->body);
    assert_contains('data-form-editor', http('GET', '/admin/events/island-fest/form', [], ['mode' => 'yaml'])->body);
    App\Services\Forms\FormDefinition::fromYaml(EventForm::starter());
});

test('form admin: saving checks the YAML and keeps the old form on errors', function () {
    installed_app();
    sample_event();
    sign_in_admin();
    $good = (string) file_get_contents(BASE_PATH . '/tests/fixtures/forms/island-dance-festival.yaml');
    $res = post('/admin/events/island-fest/form', ['yaml' => $good]);
    assert_same('/admin/events/island-fest/form?mode=yaml', $res->headers['Location']);
    assert_same($good, EventForm::yaml('island-fest'));
    $res = post('/admin/events/island-fest/form', ['yaml' => str_replace('price: 36000', 'price: 360.00', $good)]);
    assert_same(422, $res->status);
    assert_contains('tiers[0].price: must be a whole number of cents', $res->body);
    assert_same($good, EventForm::yaml('island-fest'), 'nothing written');
});

test('form admin: preview renders the form as on a chosen date, and quotes without saving', function () {
    installed_app();
    sample_event();
    sign_in_admin();
    $yaml = (string) file_get_contents(BASE_PATH . '/tests/fixtures/forms/island-dance-festival.yaml');
    $data = json_decode(post('/admin/events/island-fest/form/preview', ['yaml' => $yaml, 'at' => '2027-02-14T12:00'])->body, true);
    assert_true($data['ok']);
    assert_contains('5-Day Pass LOVE OFFER', $data['html']);
    $data = json_decode(post('/admin/events/island-fest/form/preview', ['yaml' => "steps: nope\n"])->body, true);
    assert_false($data['ok']);
    assert_true(count($data['errors']) > 0);
    $data = json_decode(post('/admin/events/island-fest/form/quote', ['yaml' => $yaml, 'at' => '2027-05-05T12:00',
        'answers' => ['package' => 'full', 'quantity' => '2']])->body, true);
    assert_same('260 €', $data['total']);
    assert_same(null, EventForm::yaml('island-fest'));
    assert_same(0, (int) Database::one('SELECT COUNT(*) AS n FROM booking_drafts')['n']);
});

test('codes admin: create, validate, edit and delete', function () {
    installed_app();
    sample_event();
    sign_in_admin();
    assert_same(200, http('GET', '/admin/codes')->status);
    post('/admin/codes', ['code' => ' anna ', 'booker' => 'Anna P.', 'type' => 'fixed', 'amount' => '5,00', 'per' => 'booking', 'stackable' => '1', 'active' => '1', 'packages' => 'three_day, five_day, BAD ID']);
    $c = Database::one('SELECT * FROM discount_codes');
    assert_same('ANNA', $c['code']);
    assert_same(500, (int) $c['amount']);
    assert_same('["three_day","five_day"]', $c['packages_json']);
    post('/admin/codes', ['code' => 'ANNA', 'type' => 'fixed', 'amount' => '3']);
    assert_same(1, (int) Database::one('SELECT COUNT(*) AS n FROM discount_codes')['n'], 'duplicate refused');
    post('/admin/codes', ['code' => 'HALF', 'type' => 'percent', 'amount' => '150']);
    assert_same(1, (int) Database::one('SELECT COUNT(*) AS n FROM discount_codes')['n'], 'over 100% refused');
    post('/admin/codes/' . $c['id'], ['code' => 'ANNA', 'booker' => 'Anna Papadopoulou', 'type' => 'percent', 'amount' => '10', 'active' => '1']);
    $c = DiscountCode::find((int) $c['id']);
    assert_same('percent', $c['type']);
    assert_same(10, (int) $c['amount']);
    assert_contains('Anna Papadopoulou', http('GET', '/admin/codes')->body);
    post('/admin/codes/' . $c['id'] . '/delete');
    assert_same(null, DiscountCode::find((int) $c['id']));
});

test('codes admin: the table shows whether a code combines and is active', function () {
    installed_app();
    sign_in_admin();
    post('/admin/codes', ['code' => 'DUO', 'type' => 'fixed', 'amount' => '5', 'per' => 'booking', 'stackable' => '1', 'active' => '1']);
    post('/admin/codes', ['code' => 'SOLO', 'type' => 'fixed', 'amount' => '5', 'per' => 'booking']);
    post('/admin/codes', ['code' => 'OLD', 'type' => 'fixed', 'amount' => '5', 'per' => 'booking', 'active' => '1', 'valid_until' => '2020-01-01T10:00']);
    $body = http('GET', '/admin/codes')->body;
    $row = static function (string $code) use ($body): string {
        preg_match('~<tr[^>]*>\s*<td[^>]*>' . $code . '</td>.*?</tr>~s', $body, $m);
        return $m[0] ?? '';
    };
    assert_contains(t('app.yes'), $row('DUO'));
    assert_contains(t('codes.status.active'), $row('DUO'));
    assert_contains(t('app.no'), $row('SOLO'));
    assert_contains(t('codes.status.inactive'), $row('SOLO'));
    assert_contains(t('codes.status.expired'), $row('OLD'));
});

test('codes admin: buyers cannot reach it', function () {
    installed_app();
    App\Models\User::createBuyer('B', 'b@example.com', 'a long enough password', 'el');
    post('/login', ['email' => 'b@example.com', 'password' => 'a long enough password']);
    assert_same(403, http('GET', '/admin/codes')->status);
    assert_same(403, http('GET', '/admin/events/island-fest/form')->status);
});
