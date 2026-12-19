<?php

declare(strict_types=1);

use App\Services\Forms\Conditions;
use App\Services\Forms\FormDefinition;
use App\Services\Forms\FormException;
use App\Services\Forms\FormValidator;
use App\Services\Pricing\PricingEngine;

function festival_form(): FormDefinition
{
    static $form = null;
    return $form ??= FormDefinition::fromYaml((string) file_get_contents(BASE_PATH . '/tests/fixtures/forms/island-dance-festival.yaml'));
}

function athens(string $date): DateTimeImmutable
{
    return new DateTimeImmutable($date, new DateTimeZone('Europe/Athens'));
}

function person(array $extra = []): array
{
    return $extra + ['full_name' => 'Anna Test', 'id_document' => 'AB123456', 'birth_date' => '1990-05-01',
        'email' => 'anna@example.com', 'phone' => '+30 690 000 0000', 'tshirt' => 'M', 'bootcamp' => 'no', 'boat_trip' => 'no'];
}

/** ANNA: the booker code from the reference case (−5 per booking, stackable). */
function anna_code(array $over = []): array
{
    return ['ANNA' => $over + ['id' => 1, 'code' => 'ANNA', 'booker' => 'Anna P.', 'type' => 'fixed', 'amount' => 500, 'per' => 'booking',
        'valid_from' => null, 'valid_until' => null, 'packages' => [], 'max_uses' => null, 'uses' => 0, 'stackable' => true, 'priority' => 10, 'active' => true]];
}

/** Validate like the server does, then quote. */
function priced(array $answers, string $at, array $codes = [], array $remaining = []): array
{
    $answers += ['terms' => '1'];
    [$clean, $errors] = FormValidator::validate(festival_form(), $answers, athens($at));
    return [PricingEngine::quote(festival_form(), $clean, athens($at), $codes, $remaining), $errors, $clean];
}

// ------------------------------------------------------------ worked examples (BOOKING_FORM.md §8)

test('pricing: Full Pass on 15/12/26 with bootcamp and boat trip = 225, full only', function () {
    [$q, $errors] = priced(['package' => 'full', 'quantity' => '1', 'attendees' => [person(['bootcamp' => 'yes', 'boat_trip' => 'yes'])], 'payment_option' => 'deposit'], '2026-12-15 12:00');
    assert_same([], $errors);
    assert_same(22500, $q->totalCents);
    assert_same(22500, $q->dueNowCents);
    assert_same(null, $q->depositCents, 'Full Pass has no deposit');
    assert_same('Super Early Bird', $q->tier['label']);
});

test('pricing: Full Pass ×3 on 10/3/27, one takes the boat trip = 435', function () {
    [$q, $errors] = priced(['package' => 'full', 'quantity' => '3', 'attendees' => [person(['boat_trip' => 'yes']), person(), person()]], '2027-03-10 12:00');
    assert_same([], $errors);
    assert_same(3, $q->persons);
    assert_same(43500, $q->totalCents);
    assert_same(43500, $q->dueNowCents);
});

test('pricing: 3-Day single room on 10/1/27 with deposit = 415, 150 now', function () {
    [$q, $errors] = priced(['package' => 'three_day', 'occupancy' => 'single', 'attendees' => [person()], 'payment_option' => 'deposit'], '2027-01-10 12:00');
    assert_same([], $errors);
    assert_same(41500, $q->totalCents);
    assert_same(15000, $q->dueNowCents);
    assert_same(26500, $q->balanceCents);
    assert_same(['package', 'surcharge'], array_column($q->lines, 'kind'));
    assert_same(2, $q->lines[1]['quantity'], '25 × 2 nights × 1 person');
});

test('pricing: the deposit is the same in every price tier; only the total and balance rise', function () {
    $answers = ['package' => 'five_day', 'occupancy' => 'double_two', 'bed' => 'any', 'attendees' => [person(), person()], 'payment_option' => 'deposit'];
    $seen = [];
    foreach (['2026-12-20' => 112000, '2027-03-10' => 116000, '2027-05-20' => 119000] as $day => $total) {
        [$q, $errors] = priced($answers, $day . ' 12:00');
        assert_same([], $errors);
        assert_same($total, $q->totalCents, "total on $day");
        assert_same(50000, $q->dueNowCents, "deposit on $day is 2 × 250");
        assert_same($total - 50000, $q->balanceCents, "balance on $day");
    }
});

test('pricing: 5-Day two in a double on 10/2/27 with ANNA and deposit = 1,145, 500 now', function () {
    [$q, $errors] = priced(['package' => 'five_day', 'occupancy' => 'double_two', 'bed' => 'twins', 'attendees' => [person(), person()], 'code' => 'anna', 'payment_option' => 'deposit'], '2027-02-10 12:00', anna_code());
    assert_same([], $errors);
    assert_same(114500, $q->totalCents);
    assert_same(50000, $q->dueNowCents);
    assert_same('Anna P.', $q->codes[0]['booker']);
    assert_same(500, $q->codes[0]['amount_cents']);
});

test('pricing: 5-Day Pass LOVE OFFER on 14/2/27 with ANNA and deposit = 1,095, 300 now', function () {
    [$q, $errors] = priced(['package' => 'five_day_love', 'occupancy' => 'double_two', 'bed' => 'double', 'attendees' => [person(), person()], 'code' => 'ANNA', 'payment_option' => 'deposit'], '2027-02-14 09:00', anna_code());
    assert_same([], $errors);
    assert_same(109500, $q->totalCents, '2 x 575 - 50 - 5');
    assert_same(30000, $q->dueNowCents);
    assert_same(['package', 'discount', 'code'], array_column($q->lines, 'kind'));
    assert_same([-5000, -500], [$q->lines[1]['total_cents'] ?? null, $q->lines[2]['total_cents'] ?? null]);
});

test('pricing: 3-Day Pass LOVE OFFER on 14/2/27 with ANNA = 695, deposit 300 or full', function () {
    $answers = ['package' => 'three_day_love', 'occupancy' => 'double_two', 'bed' => 'double', 'attendees' => [person(), person()], 'code' => 'ANNA'];
    [$q] = priced($answers + ['payment_option' => 'full'], '2027-02-14 23:30', anna_code());
    assert_same(69500, $q->totalCents);
    assert_same(69500, $q->dueNowCents);
    [$q] = priced($answers + ['payment_option' => 'deposit'], '2027-02-14 23:30', anna_code());
    assert_same(30000, $q->dueNowCents);
});

test('pricing: 5-Day quad on 5/5/27, two of four take bootcamp, full = 2,460', function () {
    [$q, $errors] = priced(['package' => 'five_day', 'occupancy' => 'quad', 'attendees' => [person(['bootcamp' => 'yes']), person(['bootcamp' => 'yes']), person(), person()], 'payment_option' => 'full'], '2027-05-05 12:00');
    assert_same([], $errors);
    assert_same(246000, $q->totalCents);
    assert_same(246000, $q->dueNowCents);
});

test('pricing: Love Offer on 15/2/27 is not shown and the server rejects it', function () {
    $at = athens('2027-02-15 00:00:01');
    assert_false(isset(festival_form()->availablePackages($at)['five_day_love']));
    assert_true(isset(festival_form()->availablePackages(athens('2027-02-14 12:00'))['five_day_love']));
    [$q, $errors] = priced(['package' => 'five_day_love', 'occupancy' => 'double_two', 'bed' => 'double', 'attendees' => [person(), person()]], '2027-02-15 00:00:01');
    assert_same('book.error.package_unavailable', $errors['package'] ?? null);
    assert_same(0, $q->totalCents);
    $q = PricingEngine::quote(festival_form(), ['package' => 'five_day_love', 'occupancy' => 'double_two'], $at);
    assert_same('book.error.package_unavailable', $q->errors[0]['key']);
});

// ------------------------------------------------------------ rules around the examples

test('pricing: tiers change at midnight Athens time, and the next price is known', function () {
    $form = festival_form();
    assert_same(36000, $form->tier('three_day', athens('2026-12-31 23:59:59'))['price']);
    assert_same(36500, $form->tier('three_day', athens('2027-01-01 00:00:00'))['price']);
    assert_same(36500, $form->tier('three_day', athens('2026-12-31 23:30:00')->setTimezone(new DateTimeZone('UTC'))->modify('+1 hour'))['price'], 'UTC times are compared in Athens time');
    assert_same(36500, $form->tier('three_day', athens('2026-12-20'))['next']['price']);
    assert_same(null, $form->tier('three_day', athens('2027-06-04 00:00')), 'closed after its last tier');
    assert_false($form->packageAvailable('three_day', athens('2027-06-04 00:00')));
    assert_true($form->packageAvailable('full', athens('2027-06-10 12:00')));
});

test('pricing: love offers are pinned on top while they run', function () {
    $ids = array_keys(festival_form()->availablePackages(athens('2027-02-14 12:00')));
    assert_same(['three_day_love', 'five_day_love', 'full', 'three_day', 'five_day'], $ids);
});

test('pricing: a code limited to a package also applies to its offer package (tiers_from)', function () {
    $answers = ['package' => 'five_day_love', 'occupancy' => 'double_two', 'bed' => 'double', 'attendees' => [person(), person()], 'code' => 'ANNA', 'payment_option' => 'full'];
    [$q, $errors] = priced($answers, '2027-02-14 12:00', anna_code(['packages' => ['five_day']]));
    assert_same([], $errors);
    assert_same([], $q->errors);
    assert_same(109500, $q->totalCents);
    [$q] = priced($answers, '2027-02-14 12:00', anna_code(['packages' => ['three_day']]));
    assert_same('book.error.code_not_for_package', $q->errors[0]['key'] ?? null);
    [$q] = priced($answers, '2027-02-14 12:00', anna_code(['packages' => ['five_day_love']]));
    assert_same([], $q->errors, 'naming the offer package itself still works');
});

test('pricing: love offer locks the room to a double with a double bed', function () {
    [, $errors] = priced(['package' => 'three_day_love', 'occupancy' => 'triple', 'attendees' => [person(), person(), person()]], '2027-02-14 12:00');
    assert_same('book.error.not_with_package', $errors['occupancy'] ?? null);
    [, $errors] = priced(['package' => 'three_day_love', 'occupancy' => 'double_two', 'bed' => 'twins', 'attendees' => [person(), person()]], '2027-02-14 12:00');
    assert_same('book.error.not_with_package', $errors['bed'] ?? null);
});

test('pricing: hidden answers are dropped and never priced', function () {
    // A Full Pass buyer cannot sneak in a single-room surcharge; a 3-Day buyer cannot add the boat trip.
    [$q, , $clean] = priced(['package' => 'full', 'quantity' => '1', 'occupancy' => 'single', 'attendees' => [person()]], '2027-01-10 12:00');
    assert_false(isset($clean['occupancy']));
    assert_same(10000, $q->totalCents);
    [$q, , $clean] = priced(['package' => 'three_day', 'occupancy' => 'single', 'attendees' => [person(['boat_trip' => 'yes'])]], '2027-01-10 12:00');
    assert_false(isset($clean['attendees'][0]['boat_trip']));
    assert_same(41500, $q->totalCents);
});

test('pricing: a room upgrade priced per person per night, not offered for a single room', function () {
    $yaml = <<<YAML
version: 1
currency: EUR
steps:
  - id: a
    blocks:
      - type: package_select
        id: package
        options:
          - { id: three_day, nights: 2, price_per: person, tiers: [{ price: 38500, until: "2027-06-03" }] }
          - { id: five_day, nights: 4, price_per: person, tiers: [{ price: 58000, until: "2027-06-03" }] }
      - type: occupancy_select
        id: occupancy
        required: true
        options:
          - { id: single, persons: 1, surcharge: { amount: 3000, per: person_night } }
          - { id: double_two, persons: 2 }
      - type: option_select
        id: upgrade
        visible_if: { field: occupancy, not_in: [single] }
        options:
          - { id: standard, label: "Standard room" }
          - { id: junior_suite, label: "Junior suite", price: 2500, per: person_night }
          - { id: pool_suite, label: "Private pool suite", price: 4500, per: night }
      - type: attendees
        id: attendees
        count_from: [occupancy]
        fields:
          - { type: text, id: full_name, required: true }
YAML;
    $form = FormDefinition::fromYaml($yaml);
    $at = athens('2027-01-10 12:00');
    $two = [['full_name' => 'A'], ['full_name' => 'B']];
    $quote = function (array $answers) use ($form, $at) {
        [$clean, $errors] = FormValidator::validate($form, $answers, $at);
        assert_same([], $errors);
        return [PricingEngine::quote($form, $clean, $at), $clean];
    };
    // 3-Day, two in a double, junior suite: 2 × 385 + 25 × 2 nights × 2 people = 870.
    [$q] = $quote(['package' => 'three_day', 'occupancy' => 'double_two', 'upgrade' => 'junior_suite', 'attendees' => $two]);
    assert_same(87000, $q->totalCents);
    assert_same(4, $q->lines[1]['quantity'], '2 nights × 2 people');
    assert_same(['nights' => 2, 'persons' => 2, 'per' => 'person_night'], $q->lines[1]['detail']);
    // 5-Day, pool suite priced per night (per room): 2 × 580 + 45 × 4 = 1,340.
    [$q] = $quote(['package' => 'five_day', 'occupancy' => 'double_two', 'upgrade' => 'pool_suite', 'attendees' => $two]);
    assert_same(134000, $q->totalCents);
    assert_same(4, $q->lines[1]['quantity']);
    // The standard room costs nothing extra.
    [$q] = $quote(['package' => 'three_day', 'occupancy' => 'double_two', 'upgrade' => 'standard', 'attendees' => $two]);
    assert_same(77000, $q->totalCents);
    // A single room cannot be upgraded: the answer is dropped, only the single surcharge is priced.
    [$q, $clean] = $quote(['package' => 'three_day', 'occupancy' => 'single', 'upgrade' => 'pool_suite', 'attendees' => [['full_name' => 'A']]]);
    assert_false(isset($clean['upgrade']));
    assert_same(38500 + 6000, $q->totalCents);
    assert_same(['package', 'surcharge'], array_column($q->lines, 'kind'));
});

test('pricing: attendee count follows the room or the quantity', function () {
    [, $errors, $clean] = priced(['package' => 'three_day', 'occupancy' => 'triple', 'attendees' => [person(), person(), person(), person()]], '2027-01-10 12:00');
    assert_same(3, count($clean['attendees']), 'extra cards are dropped');
    [, $errors] = priced(['package' => 'three_day', 'occupancy' => 'triple', 'attendees' => [person(), person()]], '2027-01-10 12:00');
    assert_same('validation.required', $errors['attendees.2.full_name'] ?? null);
    [, $errors] = priced(['package' => 'full', 'quantity' => '11', 'attendees' => []], '2027-01-10 12:00');
    assert_same('validation.max', $errors['quantity'] ?? null);
});

test('pricing: required questions and formats are checked per attendee', function () {
    [, $errors] = priced(['package' => 'three_day', 'occupancy' => 'double_two', 'attendees' => [person(['email' => 'nope', 'tshirt' => 'XXXL']), person(['bootcamp' => ''])]], '2027-01-10 12:00');
    assert_same('validation.required', $errors['bed'] ?? null, 'bed preference is mandatory for a double');
    assert_same('validation.email', $errors['attendees.0.email'] ?? null);
    assert_same('validation.choice', $errors['attendees.0.tshirt'] ?? null);
    assert_same('validation.required', $errors['attendees.1.bootcamp'] ?? null, 'yes/no must be answered');
    [, $errors] = priced(['package' => 'full', 'quantity' => '1', 'attendees' => [person(['tshirt' => ''])], 'terms' => ''], '2027-01-10 12:00');
    assert_false(isset($errors['attendees.0.tshirt']), 'no T-shirt with the Full Pass');
    assert_same('validation.required', $errors['terms'] ?? null);
});

test('pricing: discount codes: unknown, wrong package, used up, expired, two non-combinable codes', function () {
    $base = ['package' => 'three_day', 'occupancy' => 'single', 'attendees' => [person()]];
    [$q] = priced($base + ['code' => 'NOPE'], '2027-01-10 12:00', anna_code());
    assert_same('book.error.code_invalid', $q->errors[0]['key']);
    assert_same(41500, $q->totalCents);
    [$q] = priced($base + ['code' => 'ANNA'], '2027-01-10 12:00', anna_code(['packages' => ['full']]));
    assert_same('book.error.code_not_for_package', $q->errors[0]['key']);
    [$q] = priced($base + ['code' => 'ANNA'], '2027-01-10 12:00', anna_code(['max_uses' => 3, 'uses' => 3]));
    assert_same('book.error.code_used_up', $q->errors[0]['key']);
    [$q] = priced($base + ['code' => 'ANNA'], '2027-01-10 12:00', anna_code(['valid_until' => '2027-01-01T00:00:00Z']));
    assert_same('book.error.code_invalid', $q->errors[0]['key']);
    $two = anna_code() + ['TEN' => ['id' => 2, 'code' => 'TEN', 'booker' => null, 'type' => 'percent', 'amount' => 10, 'per' => 'booking',
        'valid_from' => null, 'valid_until' => null, 'packages' => [], 'max_uses' => null, 'uses' => 0, 'stackable' => false, 'priority' => 0, 'active' => true]];
    // One combinable code is enough: ANNA (combinable) goes with TEN (not combinable).
    [$q] = priced($base + ['code' => 'ANNA,TEN'], '2027-01-10 12:00', $two);
    assert_same([], $q->errors, 'one combinable code is enough');
    assert_same(36900, $q->totalCents);
    // Two codes that are both not combinable cannot be used together.
    $two['ANNA']['stackable'] = false;
    [$q] = priced($base + ['code' => 'ANNA,TEN'], '2027-01-10 12:00', $two);
    assert_same('book.error.codes_not_stackable', $q->errors[0]['key']);
    $two['ANNA']['stackable'] = true;
    $two['TEN']['stackable'] = true;
    [$q] = priced($base + ['code' => 'ANNA, TEN'], '2027-01-10 12:00', $two);
    assert_same([], $q->errors);
    // ANNA first (priority 10): 415 − 5 = 410; then 10% of 410 = 41 → 369.
    assert_same(36900, $q->totalCents);
});

test('pricing: two codes may be separated by a space, &, +, ; or / as well as a comma', function () {
    $base = ['package' => 'three_day', 'occupancy' => 'single', 'attendees' => [person()]];
    $two = anna_code() + ['TEN' => ['id' => 2, 'code' => 'TEN', 'booker' => null, 'type' => 'percent', 'amount' => 10, 'per' => 'booking',
        'valid_from' => null, 'valid_until' => null, 'packages' => [], 'max_uses' => null, 'uses' => 0, 'stackable' => true, 'priority' => 0, 'active' => true]];
    foreach (['anna ten', 'ANNA & TEN', 'anna+ten', 'ANNA; TEN', 'anna / ten', ' ANNA,, TEN '] as $entered) {
        [$q, $errors] = priced($base + ['code' => $entered], '2027-01-10 12:00', $two);
        assert_false(isset($errors['code']), "{$entered}: accepted");
        assert_same([], $q->errors, $entered);
        assert_same(36900, $q->totalCents, $entered);
    }
});

test('pricing: percent codes round half up and totals never go below zero', function () {
    $codes = ['HALF' => ['id' => 3, 'code' => 'HALF', 'booker' => null, 'type' => 'percent', 'amount' => 33, 'per' => 'booking',
        'valid_from' => null, 'valid_until' => null, 'packages' => [], 'max_uses' => null, 'uses' => 0, 'stackable' => true, 'priority' => 0, 'active' => true]];
    [$q] = priced(['package' => 'full', 'quantity' => '1', 'attendees' => [person()], 'code' => 'HALF'], '2026-12-15 12:00', $codes);
    assert_same(9500 - 3135, $q->totalCents, '33% of 95.00 = 31.35');
    [$q] = priced(['package' => 'full', 'quantity' => '1', 'attendees' => [person()], 'code' => 'ANNA'], '2026-12-15 12:00', anna_code(['amount' => 50000]));
    assert_same(0, $q->totalCents);
});

test('pricing: quotas: sold out, not enough, few left', function () {
    $yaml = str_replace("quotas: {}", "quotas: { bootcamp: 10 }", (string) file_get_contents(BASE_PATH . '/tests/fixtures/forms/island-dance-festival.yaml'));
    $yaml = str_replace("        input: yes_no\n        required: true\n      - type: addon", "        input: yes_no\n        required: true\n        quota: bootcamp\n      - type: addon", $yaml);
    $form = FormDefinition::fromYaml($yaml);
    $answers = ['package' => 'five_day', 'occupancy' => 'double_two', 'bed' => 'any', 'attendees' => [person(['bootcamp' => 'yes']), person(['bootcamp' => 'yes'])]];
    [$clean] = FormValidator::validate($form, $answers, athens('2027-01-10'));
    $q = PricingEngine::quote($form, $clean, athens('2027-01-10'), [], ['bootcamp' => 0]);
    assert_same('book.error.sold_out', $q->errors[0]['key']);
    $q = PricingEngine::quote($form, $clean, athens('2027-01-10'), [], ['bootcamp' => 1]);
    assert_same('book.error.not_enough', $q->errors[0]['key']);
    $q = PricingEngine::quote($form, $clean, athens('2027-01-10'), [], ['bootcamp' => 4]);
    assert_same([], $q->errors);
    assert_same('book.warning.few_left', $q->warnings[0]['key']);
    assert_same(2, $q->demands['bootcamp']);
});

// ------------------------------------------------------------ form schema

test('forms: the reference form is valid and has a stable hash', function () {
    $form = festival_form();
    assert_same(5, count($form->packages()));
    assert_same(64, strlen($form->hash));
    assert_same($form->package('three_day')['tiers'], $form->package('three_day_love')['tiers'], 'tiers_from copies the tiers');
});

test('forms: schema errors name the path and what is expected', function () {
    $e = assert_throws(FormException::class, fn () => FormDefinition::fromYaml("version: 1\nsteps:\n  - id: a\n    blocks:\n      - type: package_select\n        id: package\n        options:\n          - id: p\n            tiers:\n              - { price: 95.5, until: \"2026-12-31\" }\n              - { price: 100, until: \"2026-12-01\" }\n      - type: wat\n        id: x\n      - type: text\n        id: y\n        visible_if: { field: nope, eq: 1 }\n"));
    $all = implode("\n", $e->errors());
    assert_contains('steps[0].blocks[0].options[0].tiers[0].price: must be a whole number of cents', $all);
    assert_contains('tiers[1].until: tiers must be in date order', $all);
    assert_contains("steps[0].blocks[1].type: unknown type 'wat'", $all);
    assert_contains("steps[0].blocks[2].visible_if: refers to unknown field 'nope'", $all);
    $e = assert_throws(FormException::class, fn () => FormDefinition::fromYaml("steps:\n  - id: a\n    blocks:\n      - { type: text, id: a }\n      - { type: text, id: a }\n"));
    assert_contains("'a' is used twice", implode("\n", $e->errors()));
    assert_contains('exactly one package_select', implode("\n", $e->errors()));
    $e = assert_throws(FormException::class, fn () => FormDefinition::fromYaml("steps:\n  - id: [\n"));
    assert_contains('YAML:', $e->errors()[0]);
});

test('forms: a pass may have its own dates; they must be days in order', function () {
    $pkg = static fn (string $extra): string => "steps:\n  - id: a\n    blocks:\n      - type: package_select\n        id: package\n        options:\n          - id: p\n            tiers: [{ price: 100 }]\n" . $extra;
    $form = FormDefinition::fromYaml($pkg("            starts_on: \"2027-06-11\"\n            ends_on: \"2027-06-13\"\n"));
    assert_same('2027-06-11', $form->package('p')['starts_on']);
    $all = implode("\n", assert_throws(FormException::class, fn () => FormDefinition::fromYaml($pkg("            starts_on: \"2027-06-13\"\n            ends_on: \"2027-06-11\"\n")))->errors());
    assert_contains('options[0].ends_on: must not be before starts_on', $all);
    $all = implode("\n", assert_throws(FormException::class, fn () => FormDefinition::fromYaml($pkg("            starts_on: \"11/6/2027\"\n")))->errors());
    assert_contains('options[0].starts_on: use a date like', $all);
    $all = implode("\n", assert_throws(FormException::class, fn () => FormDefinition::fromYaml($pkg("            ends_on: \"2027-06-13\"\n")))->errors());
    assert_contains('options[0].ends_on: set starts_on too', $all);
    assert_same('11–13 June 2027', format_days('2027-06-11', '2027-06-13'));
    assert_same('30 June – 2 July 2027', format_days('2027-06-30', '2027-07-02'));
    assert_same('11 June 2027', format_days('2027-06-11'));
});

// ------------------------------------------------------------ conditions (shared with JS)

test('conditions: shared PHP/JS cases', function () {
    $cases = json_decode((string) file_get_contents(BASE_PATH . '/tests/fixtures/conditions.json'), true);
    assert_true(count($cases) > 20);
    foreach ($cases as $c) {
        assert_same($c['expect'], Conditions::evaluate($c['if'], $c['answers'], $c['self'] ?? null), $c['name']);
    }
});

test('conditions: shape problems are reported', function () {
    assert_same(null, Conditions::problem(['field' => 'a', 'eq' => 1]));
    assert_true(Conditions::problem(['field' => 'a']) !== null);
    assert_true(Conditions::problem(['field' => 'a', 'eq' => 1, 'ne' => 2]) !== null);
    assert_true(Conditions::problem(['field' => 'a', 'in' => 'x']) !== null);
    assert_true(Conditions::problem(['all' => []]) !== null);
    assert_same(['a', 'b'], Conditions::fields(['any' => [['field' => 'a', 'eq' => 1], ['not' => ['field' => 'b', 'filled' => true]]]]));
});
