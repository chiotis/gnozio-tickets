<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Plain PHP templates in system/Views. A template is rendered first; its output is then
 * passed to the layout (system/Views/layouts/<name>.php) as $content.
 */
final class View
{
    /** Values a template hands to its layout, e.g. View::share('meta', [...]) for SEO tags. */
    private static array $shared = [];

    public static function render(string $template, array $data = [], ?string $layout = null): string
    {
        if ($layout !== null) {
            self::$shared = [];
        }
        $content = self::file(SYSTEM_PATH . '/Views/' . $template . '.php', $data);
        if ($layout === null) {
            return $content;
        }
        $layoutData = array_merge($data, self::$shared, ['content' => $content]);
        self::$shared = [];
        return self::file(SYSTEM_PATH . '/Views/layouts/' . $layout . '.php', $layoutData);
    }

    public static function share(string $key, mixed $value): void
    {
        self::$shared[$key] = $value;
    }

    /** Render a partial from inside a template. */
    public static function partial(string $name, array $data = []): string
    {
        return self::file(SYSTEM_PATH . '/Views/partials/' . $name . '.php', $data);
    }

    private static function file(string $__file, array $__data): string
    {
        if (!is_file($__file)) {
            throw new RuntimeException('View not found: ' . $__file);
        }
        extract($__data, EXTR_SKIP);
        ob_start();
        try {
            include $__file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }
}
