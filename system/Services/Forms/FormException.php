<?php

declare(strict_types=1);

namespace App\Services\Forms;

/** A form definition that cannot be used. errors() lists every problem with its path. */
final class FormException extends \RuntimeException
{
    /** @param list<string> $errors */
    public function __construct(private readonly array $errors)
    {
        parent::__construct(implode("\n", $errors));
    }

    /** @return list<string> */
    public function errors(): array
    {
        return $this->errors;
    }
}
