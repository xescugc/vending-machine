<?php

declare(strict_types=1);

namespace VendingMachine\Domain;

use InvalidArgumentException;

/**
 * A monetary amount held as a non-negative integer number of cents.
 *
 * Money is never represented as a float: all arithmetic stays in integer cents.
 */
final readonly class Money
{
    private function __construct(private int $cents)
    {
        if ($cents < 0) {
            throw new InvalidArgumentException(sprintf('Money cannot be negative, got %d cents.', $cents));
        }
    }

    public static function fromCents(int $cents): self
    {
        return new self($cents);
    }

    public function cents(): int
    {
        return $this->cents;
    }

    public function isZero(): bool
    {
        return $this->cents === 0;
    }

    public function plus(self $other): self
    {
        return new self($this->cents + $other->cents);
    }

    public function minus(self $other): self
    {
        return new self($this->cents - $other->cents);
    }

    public function equals(self $other): bool
    {
        return $this->cents === $other->cents;
    }

    public function greaterThanOrEqual(self $other): bool
    {
        return $this->cents >= $other->cents;
    }

    public function lessThan(self $other): bool
    {
        return $this->cents < $other->cents;
    }

    /**
     * Formats the amount as a plain decimal string, e.g. 65 -> "0.65", 5 -> "0.05".
     */
    public function format(): string
    {
        return sprintf('%d.%02d', intdiv($this->cents, 100), $this->cents % 100);
    }
}
