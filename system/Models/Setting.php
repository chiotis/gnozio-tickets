<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Vendor-editable settings stored as JSON in the settings table.
 * Secrets that the installer creates (app key) live in storage/config.local.php instead.
 */
final class Setting
{
    private static ?array $cache = null;

    public static function get(string $key, mixed $default = null): mixed
    {
        self::load();
        return array_key_exists($key, self::$cache) ? self::$cache[$key] : $default;
    }

    public static function set(string $key, mixed $value): void
    {
        Database::query(
            'INSERT INTO settings (key, value_json) VALUES (?, ?)
             ON CONFLICT(key) DO UPDATE SET value_json = excluded.value_json',
            [$key, json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]
        );
        self::load();
        self::$cache[$key] = $value;
    }

    /** @param array<string,mixed> $values */
    public static function setMany(array $values): void
    {
        foreach ($values as $key => $value) {
            self::set($key, $value);
        }
    }

    public static function flush(): void
    {
        self::$cache = null;
        \App\Services\Content\SiteTexts::flush();
    }

    private static function load(): void
    {
        if (self::$cache !== null) {
            return;
        }
        self::$cache = [];
        if (!Database::isConnected() && !\App\Core\Config::isInstalled()) {
            return; // Not installed: do not create an empty database file.
        }
        try {
            foreach (Database::all('SELECT key, value_json FROM settings') as $row) {
                self::$cache[$row['key']] = json_decode($row['value_json'], true);
            }
        } catch (\PDOException) {
            // Before installation the table does not exist yet; defaults apply.
        }
    }
}
