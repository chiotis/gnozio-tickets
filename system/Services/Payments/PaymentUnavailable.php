<?php

declare(strict_types=1);

namespace App\Services\Payments;

/** The buyer cannot be sent to pay right now. $reason: not_configured | not_payable | busy | viva_error */
final class PaymentUnavailable extends \RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('Payment unavailable: ' . $reason);
    }
}
