<?php

declare(strict_types=1);

namespace App\Services\Pricing;

use App\Services\Forms\FormDefinition;
use DateTimeImmutable;

/**
 * Computes the price of a booking from the form and the (cleaned) answers. Pure: the time,
 * the discount codes and the remaining quota are passed in. See docs/BOOKING_FORM.md §5.
 *
 * Order of lines: package × persons, occupancy surcharge, options, add-ons, package offer,
 * discount codes; then the total (never below 0) and the payment plan.
 */
final class PricingEngine
{
    public const MAX_CODES = 2;

    /**
     * @param array<string,array> $codes discount code rows by upper-case code (see DiscountCode::forQuote)
     * @param array<string,?int> $remaining quota key => places left (null = unlimited)
     */
    public static function quote(FormDefinition $form, array $answers, DateTimeImmutable $at, array $codes = [], array $remaining = []): Quote
    {
        $q = new Quote($form->currency());
        $pkgBlock = $form->blockOfType('package_select');
        $packageId = $pkgBlock !== null && isset($answers[$pkgBlock['id']]) ? (string) $answers[$pkgBlock['id']] : null;
        $package = $form->package($packageId);
        if ($package === null) {
            return $q;
        }
        if (!$form->packageAvailable($packageId, $at)) {
            $q->error('book.error.package_unavailable', [], $pkgBlock['id']);
            return $q;
        }
        $q->packageId = $packageId;
        $q->tier = $form->tier($packageId, $at);
        $persons = $form->persons($answers);
        $q->persons = $persons;
        $perPerson = ($package['price_per'] ?? 'person') === 'person';
        $nights = (int) ($package['nights'] ?? 0);
        $demand = static function (Quote $q, ?string $key, int $amount): void {
            if ($key !== null && $key !== '' && $amount > 0) {
                $q->demands[$key] = ($q->demands[$key] ?? 0) + $amount;
            }
        };

        // 1. Package at the active tier.
        $q->line('package', $packageId, $package['label'] ?? $packageId, $perPerson ? $persons : 1, $q->tier['price'], null, $q->tier['label']);
        $demand($q, $package['quota'] ?? null, $perPerson ? $persons : 1);
        $demand($q, '_persons', $persons);

        // 2. Occupancy surcharge.
        foreach ($form->blocksOfType('occupancy_select') as $block) {
            $option = self::selected($form, $block, $answers);
            if ($option === null) {
                continue;
            }
            $demand($q, $option['quota'] ?? null, ($option['quota_per'] ?? 'booking') === 'person' ? $persons : 1);
            $s = $option['surcharge'] ?? null;
            if (is_array($s) && (int) ($s['amount'] ?? 0) > 0) {
                $per = $s['per'] ?? 'booking';
                $qty = match ($per) {
                    'person_night' => $persons * $nights,
                    'night' => $nights,
                    'person' => $persons,
                    default => 1,
                };
                if ($qty > 0) {
                    $q->line('surcharge', $block['id'] . '.' . $option['id'], $option['label'] ?? $option['id'], $qty, (int) $s['amount'], null,
                        in_array($per, ['person_night', 'night'], true) ? ['nights' => $nights, 'persons' => $persons, 'per' => $per] : null);
                }
            }
        }

        // 3. Other priced single choices.
        foreach ($form->blocksOfType('option_select') as $block) {
            $option = self::selected($form, $block, $answers);
            if ($option === null) {
                continue;
            }
            $qty = ($option['per'] ?? 'booking') === 'person' ? $persons : 1;
            $demand($q, $option['quota'] ?? null, $qty);
            if ((int) ($option['price'] ?? 0) > 0) {
                $q->line('option', $block['id'] . '.' . $option['id'], $option['label'] ?? $option['id'], $qty, (int) $option['price']);
            }
        }

        // Add-ons, free or paid.
        $attendeesBlock = $form->blockOfType('attendees');
        $cards = $attendeesBlock !== null ? array_slice((array) ($answers[$attendeesBlock['id']] ?? []), 0, $persons) : [];
        foreach ($form->blocksOfType('addon') as $addon) {
            if (!$form->isVisible($addon['id'], $answers)) {
                continue;
            }
            $price = (int) ($addon['price'] ?? 0);
            $input = $addon['input'] ?? 'yes_no';
            $qty = 0;
            if (($addon['per'] ?? 'booking') === 'person') {
                foreach ($cards as $card) {
                    $v = $card[$addon['id']] ?? null;
                    $qty += $input === 'quantity' ? max(0, (int) $v) : ($v === 'yes' ? 1 : 0);
                }
            } else {
                $v = $answers[$addon['id']] ?? null;
                $qty = $input === 'quantity' ? max(0, (int) $v) : ($v === 'yes' ? 1 : 0);
            }
            if ($qty > 0) {
                $q->line('addon', $addon['id'], $addon['label'] ?? $addon['id'], $qty, $price);
                $demand($q, $addon['quota'] ?? null, $qty);
            }
        }

        // 4. Package offer.
        if (isset($package['discount'])) {
            $d = $package['discount'];
            $qty = ($d['per'] ?? 'booking') === 'person' ? $persons : 1;
            $q->line('discount', $packageId, $d['label'] ?? 'Offer', $qty, -(int) $d['amount']);
        }

        // 5. Discount codes.
        self::applyCodes($q, $form, $answers, $at, $codes, $packageId, $persons);

        // 6. Total.
        $q->totalCents = max(0, $q->sum());

        // 7. Payment plan.
        $payment = is_array($package['payment'] ?? null) ? $package['payment'] : ['full' => true];
        $q->fullAllowed = ($payment['full'] ?? true) !== false;
        if (isset($payment['deposit'])) {
            $dep = $payment['deposit'];
            $amount = (int) $dep['amount'] * (($dep['per'] ?? 'person') === 'person' ? $persons : 1);
            $q->depositCents = min($amount, $q->totalCents);
        }
        $paymentBlock = $form->blockOfType('payment_option');
        $wanted = $paymentBlock !== null ? ($answers[$paymentBlock['id']] ?? null) : null;
        $q->paymentMode = ($q->depositCents !== null && ($wanted === 'deposit' || !$q->fullAllowed)) ? 'deposit' : 'full';
        $q->dueNowCents = $q->paymentMode === 'deposit' ? (int) $q->depositCents : $q->totalCents;
        $q->balanceCents = $q->totalCents - $q->dueNowCents;

        // Capacity.
        $labels = self::quotaLabels($form);
        foreach ($q->demands as $key => $need) {
            if (!array_key_exists($key, $remaining) || $remaining[$key] === null) {
                continue;
            }
            $left = max(0, (int) $remaining[$key]);
            if ($need > $left) {
                $q->error($left === 0 ? 'book.error.sold_out' : 'book.error.not_enough', ['item' => $labels[$key] ?? $key, 'left' => $left]);
            } elseif ($left - $need < 5) {
                $q->warn('book.warning.few_left', ['item' => $labels[$key] ?? $key, 'left' => $left]);
            }
        }
        return $q;
    }

    private static function selected(FormDefinition $form, array $block, array $answers): ?array
    {
        if (!$form->isVisible($block['id'], $answers)) {
            return null;
        }
        foreach ((array) $block['options'] as $o) {
            if ((string) $o['id'] === (string) ($answers[$block['id']] ?? '')) {
                return $o;
            }
        }
        return null;
    }

    private static function applyCodes(Quote $q, FormDefinition $form, array $answers, DateTimeImmutable $at, array $codes, string $packageId, int $persons): void
    {
        $block = $form->blockOfType('discount_code');
        if ($block === null) {
            return;
        }
        $entered = array_values(array_unique(array_filter(explode(',', strtoupper((string) ($answers[$block['id']] ?? ''))))));
        if ($entered === []) {
            return;
        }
        if (count($entered) > self::MAX_CODES) {
            $q->error('book.error.too_many_codes', ['max' => self::MAX_CODES], $block['id']);
            return;
        }
        $valid = [];
        foreach ($entered as $code) {
            $c = $codes[$code] ?? null;
            $utc = $at->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
            if ($c === null || empty($c['active'])
                || ($c['valid_from'] && $utc < $c['valid_from']) || ($c['valid_until'] && $utc > $c['valid_until'])) {
                $q->error('book.error.code_invalid', ['code' => $code], $block['id']);
                continue;
            }
            if ($c['packages'] !== [] && !in_array($packageId, $c['packages'], true)) {
                $q->error('book.error.code_not_for_package', ['code' => $code], $block['id']);
                continue;
            }
            if ($c['max_uses'] !== null && (int) $c['uses'] >= (int) $c['max_uses']) {
                $q->error('book.error.code_used_up', ['code' => $code], $block['id']);
                continue;
            }
            $valid[] = $c;
        }
        if (count($valid) > 1 && in_array(false, array_map(static fn ($c) => (bool) $c['stackable'], $valid), true)) {
            $q->error('book.error.codes_not_stackable', [], $block['id']);
            return;
        }
        usort($valid, static fn ($a, $b) => (int) $b['priority'] <=> (int) $a['priority']);
        foreach ($valid as $c) {
            $running = $q->sum();
            if ($c['type'] === 'percent') {
                $off = (int) round($running * (int) $c['amount'] / 100, 0, PHP_ROUND_HALF_UP);
                $qty = 1;
                $unit = $off;
            } else {
                $qty = $c['per'] === 'person' ? $persons : 1;
                $unit = (int) $c['amount'];
            }
            $unit = min($unit, max(0, intdiv($running, max(1, $qty)))); // never below zero
            $q->line('code', (string) $c['code'], (string) $c['code'], $qty, -$unit, null, $c['booker'] ?? null);
            $q->codes[] = ['id' => $c['id'] ?? null, 'code' => $c['code'], 'booker' => $c['booker'] ?? null, 'amount_cents' => $qty * $unit];
        }
    }

    /** Quota keys → a label of the first thing that uses them, for messages. */
    private static function quotaLabels(FormDefinition $form): array
    {
        $labels = ['_persons' => ['el' => 'θέσεις', 'en' => 'places']];
        foreach ($form->fields() as $f) {
            if (isset($f['quota'])) {
                $labels[$f['quota']] ??= $f['label'] ?? $f['id'];
            }
            foreach ((array) ($f['options'] ?? []) as $o) {
                if (is_array($o) && isset($o['quota'])) {
                    $labels[$o['quota']] ??= $o['label'] ?? $o['id'];
                }
            }
        }
        return $labels;
    }
}
