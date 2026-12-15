<?php

declare(strict_types=1);

use App\Services\Forms\FormCheck;

function form_check_fixture(): string
{
    return (string) file_get_contents(BASE_PATH . '/tests/fixtures/forms/island-dance-festival.yaml');
}

test('form check: a valid form lists each package price and deposit on the date', function () {
    $r = FormCheck::run(form_check_fixture(), '2027-01-10');
    assert_true($r['ok']);
    $text = implode("\n", $r['lines']);
    assert_true(str_contains($text, 'three_day: 365.00 (Early Bird) per person, deposit 150.00 per person'), $text);
    assert_true(str_contains($text, 'five_day_love: not on sale'), $text);
});

test('form check: problems are listed with their paths and fail the check', function () {
    $r = FormCheck::run(str_replace('price_per: person', 'price_per: night', form_check_fixture()), '2027-01-10');
    assert_false($r['ok']);
    assert_true(str_contains(implode("\n", $r['lines']), '.price_per: use one of person, booking'));
});

test('form check: sample answers print the server quote, with a stand-in booker code', function () {
    $person = ['full_name' => 'A', 'id_document' => 'AB1', 'birth_date' => '1990-01-01', 'email' => 'a@example.com',
        'phone' => '+30 690 000 0000', 'tshirt' => 'M', 'bootcamp' => 'no'];
    $answers = ['package' => 'five_day_love', 'occupancy' => 'double_two', 'bed' => 'double', 'payment_option' => 'deposit',
        'code' => 'ANNA', 'terms' => '1', 'attendees' => [$person, $person], '_codes' => ['ANNA' => ['amount' => 500]]];
    $r = FormCheck::run(form_check_fixture(), '2027-02-14T10:00', $answers);
    assert_true($r['ok'], implode("\n", $r['lines']));
    assert_true(str_contains(implode("\n", $r['lines']), 'Total 1095.00, due now 300.00 (deposit), balance 795.00, persons 2'));
});

test('form check: an answer the form refuses fails the check', function () {
    $r = FormCheck::run(form_check_fixture(), '2027-02-15T10:00', ['package' => 'five_day_love']);
    assert_false($r['ok']);
});
