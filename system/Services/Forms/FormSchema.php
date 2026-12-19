<?php

declare(strict_types=1);

namespace App\Services\Forms;

/**
 * Structural check of a form definition. Messages name the path ("steps[1].blocks[0].options[2].tiers[0].price")
 * and say what is expected, because vendors edit the YAML by hand.
 */
final class FormSchema
{
    /** @return list<string> */
    public static function check(FormDefinition $form): array
    {
        $d = $form->data;
        $e = [];
        if ((int) $d['version'] !== 1) {
            $e[] = 'version: only version 1 is supported';
        }
        if (!is_string($d['currency']) || !preg_match('/^[A-Z]{3}$/', $d['currency'])) {
            $e[] = 'currency: use a 3-letter code such as EUR';
        }
        try {
            new \DateTimeZone((string) $d['timezone']);
        } catch (\Throwable) {
            $e[] = 'timezone: unknown timezone, e.g. Europe/Athens';
        }
        if (!is_array($d['quotas'])) {
            $e[] = 'quotas: must be a map of name: limit';
        } else {
            foreach ($d['quotas'] as $k => $v) {
                if (!is_int($v) || $v < 0) {
                    $e[] = "quotas.{$k}: must be a whole number (0 or more)";
                }
            }
        }
        if ($d['settings']['max_persons'] !== null && (!is_int($d['settings']['max_persons']) || $d['settings']['max_persons'] < 1)) {
            $e[] = 'settings.max_persons: must be a whole number or null';
        }
        if (!is_array($d['steps']) || !array_is_list($d['steps']) || $d['steps'] === []) {
            $e[] = 'steps: add at least one step (a list starting with "- id: ...")';
            return $e;
        }
        $stepIds = [];
        foreach ($d['steps'] as $s => $step) {
            if (!is_array($step) || empty($step['id']) || !is_string($step['id'])) {
                $e[] = "steps[{$s}].id: every step needs an id";
                continue;
            }
            if (isset($stepIds[$step['id']])) {
                $e[] = "steps[{$s}].id: '{$step['id']}' is used twice";
            }
            $stepIds[$step['id']] = true;
            if (!isset($step['blocks']) || !is_array($step['blocks']) || !array_is_list($step['blocks'])) {
                $e[] = "steps[{$s}].blocks: must be a list of blocks";
            }
            self::condition($step, "steps[{$s}]", $e);
        }
        if ($e !== []) {
            return $e;
        }
        $form->index($e);
        $fields = $form->fields();

        $packageBlocks = $form->blocksOfType('package_select');
        $ticketBlocks = $form->blocksOfType('ticket_select');
        if (count($packageBlocks) + count($ticketBlocks) !== 1) {
            $e[] = 'steps: the form needs exactly one package_select block, or one ticket_select block for a ticket sale (found '
                . count($packageBlocks) . ' package_select and ' . count($ticketBlocks) . ' ticket_select)';
        }
        foreach (['issue_tickets', 'require_login'] as $flag) {
            if (isset($d['settings'][$flag]) && !is_bool($d['settings'][$flag])) {
                $e[] = 'settings.' . $flag . ': use true or false';
            }
        }
        if (count($form->blocksOfType('attendees')) > 1) {
            $e[] = 'steps: only one attendees block is allowed';
        }
        foreach ($fields as $key => $f) {
            $p = $f['_path'];
            $type = $f['type'] ?? null;
            if (!in_array($type, array_merge(FormDefinition::FIELD_TYPES, FormDefinition::SPECIAL_TYPES), true)) {
                $e[] = "{$p}.type: unknown type '" . (is_scalar($type) ? $type : '?') . "'";
                continue;
            }
            if ($f['_scope'] !== 'top' && in_array($type, FormDefinition::SPECIAL_TYPES, true)) {
                $e[] = "{$p}.type: '{$type}' can only be used directly in a step";
            }
            if (!preg_match('/^[a-z][a-z0-9_]*$/', $f['id'])) {
                $e[] = "{$p}.id: use lowercase letters, digits and _ (starting with a letter)";
            }
            self::condition($f, $p, $e);
            foreach (['visible_if', 'required_if'] as $k) {
                foreach (Conditions::fields($f[$k] ?? null) as $ref) {
                    if (!isset($fields[$ref])) {
                        $e[] = "{$p}.{$k}: refers to unknown field '{$ref}'";
                    }
                }
            }
            if (in_array($type, ['select', 'radio', 'option_select', 'occupancy_select', 'package_select', 'ticket_select'], true)) {
                self::options($f, $p, $e);
            }
            match ($type) {
                'package_select' => self::packages($f, $p, $form, $e),
                'ticket_select' => self::tickets($f, $p, $d['quotas'], $e),
                'occupancy_select' => self::occupancy($f, $p, $e),
                'option_select' => self::priced($f['options'] ?? [], $p, $e),
                'addon' => self::addon($f, $p, $d['quotas'], $e),
                'attendees' => self::attendees($f, $p, $fields, $e),
                'number' => self::number($f, $p, $e),
                default => null,
            };
            foreach (['quota'] as $k) {
                if (isset($f[$k]) && !array_key_exists($f[$k], (array) $d['quotas'])) {
                    $e[] = "{$p}.quota: '{$f[$k]}' is not listed under quotas";
                }
            }
        }
        return $e;
    }

    private static function condition(array $node, string $p, array &$e): void
    {
        foreach (['visible_if', 'required_if'] as $k) {
            if (array_key_exists($k, $node) && ($problem = Conditions::problem($node[$k])) !== null) {
                $e[] = "{$p}.{$k}: {$problem}";
            }
        }
    }

    private static function options(array $f, string $p, array &$e): void
    {
        if (!is_array($f['options'] ?? null) || !array_is_list($f['options']) || $f['options'] === []) {
            $e[] = "{$p}.options: add a list of options";
            return;
        }
        $seen = [];
        foreach ($f['options'] as $i => $o) {
            $id = is_array($o) ? ($o['id'] ?? null) : $o;
            if (!is_scalar($id) || (string) $id === '') {
                $e[] = "{$p}.options[{$i}].id: every option needs an id";
                continue;
            }
            if (isset($seen[(string) $id])) {
                $e[] = "{$p}.options[{$i}].id: '{$id}' is used twice";
            }
            $seen[(string) $id] = true;
        }
    }

    private static function cents(mixed $v, string $p, array &$e, bool $allowZero = true): void
    {
        if (!is_int($v) || $v < 0 || (!$allowZero && $v === 0)) {
            $e[] = "{$p}: must be a whole number of cents (e.g. 2500 for 25.00)";
        }
    }

    private static function per(mixed $v, array $allowed, string $p, array &$e): void
    {
        if ($v !== null && !in_array($v, $allowed, true)) {
            $e[] = "{$p}: use one of " . implode(', ', $allowed);
        }
    }

    private static function date(mixed $v, string $p, array &$e): void
    {
        if ($v === null) {
            return;
        }
        if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2}(:\d{2})?)?$/', $v) || strtotime($v) === false) {
            $e[] = "{$p}: use a date like \"2027-03-31\" or \"2027-02-14T23:59:59\" in quotes";
        }
    }

    /** A pass's own dates (starts_on / ends_on), shown on the confirmation instead of the event's. */
    private static function passDates(array $o, string $op, array &$e): void
    {
        foreach (['starts_on', 'ends_on'] as $key) {
            if (isset($o[$key]) && (!is_string($o[$key]) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $o[$key]) || strtotime($o[$key]) === false)) {
                $e[] = "{$op}.{$key}: use a date like \"2027-06-11\" in quotes";
                return;
            }
        }
        if (isset($o['ends_on']) && !isset($o['starts_on'])) {
            $e[] = "{$op}.ends_on: set starts_on too";
        } elseif (isset($o['starts_on'], $o['ends_on']) && $o['ends_on'] < $o['starts_on']) {
            $e[] = "{$op}.ends_on: must not be before starts_on";
        }
    }

    private static function packages(array $f, string $p, FormDefinition $form, array &$e): void
    {
        $ids = array_keys($form->packages());
        foreach ((array) ($f['options'] ?? []) as $i => $o) {
            $op = "{$p}.options[{$i}]";
            if (!is_array($o)) {
                $e[] = "{$op}: a package must be a map with id, label and tiers";
                continue;
            }
            if (isset($o['tiers_from'])) {
                if (!in_array($o['tiers_from'], $ids, true) || isset($form->packages()[$o['tiers_from']]['tiers_from'])) {
                    $e[] = "{$op}.tiers_from: must name another package that has its own tiers";
                }
            } else {
                self::tiers($o, $op, $e);
            }
            self::per($o['price_per'] ?? null, ['person', 'booking'], "{$op}.price_per", $e);
            self::date($o['available_from'] ?? null, "{$op}.available_from", $e);
            self::date($o['available_until'] ?? null, "{$op}.available_until", $e);
            if (isset($o['nights']) && (!is_int($o['nights']) || $o['nights'] < 0)) {
                $e[] = "{$op}.nights: must be a whole number";
            }
            self::passDates($o, $op, $e);
            if (isset($o['discount'])) {
                self::cents($o['discount']['amount'] ?? null, "{$op}.discount.amount", $e, false);
                self::per($o['discount']['per'] ?? 'booking', ['person', 'booking'], "{$op}.discount.per", $e);
            }
            $payment = $o['payment'] ?? ['full' => true];
            if (!is_array($payment)) {
                $e[] = "{$op}.payment: must be a map like { full: true, deposit: { amount: 15000, per: person } }";
            } else {
                if (isset($payment['deposit'])) {
                    self::cents($payment['deposit']['amount'] ?? null, "{$op}.payment.deposit.amount", $e, false);
                    self::per($payment['deposit']['per'] ?? 'person', ['person', 'booking'], "{$op}.payment.deposit.per", $e);
                }
                if (($payment['full'] ?? true) === false && !isset($payment['deposit'])) {
                    $e[] = "{$op}.payment: allow full payment, a deposit, or both";
                }
            }
            if (isset($o['restrict'])) {
                if (!is_array($o['restrict'])) {
                    $e[] = "{$op}.restrict: must be a map like { occupancy: [double_two] }";
                } else {
                    foreach ($o['restrict'] as $field => $allowed) {
                        if ($form->field((string) $field) === null) {
                            $e[] = "{$op}.restrict.{$field}: unknown field";
                        } elseif (!is_array($allowed)) {
                            $e[] = "{$op}.restrict.{$field}: must be a list of option ids";
                        }
                    }
                }
            }
        }
    }

    /** A priced item's tiers (required, unless $allowPrice and it has a single "price"). */
    private static function tiers(array $o, string $op, array &$e, bool $allowPrice = false): void
    {
        if ($allowPrice && !isset($o['tiers'])) {
            self::cents($o['price'] ?? null, "{$op}.price", $e);
            return;
        }
        if (!is_array($o['tiers'] ?? null) || !array_is_list($o['tiers']) || $o['tiers'] === []) {
            $e[] = "{$op}.tiers: add at least one price tier ({ price: 9500, until: \"2026-12-31\" })" . ($allowPrice ? ' or a single price' : '');
            return;
        }
        $last = '';
        foreach ($o['tiers'] as $t => $tier) {
            if (!is_array($tier)) {
                $e[] = "{$op}.tiers[{$t}]: must be a map with price and until";
                continue;
            }
            self::cents($tier['price'] ?? null, "{$op}.tiers[{$t}].price", $e);
            self::date($tier['until'] ?? null, "{$op}.tiers[{$t}].until", $e);
            $until = (string) ($tier['until'] ?? '');
            if ($until === '' && $t !== count($o['tiers']) - 1) {
                $e[] = "{$op}.tiers[{$t}].until: only the last tier may have no end date";
            }
            if ($until !== '' && $until <= $last) {
                $e[] = "{$op}.tiers[{$t}].until: tiers must be in date order";
            }
            $last = $until ?: $last;
        }
    }

    /** Ticket types: a price (or tiers), and optional quantity, min/max per order, sales window, access code. */
    private static function tickets(array $f, string $p, mixed $quotas, array &$e): void
    {
        foreach ((array) ($f['options'] ?? []) as $i => $o) {
            $op = "{$p}.options[{$i}]";
            if (!is_array($o)) {
                $e[] = "{$op}: a ticket type must be a map with id, label and price";
                continue;
            }
            self::tiers($o, $op, $e, true);
            foreach (['quantity', 'min', 'max'] as $k) {
                if (isset($o[$k]) && (!is_int($o[$k]) || $o[$k] < 0)) {
                    $e[] = "{$op}.{$k}: must be a whole number (0 or more)";
                }
            }
            if (isset($o['min'], $o['max']) && is_int($o['min']) && is_int($o['max']) && $o['min'] > $o['max']) {
                $e[] = "{$op}.min: cannot be more than max";
            }
            self::date($o['available_from'] ?? null, "{$op}.available_from", $e);
            self::date($o['available_until'] ?? null, "{$op}.available_until", $e);
            if (isset($o['access_code']) && (!is_string($o['access_code']) || !preg_match('/^[A-Za-z0-9_-]{3,40}$/', $o['access_code']))) {
                $e[] = "{$op}.access_code: 3 to 40 letters, digits, - or _";
            }
            if (isset($o['quota']) && !array_key_exists($o['quota'], (array) $quotas)) {
                $e[] = "{$op}.quota: '{$o['quota']}' is not listed under quotas";
            }
        }
    }

    private static function occupancy(array $f, string $p, array &$e): void
    {
        foreach ((array) ($f['options'] ?? []) as $i => $o) {
            if (!is_array($o)) {
                $e[] = "{$p}.options[{$i}]: must be a map with id, label and persons";
                continue;
            }
            if (!is_int($o['persons'] ?? null) || $o['persons'] < 1) {
                $e[] = "{$p}.options[{$i}].persons: how many attendees this option means (1 or more)";
            }
            if (isset($o['surcharge'])) {
                self::cents($o['surcharge']['amount'] ?? null, "{$p}.options[{$i}].surcharge.amount", $e);
                self::per($o['surcharge']['per'] ?? 'booking', ['person', 'booking', 'night', 'person_night'], "{$p}.options[{$i}].surcharge.per", $e);
            }
        }
    }

    private static function priced(mixed $options, string $p, array &$e): void
    {
        foreach ((array) $options as $i => $o) {
            if (is_array($o)) {
                self::cents($o['price'] ?? 0, "{$p}.options[{$i}].price", $e);
                self::per($o['per'] ?? 'booking', ['person', 'booking', 'night', 'person_night'], "{$p}.options[{$i}].per", $e);
            }
        }
    }

    private static function addon(array $f, string $p, mixed $quotas, array &$e): void
    {
        self::cents($f['price'] ?? 0, "{$p}.price", $e);
        self::per($f['per'] ?? 'booking', ['person', 'booking'], "{$p}.per", $e);
        self::per($f['input'] ?? 'yes_no', ['yes_no', 'checkbox', 'quantity'], "{$p}.input", $e);
    }

    private static function attendees(array $f, string $p, array $fields, array &$e): void
    {
        foreach ((array) ($f['count_from'] ?? []) as $source) {
            $type = $fields[$source]['type'] ?? null;
            if (!in_array($type, ['occupancy_select', 'number', 'ticket_select'], true)) {
                $e[] = "{$p}.count_from: '{$source}' must be an occupancy_select, ticket_select or number field";
            }
        }
        if (!is_array($f['fields'] ?? null) || $f['fields'] === []) {
            $e[] = "{$p}.fields: list the fields of each attendee card";
        }
    }

    private static function number(array $f, string $p, array &$e): void
    {
        foreach (['min', 'max'] as $k) {
            if (isset($f['validation'][$k]) && !is_int($f['validation'][$k]) && !is_float($f['validation'][$k])) {
                $e[] = "{$p}.validation.{$k}: must be a number";
            }
        }
    }
}
