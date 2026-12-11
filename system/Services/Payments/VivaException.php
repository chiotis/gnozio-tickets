<?php

declare(strict_types=1);

namespace App\Services\Payments;

/** Viva could not be reached or answered with an error. Never shown to buyers verbatim. */
final class VivaException extends \RuntimeException
{
    public function __construct(public readonly string $step, public readonly int $httpStatus = 0, string $detail = '')
    {
        parent::__construct("Viva {$step} failed (HTTP {$httpStatus})" . ($detail !== '' ? ': ' . substr($detail, 0, 300) : ''));
    }
}
