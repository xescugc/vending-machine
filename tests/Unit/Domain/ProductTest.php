<?php

declare(strict_types=1);

namespace VendingMachine\Tests\Unit\Domain;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use VendingMachine\Domain\Money;
use VendingMachine\Domain\Product;
use VendingMachine\Domain\Selector;

final class ProductTest extends TestCase
{
    #[Test]
    public function it_exposes_its_attributes(): void
    {
        $product = new Product('water', 'Water', Selector::fromString('WATER'), Money::fromCents(65));

        self::assertSame('water', $product->id());
        self::assertSame('Water', $product->name());
        self::assertTrue($product->selector()->equals(Selector::fromString('WATER')));
        self::assertTrue($product->price()->equals(Money::fromCents(65)));
    }
}
