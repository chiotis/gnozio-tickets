<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Configuration = system/config.default.php merged with storage/config.local.php.
 * The local file holds secrets and is written by the installer; it is never in the repo.
 */
final class Config
{
    private static array $items = [];

    public static function load(string $localFile): void
    {
        $defaults = require SYSTEM_PATH . '/config.default.php';
        $local = is_file($localFile) ? require $localFile : [];
        self::$items = array_replace_recursive($defaults, is_array($local) ? $local : []);
    }

    public static function all(): array
    {
        return self::$items;
    }

    public static function set(array $items): void
    {
        self::$items = $items;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::$items;
        foreach (explode('.', $key) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return $default;
            }
            $value = $value[$part];
        }
        return $value;
    }

    public static function localPath(): string
    {
        return STORAGE_PATH . '/config.local.php';
    }

    public static function isInstalled(): bool
    {
        return is_file(self::localPath());
    }

    /** Write a PHP config file atomically. */
    public static function write(string $file, array $config): void
    {
        $php = "<?php\n\n// Written by the GnozioTickets installer. Keep this file private.\n\nreturn "
            . var_export($config, true) . ";\n";
        $tmp = $file . '.tmp';
        file_put_contents($tmp, $php, LOCK_EX);
        function_exists('chmod') && @chmod($tmp, 0600);
        rename($tmp, $file);
    }
}
