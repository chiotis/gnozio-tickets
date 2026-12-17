<?php

declare(strict_types=1);

namespace App\Services\Mail;

use App\Core\Lang;
use App\Models\Setting;

/**
 * The editable texts of the notification emails (Settings → Email templates, docs/EMAILS.md).
 * Each text is a translation key; an admin may replace it per language. An empty override
 * means "use the built-in text". The layout, booking summary, tickets and links stay as built.
 * Placeholders are written as :name, as in the built-in texts.
 */
final class EmailTexts
{
    public const SETTING = 'emails.texts';
    public const MAX_SUBJECT = 200;
    public const MAX_TEXT = 5000;

    /** Editable templates: name => [translation key => placeholders it may use]. */
    public const TEMPLATES = [
        'common' => [
            'email.hello' => ['name'],
            'email.booking.view' => [],
        ],
        'booking_received' => [
            'email.received.subject' => ['ref'],
            'email.received.body' => ['amount', 'time'],
            'email.received.button' => [],
            'email.received.note' => [],
        ],
        'booking_confirmed' => [
            'email.confirmed.subject' => ['ref'],
            'email.confirmed.body' => ['amount'],
            'email.confirmed.body_free' => [],
        ],
        'deposit_confirmed' => [
            'email.deposit.subject' => ['ref'],
            'email.deposit.body' => ['amount', 'balance'],
            'email.deposit.how_to_pay' => [],
        ],
        'balance_reminder' => [
            'email.balance_reminder.subject' => ['ref'],
            'email.balance_reminder.body' => ['balance'],
        ],
        'balance_recorded' => [
            'email.balance_recorded.subject' => ['ref'],
            'email.balance_recorded.body' => ['amount'],
        ],
        'tickets_changed' => [
            'email.tickets_changed.subject' => ['ref'],
            'email.tickets_changed.body' => [],
        ],
        'booking_cancelled' => [
            'email.cancelled.subject' => ['ref'],
            'email.cancelled.body' => ['ref'],
        ],
        'booking_conflict' => [
            'email.conflict.subject' => ['ref'],
            'email.conflict.body' => ['amount'],
        ],
        'staff_new_booking' => [
            'email.staff_new.subject' => ['ref', 'event'],
            'email.staff_new.body_paid' => ['ref', 'name', 'email'],
            'email.staff_new.body_deposit' => ['ref', 'name', 'email'],
            'email.staff_new.open' => [],
        ],
        'staff_payment_problem' => [
            'email.staff_problem.subject_conflict' => ['ref'],
            'email.staff_problem.body_conflict' => ['ref', 'name', 'email'],
            'email.staff_problem.subject_duplicate' => ['ref'],
            'email.staff_problem.body_duplicate' => ['ref', 'name', 'email'],
        ],
        'account_verify' => [
            'email.verify.subject' => [],
            'email.verify.body' => [],
            'email.verify.button' => [],
            'email.verify.note' => [],
        ],
        'password_reset' => [
            'email.reset.subject' => [],
            'email.reset.body' => [],
            'email.reset.button' => [],
            'email.reset.note' => [],
        ],
        'user_invite' => [
            'email.invite.subject' => ['site'],
            'email.invite.body' => ['site'],
            'email.invite.button' => [],
            'email.invite.note' => [],
        ],
    ];

    /** Who receives each template, for the list in Settings. */
    public const AUDIENCE = [
        'common' => 'buyer', 'booking_received' => 'buyer', 'booking_confirmed' => 'buyer', 'deposit_confirmed' => 'buyer',
        'balance_reminder' => 'buyer', 'balance_recorded' => 'buyer', 'tickets_changed' => 'buyer', 'booking_cancelled' => 'buyer',
        'booking_conflict' => 'buyer', 'staff_new_booking' => 'staff', 'staff_payment_problem' => 'staff',
        'account_verify' => 'account', 'password_reset' => 'account', 'user_invite' => 'account',
    ];

    /** The text in the current language: the admin's override if there is one, else the built-in one. */
    public static function get(string $key, array $params = []): string
    {
        $override = self::overrides()[$key][Lang::locale()] ?? '';
        if (!is_string($override) || trim($override) === '') {
            return Lang::get($key, $params);
        }
        foreach ($params as $name => $value) {
            $override = str_replace(':' . $name, (string) $value, $override);
        }
        return $override;
    }

    /** @return array<string, array<string,string>> key => [locale => text], only what was changed */
    public static function overrides(): array
    {
        $all = Setting::get(self::SETTING, []);
        return is_array($all) ? $all : [];
    }

    public static function exists(string $template): bool
    {
        return isset(self::TEMPLATES[$template]);
    }

    /** Subjects and buttons are one line; the rest may span paragraphs. */
    public static function isMultiline(string $key): bool
    {
        return !preg_match('/\.(subject\w*|button|how_to_pay|open|view|hello)$/', $key);
    }

    /** How many texts of a template have an override in any language. */
    public static function changedCount(string $template): int
    {
        $overrides = self::overrides();
        $n = 0;
        foreach (array_keys(self::TEMPLATES[$template] ?? []) as $key) {
            $n += count(array_filter($overrides[$key] ?? [], static fn ($v) => is_string($v) && trim($v) !== '')) > 0 ? 1 : 0;
        }
        return $n;
    }

    /**
     * Clean the posted texts of one template: [key => [locale => text]], trimmed, CRLF folded,
     * one-line keys without line breaks.
     * @return array{0: array<string, array<string,string>>, 1: array<string,string>} texts and errors (key => translation key)
     */
    public static function clean(string $template, mixed $posted): array
    {
        $texts = [];
        $errors = [];
        foreach (array_keys(self::TEMPLATES[$template] ?? []) as $key) {
            $field = self::fieldName($key);
            $values = is_array($posted) && is_array($posted[$field] ?? null) ? $posted[$field] : [];
            foreach (Lang::AVAILABLE as $code => $_) {
                $v = $values[$code] ?? '';
                $v = is_string($v) ? trim(str_replace("\r\n", "\n", $v)) : '';
                if (!self::isMultiline($key)) {
                    $v = trim(preg_replace('/\s*\n\s*/', ' ', $v) ?? $v);
                }
                $max = str_contains($key, '.subject') ? self::MAX_SUBJECT : self::MAX_TEXT;
                if (mb_strlen($v) > $max) {
                    $errors[$field] = 'email_templates.error.too_long';
                }
                $texts[$key][$code] = $v;
            }
        }
        return [$texts, $errors];
    }

    /** Store a template's texts; empty texts drop the override. */
    public static function save(array $texts): void
    {
        $all = self::overrides();
        foreach ($texts as $key => $byLocale) {
            $kept = array_filter($byLocale, static fn ($v) => is_string($v) && $v !== '');
            if ($kept === []) {
                unset($all[$key]);
            } else {
                $all[$key] = $kept;
            }
        }
        Setting::set(self::SETTING, $all);
    }

    /** Remove every override of a template. */
    public static function reset(string $template): void
    {
        $all = self::overrides();
        foreach (array_keys(self::TEMPLATES[$template] ?? []) as $key) {
            unset($all[$key]);
        }
        Setting::set(self::SETTING, $all);
    }

    /** Form field name of a key (dots are not safe in PHP input names). */
    public static function fieldName(string $key): string
    {
        return str_replace('.', '__', $key);
    }
}
