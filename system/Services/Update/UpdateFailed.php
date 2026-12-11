<?php

declare(strict_types=1);

namespace App\Services\Update;

use RuntimeException;

/** An update that stopped. $log holds every step so far; $rolledBack says whether files and DB were restored. */
final class UpdateFailed extends RuntimeException
{
    /** @param list<array{time:string, step:string, message:string}> $log */
    public function __construct(string $message, public readonly array $log = [], public readonly bool $rolledBack = false)
    {
        parent::__construct($message);
    }
}
