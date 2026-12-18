<?php

declare(strict_types=1);

namespace App\Services\Content;

use App\Core\Lang;
use App\Models\Setting;

/**
 * Buyer-facing texts of the public site that admins may reword (Settings → Site texts,
 * docs/EVENT_PAGE.md, ADR 0019): the event page and the booking form. Each text is a
 * translation key; an override applies per language and an empty one means "built-in".
 * Lang::get() consults overrides() for keys of these groups, so every t() call follows them.
 */
final class SiteTexts
{
    public const SETTING = 'site.texts';
    public const MAX_TEXT = 500;

    /** Group => translation key prefix. */
    public const GROUPS = [
        'event_page' => 'event.',
        'booking_form' => 'book.',
    ];

    /** Keys only staff see: not offered for rewording. */
    private const STAFF_ONLY = ['event.preview_draft', 'event.preview_archived', 'book.not_ready_staff'];

    /** @var array<string, array<string,string>>|null */
    private static ?array $overrides = null;

    public static function exists(string $group): bool
    {
        return isset(self::GROUPS[$group]);
    }

    /** Is the key one that admins may reword? */
    public static function editable(string $key): bool
    {
        foreach (self::GROUPS as $prefix) {
            if (str_starts_with($key, $prefix)) {
                return !in_array($key, self::STAFF_ONLY, true);
            }
        }
        return false;
    }

    /** @return list<string> the keys of a group, in the order of the English language file */
    public static function keys(string $group): array
    {
        $prefix = self::GROUPS[$group] ?? null;
        if ($prefix === null) {
            return [];
        }
        $keys = array_filter(array_keys(Lang::lines('en')), static fn ($k) => str_starts_with($k, $prefix) && self::editable($k));
        return array_values($keys);
    }

    /** The admin's text for a key in a language, or null for the built-in one. */
    public static function override(string $key, string $locale): ?string
    {
        if (!self::editable($key)) {
            return null;
        }
        $v = self::overrides()[$key][$locale] ?? null;
        return is_string($v) && trim($v) !== '' ? $v : null;
    }

    /** @return array<string, array<string,string>> key => [locale => text], only what was changed */
    public static function overrides(): array
    {
        if (self::$overrides === null) {
            $all = Setting::get(self::SETTING, []);
            self::$overrides = is_array($all) ? $all : [];
        }
        return self::$overrides;
    }

    public static function flush(): void
    {
        self::$overrides = null;
    }

    /** Placeholders (:name) a built-in text uses. @return list<string> */
    public static function placeholders(string $key): array
    {
        preg_match_all('/:([a-z_]+)/', Lang::builtin($key, 'en'), $m);
        return array_values(array_unique($m[1]));
    }

    /** How many texts of a group have an override in any language. */
    public static function changedCount(string $group): int
    {
        $n = 0;
        foreach (self::keys($group) as $key) {
            foreach (Lang::AVAILABLE as $code => $_) {
                if (self::override($key, $code) !== null) {
                    $n++;
                    break;
                }
            }
        }
        return $n;
    }

    /**
     * Clean the posted texts of a group: one line each, trimmed.
     * @return array{0: array<string, array<string,string>>, 1: array<string,string>} texts and errors (field => translation key)
     */
    public static function clean(string $group, mixed $posted): array
    {
        $texts = [];
        $errors = [];
        foreach (self::keys($group) as $key) {
            $field = self::fieldName($key);
            $values = is_array($posted) && is_array($posted[$field] ?? null) ? $posted[$field] : [];
            foreach (Lang::AVAILABLE as $code => $_) {
                $v = $values[$code] ?? '';
                $v = is_string($v) ? trim(preg_replace('/\s*\R\s*/u', ' ', $v) ?? $v) : '';
                if (mb_strlen($v) > self::MAX_TEXT) {
                    $errors[$field] = 'site_texts.error.too_long';
                }
                $texts[$key][$code] = $v;
            }
        }
        return [$texts, $errors];
    }

    /** Store texts; empty ones drop the override. */
    public static function save(array $texts): void
    {
        $all = self::overrides();
        foreach ($texts as $key => $byLocale) {
            if (!self::editable((string) $key)) {
                continue;
            }
            $kept = array_filter($byLocale, static fn ($v) => is_string($v) && $v !== '');
            if ($kept === []) {
                unset($all[$key]);
            } else {
                $all[$key] = $kept;
            }
        }
        Setting::set(self::SETTING, $all);
        self::$overrides = $all;
    }

    /** Remove every override of a group. */
    public static function reset(string $group): void
    {
        $all = self::overrides();
        foreach (self::keys($group) as $key) {
            unset($all[$key]);
        }
        Setting::set(self::SETTING, $all);
        self::$overrides = $all;
    }

    /** Form field name of a key (dots are not safe in PHP input names). */
    public static function fieldName(string $key): string
    {
        return str_replace('.', '__', $key);
    }
}
