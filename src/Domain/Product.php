<?php

declare(strict_types=1);

namespace VendingMachine\Domain;

/**
 * A product in the catalogue. Configurable data (not an enum): the catalogue is
 * operational and changes without any hardware change. The price lives on the product.
 */
final readonly class Product
{
    public function __construct(
        private string $id,
        private string $name,
        private Selector $selector,
        private Money $price,
    ) {
    }

    public function id(): string
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function selector(): Selector
    {
        return $this->selector;
    }

    public function price(): Money
    {
        return $this->price;
    }
}
