<?php

declare(strict_types=1);

namespace App\Services\Pricing;

/**
 * The result of PricingEngine::quote(): ordered line items, totals and the payment plan.
 * Messages are ['key' => translation key, 'params' => [...]] so the engine stays free of I/O.
 */
final class Quote
{
    /** @var list<array{kind:string, ref:string, label:mixed, quantity:int, unit_cents:int, total_cents:int, attendee:?int}> */
    public array $lines = [];
    /** @var list<array{key:string, params:array, field:?string}> */
    public array $errors = [];
    /** @var list<array{key:string, params:array}> */
    public array $warnings = [];
    /** @var list<array> codes applied: id, code, booker, amount_cents */
    public array $codes = [];
    /** @var array<string,int> quota key => amount this booking needs */
    public array $demands = [];

    public ?string $packageId = null;
    public ?array $tier = null;
    public int $persons = 0;
    public int $totalCents = 0;
    public bool $fullAllowed = true;
    public ?int $depositCents = null;
    public string $paymentMode = 'full';
    public int $dueNowCents = 0;
    public int $balanceCents = 0;

    public function __construct(public readonly string $currency)
    {
    }

    public function line(string $kind, string $ref, mixed $label, int $quantity, int $unit, ?int $attendee = null, mixed $detail = null): void
    {
        $this->lines[] = ['kind' => $kind, 'ref' => $ref, 'label' => $label, 'detail' => $detail, 'quantity' => $quantity,
            'unit_cents' => $unit, 'total_cents' => $quantity * $unit, 'attendee' => $attendee];
    }

    public function error(string $key, array $params = [], ?string $field = null): void
    {
        $this->errors[] = ['key' => $key, 'params' => $params, 'field' => $field];
    }

    public function warn(string $key, array $params = []): void
    {
        $this->warnings[] = ['key' => $key, 'params' => $params];
    }

    public function ok(): bool
    {
        return $this->errors === [] && $this->packageId !== null;
    }

    public function sum(): int
    {
        return array_sum(array_column($this->lines, 'total_cents'));
    }
}
