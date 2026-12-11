<?php

declare(strict_types=1);

namespace App\Services\Forms;

/**
 * Evaluates the small condition language of booking forms (docs/BOOKING_FORM.md §4).
 * public/assets/js/conditions.js is a line-by-line port; both run the shared cases in
 * tests/fixtures/conditions.json, so keep them in step.
 *
 *   { field: package, eq: full }           eq, ne, in, not_in, gt, lt, filled, empty
 *   { all: [ ... ] }  { any: [ ... ] }  { not: { ... } }
 *   "self.<field>" reads the current attendee card's answers.
 */
final class Conditions
{
    public const OPERATORS = ['eq', 'ne', 'in', 'not_in', 'gt', 'lt', 'filled', 'empty'];

    /** @param array<string,mixed> $answers @param array<string,mixed>|null $self */
    public static function evaluate(mixed $condition, array $answers, ?array $self = null): bool
    {
        if ($condition === null || $condition === []) {
            return true;
        }
        if (!is_array($condition)) {
            return false;
        }
        if (isset($condition['all'])) {
            foreach ((array) $condition['all'] as $c) {
                if (!self::evaluate($c, $answers, $self)) {
                    return false;
                }
            }
            return true;
        }
        if (isset($condition['any'])) {
            foreach ((array) $condition['any'] as $c) {
                if (self::evaluate($c, $answers, $self)) {
                    return true;
                }
            }
            return false;
        }
        if (array_key_exists('not', $condition)) {
            return !self::evaluate($condition['not'], $answers, $self);
        }
        $field = (string) ($condition['field'] ?? '');
        if (str_starts_with($field, 'self.')) {
            $value = ($self ?? [])[substr($field, 5)] ?? null;
        } else {
            $value = $answers[$field] ?? null;
        }
        $values = array_map([self::class, 'norm'], is_array($value) ? array_values($value) : [$value]);
        $values = array_values(array_filter($values, static fn ($v) => $v !== ''));

        foreach (self::OPERATORS as $op) {
            if (!array_key_exists($op, $condition)) {
                continue;
            }
            $target = $condition[$op];
            return match ($op) {
                'eq' => in_array(self::norm($target), $values, true),
                'ne' => !in_array(self::norm($target), $values, true),
                'in' => array_intersect($values, array_map([self::class, 'norm'], (array) $target)) !== [],
                'not_in' => array_intersect($values, array_map([self::class, 'norm'], (array) $target)) === [],
                'gt' => $values !== [] && is_numeric($values[0]) && (float) $values[0] > (float) $target,
                'lt' => $values !== [] && is_numeric($values[0]) && (float) $values[0] < (float) $target,
                'filled' => ($values !== []) === ($target !== false),
                'empty' => ($values === []) === ($target !== false),
            };
        }
        return false;
    }

    /** Answers arrive as strings from HTML forms; YAML may hold ints and booleans. */
    public static function norm(mixed $v): string
    {
        return match (true) {
            $v === null, $v === false => '',
            $v === true => '1',
            is_float($v) && floor($v) === $v => (string) (int) $v,
            is_scalar($v) => trim((string) $v),
            default => '',
        };
    }

    /** Field ids a condition reads (for the schema check). @return list<string> */
    public static function fields(mixed $condition): array
    {
        if (!is_array($condition)) {
            return [];
        }
        $out = [];
        foreach (['all', 'any'] as $k) {
            foreach ((array) ($condition[$k] ?? []) as $c) {
                $out = array_merge($out, self::fields($c));
            }
        }
        if (isset($condition['not'])) {
            $out = array_merge($out, self::fields($condition['not']));
        }
        if (isset($condition['field'])) {
            $out[] = (string) $condition['field'];
        }
        return $out;
    }

    /** A problem with the shape of a condition, or null. */
    public static function problem(mixed $condition): ?string
    {
        if (!is_array($condition) || $condition === []) {
            return 'must be a map like {field: x, eq: y}';
        }
        foreach (['all', 'any'] as $k) {
            if (isset($condition[$k])) {
                if (!is_array($condition[$k]) || !array_is_list($condition[$k]) || $condition[$k] === []) {
                    return "'{$k}' must be a non-empty list of conditions";
                }
                foreach ($condition[$k] as $c) {
                    if (($p = self::problem($c)) !== null) {
                        return $p;
                    }
                }
                return null;
            }
        }
        if (array_key_exists('not', $condition)) {
            return self::problem($condition['not']);
        }
        if (!isset($condition['field']) || !is_string($condition['field']) || $condition['field'] === '') {
            return "needs 'field' (or all / any / not)";
        }
        $ops = array_values(array_intersect(array_keys($condition), self::OPERATORS));
        if (count($ops) !== 1) {
            return 'needs exactly one of ' . implode(', ', self::OPERATORS);
        }
        if (in_array($ops[0], ['in', 'not_in'], true) && !is_array($condition[$ops[0]])) {
            return "'{$ops[0]}' needs a list, e.g. [a, b]";
        }
        $unknown = array_diff(array_keys($condition), ['field', $ops[0]]);
        if ($unknown !== []) {
            return 'unknown key ' . implode(', ', $unknown);
        }
        return null;
    }
}
