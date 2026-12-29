<?php

declare(strict_types=1);

namespace VendingMachine\Domain;

use InvalidArgumentException;

/**
 * A stocked slot: a product and how many of it the machine currently holds.
 */
final readonly class Item
{
    public function __construct(
        private Product $product,
        private int $count,
    ) {
        if ($count < 0) {
            throw new InvalidArgumentException(sprintf('Item count cannot be negative, got %d.', $count));
        }
    }

    public function product(): Product
    {
        return $this->product;
    }

    public function count(): int
    {
        return $this->count;
    }

    public function inStock(): bool
    {
        return $this->count > 0;
    }

    public function dispense(): self
    {
        if (!$this->inStock()) {
            throw new InvalidArgumentException(
                sprintf('Cannot dispense "%s": out of stock.', $this->product->name()),
            );
        }

        return new self($this->product, $this->count - 1);
    }

    public function restock(int $count): self
    {
        return new self($this->product, $count);
    }
}
