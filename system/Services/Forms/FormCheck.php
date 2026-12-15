<?php

declare(strict_types=1);

namespace App\Services\Forms;

use App\Services\Pricing\PricingEngine;
use DateTimeImmutable;

/**
 * `bin/console form:check`: checks a booking form YAML file the way the admin does, lists what
 * each package sells for on a date and, given sample answers, prints the server's quote. Lets
 * people and agents check a form before pasting it into Events → Booking form.
 */
final class FormCheck
{
    /**
     * @param array|null $answers sample answers as posted by the form; an optional "_codes" map
     *                            (CODE => { amount, type, per, packages, stackable }) stands in for the DB
     * @return array{ok:bool, lines:list<string>}
     */
    public static function run(string $yaml, ?string $at = null, ?array $answers = null): array
    {
        try {
            $form = FormDefinition::fromYaml($yaml);
        } catch (FormException $e) {
            return ['ok' => false, 'lines' => array_merge(['The form has ' . count($e->errors()) . ' problem(s):'], array_map(static fn ($m) => ' - ' . $m, $e->errors()))];
        }
        $when = new DateTimeImmutable($at ?? 'now', $form->timezone());
        $out = ['Form OK: ' . count($form->steps()) . ' steps, ' . count($form->packages() ?: $form->ticketTypes()) . ' packages or ticket types.'];
        $out[] = 'Prices on ' . $when->format('Y-m-d H:i') . ' (' . $form->timezone()->getName() . '):';
        foreach ($form->ticketBlock() !== null ? $form->ticketTypes() : $form->packages() as $id => $item) {
            $tier = $form->tierOf($item, $when);
            $open = $form->ticketBlock() !== null ? $form->ticketAvailable((string) $id, $when) : $form->packageAvailable((string) $id, $when);
            $deposit = $item['payment']['deposit'] ?? null;
            $out[] = sprintf(' - %s: %s', $id, !$open || $tier === null ? 'not on sale' : self::money($tier['price'])
                . ($tier['label'] ?? null ? " ({$tier['label']})" : '')
                . ' per ' . ($item['price_per'] ?? 'person')
                . (is_array($deposit) ? ', deposit ' . self::money((int) $deposit['amount']) . ' per ' . ($deposit['per'] ?? 'person') : '')
                . (($item['payment']['full'] ?? true) === false ? ', deposit only' : ''));
        }
        if ($answers === null) {
            return ['ok' => true, 'lines' => $out];
        }
        $codes = [];
        foreach ((array) ($answers['_codes'] ?? []) as $code => $c) {
            $code = strtoupper((string) $code);
            $codes[$code] = (array) $c + ['id' => null, 'code' => $code, 'booker' => null, 'type' => 'fixed', 'amount' => 0, 'per' => 'booking',
                'valid_from' => null, 'valid_until' => null, 'packages' => [], 'max_uses' => null, 'uses' => 0, 'stackable' => true, 'priority' => 10, 'active' => true];
        }
        unset($answers['_codes']);
        [$clean, $errors] = FormValidator::validate($form, $answers, $when);
        $quote = PricingEngine::quote($form, $clean, $when, $codes);
        $out[] = 'Quote for the sample answers:';
        foreach ($quote->lines as $l) {
            $out[] = sprintf('   %-12s %s × %s = %s', $l['kind'], $l['quantity'], self::money($l['unit_cents']), self::money($l['total_cents']))
                . '  ' . self::label($l['label']) . ($l['attendee'] !== null ? ' (attendee ' . ($l['attendee'] + 1) . ')' : '');
        }
        $out[] = '   Total ' . self::money($quote->totalCents) . ', due now ' . self::money($quote->dueNowCents)
            . ' (' . $quote->paymentMode . '), balance ' . self::money($quote->balanceCents) . ', persons ' . $quote->persons;
        foreach ($errors as $field => $error) {
            $out[] = '   Answer problem: ' . $field . ': ' . (is_array($error) ? json_encode($error) : $error);
        }
        foreach ($quote->errors as $error) {
            $out[] = '   Quote problem: ' . $error['key'] . ($error['params'] ? ' ' . json_encode($error['params']) : '');
        }
        return ['ok' => $errors === [] && $quote->errors === [], 'lines' => $out];
    }

    private static function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    private static function label(mixed $label): string
    {
        return is_array($label) ? (string) ($label['en'] ?? reset($label)) : (string) $label;
    }
}
