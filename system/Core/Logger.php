<?php

declare(strict_types=1);

namespace App\Core;

/** Appends lines to storage/logs/app-YYYY-MM.log. Never log secrets, passwords or tokens. */
final class Logger
{
    public static function error(string $message, array $context = []): void
    {
        self::write('ERROR', $message, $context);
    }

    public static function info(string $message, array $context = []): void
    {
        self::write('INFO', $message, $context);
    }

    private static function write(string $level, string $message, array $context): void
    {
        $dir = STORAGE_PATH . '/logs';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            error_log($message);
            return;
        }
        $line = sprintf("[%s] %s %s %s\n", gmdate('c'), $level, $message,
            $context ? json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '');
        @file_put_contents($dir . '/app-' . gmdate('Y-m') . '.log', $line, FILE_APPEND | LOCK_EX);
    }
}
