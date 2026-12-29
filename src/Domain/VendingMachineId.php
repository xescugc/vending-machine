<?php

declare(strict_types=1);

namespace VendingMachine\Domain;

use InvalidArgumentException;

final readonly class VendingMachineId
{
    private function __construct(private string $value)
    {
    }

    public static function fromString(string $raw): self
    {
        $value = trim($raw);
        if ($value === '') {
            throw new InvalidArgumentException('A machine id cannot be empty.');
        }

        return new self($value);
    }

    public function value(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
