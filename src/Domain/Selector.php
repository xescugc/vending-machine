<?php

declare(strict_types=1);

namespace VendingMachine\Domain;

use InvalidArgumentException;

/**
 * The code a customer uses to pick a product, e.g. "WATER". Normalised to upper case.
 */
final readonly class Selector
{
    private function __construct(private string $value)
    {
    }

    public static function fromString(string $raw): self
    {
        $value = strtoupper(trim($raw));
        if ($value === '') {
            throw new InvalidArgumentException('A selector cannot be empty.');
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
