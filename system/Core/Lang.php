<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Translations from system/Lang/{el,en}.php (flat 'area.key' => 'text' arrays).
 * Missing keys fall back to English, then to the key itself, so a gap is visible but harmless.
 */
final class Lang
{
    public const AVAILABLE = ['el' => 'Ελληνικά', 'en' => 'English'];
    private const FALLBACK = 'en';

    private static string $locale = 'en';
    /** @var array<string, array<string,string>> */
    private static array $lines = [];

    public static function setLocale(string $locale): void
    {
        self::$locale = isset(self::AVAILABLE[$locale]) ? $locale : self::FALLBACK;
    }

    public static function locale(): string
    {
        return self::$locale;
    }

    public static function isAvailable(string $locale): bool
    {
        return isset(self::AVAILABLE[$locale]);
    }

    /** The text in a language: the admin's wording from Settings → Site texts if any, else the built-in one. */
    public static function get(string $key, array $params = [], ?string $locale = null): string
    {
        $locale ??= self::$locale;
        $text = \App\Services\Content\SiteTexts::override($key, $locale) ?? self::builtin($key, $locale);
        foreach ($params as $name => $value) {
            $text = str_replace(':' . $name, (string) $value, $text);
        }
        return $text;
    }

    /** The text shipped in the language files, ignoring the admin's wording. */
    public static function builtin(string $key, ?string $locale = null): string
    {
        $locale ??= self::$locale;
        return self::lines($locale)[$key] ?? self::lines(self::FALLBACK)[$key] ?? $key;
    }

    /** @return array<string,string> */
    public static function lines(string $locale): array
    {
        if (!isset(self::$lines[$locale])) {
            $file = SYSTEM_PATH . '/Lang/' . $locale . '.php';
            self::$lines[$locale] = is_file($file) ? require $file : [];
        }
        return self::$lines[$locale];
    }
}
