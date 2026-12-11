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
    public static function render(string $template, array $data = [], ?string $layout = null): string
    {
        $content = self::file(SYSTEM_PATH . '/Views/' . $template . '.php', $data);
        if ($layout === null) {
            return $content;
        }
        return self::file(SYSTEM_PATH . '/Views/layouts/' . $layout . '.php', $data + ['content' => $content]);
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
