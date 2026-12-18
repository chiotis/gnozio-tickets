<?php

declare(strict_types=1);

namespace App\Services\Forms;

use DateTimeImmutable;

/**
 * Checks a buyer's answers against a form and returns them cleaned: hidden fields are dropped,
 * values are trimmed and cast. Errors are keyed by path ("attendees.1.email") and hold a
 * translation key. Pure: no database, no clock.
 */
final class FormValidator
{
    /** @return array{0: array, 1: array<string,string>} [clean answers, errors] */
    public static function validate(FormDefinition $form, array $raw, DateTimeImmutable $at): array
    {
        $clean = [];
        $errors = [];
        // Pass 1: top-level answers as given, so conditions can see them; then re-check visibility.
        $view = self::flat($raw);
        foreach ($form->fields() as $id => $f) {
            if ($f['_scope'] === 'attendee' || in_array($f['type'], FormDefinition::DISPLAY_TYPES, true)) {
                continue;
            }
            if (!$form->isVisible($id, $view)) {
                continue;
            }
            if ($f['type'] === 'attendees') {
                continue;
            }
            if ($f['type'] === 'addon' && ($f['per'] ?? 'booking') === 'person') {
                continue; // answered per attendee, below
            }
            if ($f['type'] === 'ticket_select') {
                self::tickets($form, $f, $raw, $at, $clean, $errors);
                continue;
            }
            $value = self::value($f, $raw[$id] ?? null);
            if ($value === null) {
                if (self::isRequired($f, $view)) {
                    $errors[$id] = 'validation.required';
                }
                continue;
            }
            if (($problem = self::problem($f, $value)) !== null) {
                $errors[$id] = $problem;
                continue;
            }
            $clean[$id] = $value;
        }

        // Package-specific rules.
        $packageId = isset($clean['package']) ? (string) $clean['package'] : null;
        $pkgBlock = $form->blockOfType('package_select');
        if ($pkgBlock !== null && isset($clean[$pkgBlock['id']])) {
            $packageId = (string) $clean[$pkgBlock['id']];
            if (!$form->packageAvailable($packageId, $at)) {
                $errors[$pkgBlock['id']] = 'book.error.package_unavailable';
                unset($clean[$pkgBlock['id']]);
                $packageId = null;
            }
        }
        $package = $form->package($packageId);
        foreach ((array) ($package['restrict'] ?? []) as $field => $allowed) {
            if (isset($clean[$field]) && !in_array((string) $clean[$field], array_map('strval', (array) $allowed), true)) {
                $errors[$field] = 'book.error.not_with_package';
                unset($clean[$field]);
            }
        }
        $paymentBlock = $form->blockOfType('payment_option');
        if ($paymentBlock !== null && ($clean[$paymentBlock['id']] ?? null) === 'deposit' && !isset($package['payment']['deposit'])) {
            $clean[$paymentBlock['id']] = 'full';
        }
        if ($paymentBlock !== null && ($clean[$paymentBlock['id']] ?? null) === 'full' && ($package['payment']['full'] ?? true) === false) {
            $clean[$paymentBlock['id']] = 'deposit';
        }

        // Attendee cards (and per-person add-ons).
        $attendeesBlock = $form->blockOfType('attendees');
        if ($attendeesBlock !== null && $form->isVisible($attendeesBlock['id'], $clean)) {
            $count = $form->persons($clean);
            $rawCards = is_array($raw[$attendeesBlock['id']] ?? null) ? array_values($raw[$attendeesBlock['id']]) : [];
            $perPerson = array_filter($form->blocksOfType('addon'), static fn ($a) => ($a['per'] ?? 'booking') === 'person');
            $cards = [];
            for ($i = 0; $i < $count; $i++) {
                $rawCard = is_array($rawCards[$i] ?? null) ? $rawCards[$i] : [];
                $card = [];
                $self = self::flat($rawCard);
                foreach (array_merge((array) $attendeesBlock['fields'], $perPerson) as $f) {
                    if (in_array($f['type'] ?? '', FormDefinition::DISPLAY_TYPES, true)) {
                        continue;
                    }
                    $isAddon = ($f['type'] ?? '') === 'addon';
                    $scoped = $isAddon ? $f : $f + ['_scope' => 'attendee'];
                    if (!$form->isVisibleFor($scoped, $clean, $self)) {
                        continue;
                    }
                    $path = $attendeesBlock['id'] . '.' . $i . '.' . $f['id'];
                    $value = self::value($f, $rawCard[$f['id']] ?? null);
                    if ($value === null) {
                        if (self::isRequired($f, $clean, $self)) {
                            $errors[$path] = 'validation.required';
                        }
                        continue;
                    }
                    if (($problem = self::problem($f, $value)) !== null) {
                        $errors[$path] = $problem;
                        continue;
                    }
                    $card[$f['id']] = $value;
                }
                $cards[] = $card;
            }
            $clean[$attendeesBlock['id']] = $cards;
        }
        return [$clean, $errors];
    }

    /**
     * Ticket quantities: answers[<block>][<type>] = n, plus answers[<block>_code], the access
     * code that unlocks hidden types. Locked, closed or sold-by-window types are refused.
     */
    private static function tickets(FormDefinition $form, array $f, array $raw, DateTimeImmutable $at, array &$clean, array &$errors): void
    {
        $id = $f['id'];
        $given = is_array($raw[$id] ?? null) ? $raw[$id] : [];
        $code = is_scalar($raw[$id . '_code'] ?? null) ? trim((string) $raw[$id . '_code']) : '';
        $chosen = [];
        $unlocked = false;
        foreach ($form->ticketTypes() as $typeId => $type) {
            $access = (string) ($type['access_code'] ?? '');
            $open = $access === '' || ($code !== '' && strcasecmp($access, $code) === 0);
            $unlocked = $unlocked || ($access !== '' && $open);
            $v = $given[$typeId] ?? null;
            if (!is_numeric($v) || (int) $v <= 0) {
                continue;
            }
            $qty = (int) $v;
            $path = $id . '.' . $typeId;
            if (!$open || !$form->ticketAvailable((string) $typeId, $at)) {
                $errors[$path] = 'book.error.ticket_unavailable';
                continue;
            }
            if ($qty > (int) ($type['max'] ?? 10)) {
                $errors[$path] = 'book.error.ticket_max';
                continue;
            }
            if ($qty < (int) ($type['min'] ?? 1)) {
                $errors[$path] = 'book.error.ticket_min';
                continue;
            }
            $chosen[(string) $typeId] = $qty;
        }
        if ($unlocked) {
            $clean[$id . '_code'] = $code;
        }
        if ($chosen === []) {
            if (array_filter(array_keys($errors), static fn ($k) => str_starts_with((string) $k, $id . '.')) === []) {
                $errors[$id] = 'book.error.ticket_none';
            }
            return;
        }
        $clean[$id] = $chosen;
    }

    private static function isRequired(array $f, array $answers, ?array $self = null): bool
    {
        if (($f['required'] ?? false) === true) {
            return true;
        }
        return isset($f['required_if']) && Conditions::evaluate($f['required_if'], $answers, $self);
    }

    /** Raw answers as scalars, for evaluating conditions before cleaning. */
    private static function flat(array $raw): array
    {
        return array_map(static fn ($v) => is_array($v) && !array_is_list($v) ? null : $v, $raw);
    }

    /** The value cast to the field's type, or null when empty. */
    private static function value(array $f, mixed $v): mixed
    {
        $type = $f['type'];
        if ($type === 'id_document') {
            $v = is_array($v) ? ($v['number'] ?? null) : $v;
        }
        if ($type === 'checkbox' && !isset($f['options'])) {
            return in_array($v, ['1', 1, true, 'on', 'yes'], true) ? true : null;
        }
        if ($type === 'terms') {
            return in_array($v, ['1', 1, true, 'on', 'yes'], true) ? true : null;
        }
        if ($type === 'addon') {
            $input = $f['input'] ?? 'yes_no';
            if ($input === 'quantity') {
                return is_numeric($v) ? max(0, (int) $v) : null;
            }
            if ($input === 'checkbox') {
                return in_array($v, ['1', 1, true, 'on', 'yes'], true) ? 'yes' : 'no';
            }
        }
        if (is_array($v)) {
            if (in_array($type, ['checkbox'], true)) {
                $v = array_values(array_filter(array_map(static fn ($x) => is_scalar($x) ? trim((string) $x) : '', $v), 'strlen'));
                return $v === [] ? null : $v;
            }
            return null;
        }
        if ($v === null || $v === false) {
            return null;
        }
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        if ($type === 'number') {
            return is_numeric($v) ? (str_contains($v, '.') ? (float) $v : (int) $v) : $v;
        }
        if ($type === 'discount_code') {
            // Buyers type two codes as "A B", "A & B", "A+B"…: any of these separates codes.
            $parts = preg_split('/[\s,;&+\/]+/u', mb_strtoupper($v), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            return $parts === [] ? null : implode(',', $parts);
        }
        if ($type === 'email') {
            return mb_strtolower($v);
        }
        return $v;
    }

    /** A translation key describing why the value is not acceptable, or null. */
    private static function problem(array $f, mixed $v): ?string
    {
        $type = $f['type'];
        $rules = (array) ($f['validation'] ?? []);
        $options = in_array($type, ['select', 'radio', 'package_select', 'occupancy_select', 'option_select'], true)
            || ($type === 'checkbox' && isset($f['options'])) ? FormDefinition::options($f) : null;
        if ($options !== null) {
            foreach ((array) $v as $one) {
                if (!array_key_exists((string) $one, $options)) {
                    return 'validation.choice';
                }
            }
            return null;
        }
        if (is_string($v) && mb_strlen($v) > ($type === 'textarea' ? 5000 : 500)) {
            return 'validation.too_long';
        }
        switch ($type) {
            case 'email':
                return filter_var($v, FILTER_VALIDATE_EMAIL) ? null : 'validation.email';
            case 'phone':
                return preg_match('/^\+?[0-9][0-9 ().\/-]{5,24}$/', (string) $v) ? null : 'validation.phone';
            case 'date':
                $d = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $v);
                return $d && $d->format('Y-m-d') === $v ? null : 'validation.date';
            case 'number':
                if (!is_int($v) && !is_float($v)) {
                    return 'validation.number';
                }
                if (isset($rules['min']) && $v < $rules['min']) {
                    return 'validation.min';
                }
                if (isset($rules['max']) && $v > $rules['max']) {
                    return 'validation.max';
                }
                return null;
            case 'yes_no':
                return in_array($v, ['yes', 'no'], true) ? null : 'validation.choice';
            case 'addon':
                if (($f['input'] ?? 'yes_no') === 'quantity') {
                    return isset($f['max']) && $v > $f['max'] ? 'validation.max' : null;
                }
                return in_array($v, ['yes', 'no'], true) ? null : 'validation.choice';
            case 'payment_option':
                return in_array($v, ['full', 'deposit'], true) ? null : 'validation.choice';
            case 'discount_code':
                return preg_match('/^[A-Z0-9_-]{1,40}(,[A-Z0-9_-]{1,40})?$/u', (string) $v) ? null : 'book.error.code_invalid';
        }
        if (isset($rules['pattern']) && is_string($v) && !@preg_match('/^(?:' . str_replace('/', '\/', (string) $rules['pattern']) . ')$/u', $v)) {
            return 'validation.pattern';
        }
        return null;
    }
}
