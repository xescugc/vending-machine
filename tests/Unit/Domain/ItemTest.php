<?php

declare(strict_types=1);

namespace VendingMachine\Tests\Unit\Domain;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use VendingMachine\Domain\Item;
use VendingMachine\Domain\Money;
use VendingMachine\Domain\Product;
use VendingMachine\Domain\Selector;

final class ItemTest extends TestCase
{
    private function water(int $count): Item
    {
        $product = new Product('water', 'Water', Selector::fromString('WATER'), Money::fromCents(65));

        return new Item($product, $count);
    }

    #[Test]
    public function it_knows_whether_it_is_in_stock(): void
    {
        self::assertTrue($this->water(1)->inStock());
        self::assertFalse($this->water(0)->inStock());
    }

    #[Test]
    public function dispensing_reduces_the_count_by_one(): void
    {
        self::assertSame(2, $this->water(3)->dispense()->count());
    }

    #[Test]
    public function it_cannot_be_dispensed_when_empty(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->water(0)->dispense();
    }

    #[Test]
    public function restocking_sets_an_absolute_count(): void
    {
        self::assertSame(5, $this->water(2)->restock(5)->count());
    }

    #[Test]
    public function it_rejects_a_negative_count(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->water(-1);
    }
}
