<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;

/** The current time, replaceable in tests (prices depend on the booking moment). */
final class Clock
{
    private static ?DateTimeImmutable $frozen = null;

    public static function now(): DateTimeImmutable
    {
        return self::$frozen ?? new DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public static function freeze(?DateTimeImmutable $at): void
    {
        self::$frozen = $at;
    }
}
