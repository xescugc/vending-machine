<?php

declare(strict_types=1);

namespace VendingMachine\Domain\Output;

use VendingMachine\Domain\Product;

final readonly class Dispensed implements Output
{
    public function __construct(private Product $product)
    {
    }

    public function product(): Product
    {
        return $this->product;
    }
}
