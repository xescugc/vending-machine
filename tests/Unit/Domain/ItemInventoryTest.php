<?php

declare(strict_types=1);

namespace VendingMachine\Tests\Unit\Domain;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use VendingMachine\Domain\Item;
use VendingMachine\Domain\ItemInventory;
use VendingMachine\Domain\Money;
use VendingMachine\Domain\Product;
use VendingMachine\Domain\Selector;

final class ItemInventoryTest extends TestCase
{
    private function inventory(): ItemInventory
    {
        return new ItemInventory(
            new Item(new Product('water', 'Water', Selector::fromString('WATER'), Money::fromCents(65)), 3),
            new Item(new Product('soda', 'Soda', Selector::fromString('SODA'), Money::fromCents(150)), 0),
        );
    }

    #[Test]
    public function it_finds_an_item_by_selector(): void
    {
        $item = $this->inventory()->bySelector(Selector::fromString('WATER'));

        self::assertNotNull($item);
        self::assertSame('Water', $item->product()->name());
    }

    #[Test]
    public function it_returns_null_for_an_unknown_selector(): void
    {
        self::assertNull($this->inventory()->bySelector(Selector::fromString('COLA')));
    }

    #[Test]
    public function dispensing_decrements_only_that_item(): void
    {
        $after = $this->inventory()->dispense(Selector::fromString('WATER'));

        self::assertSame(2, $after->bySelector(Selector::fromString('WATER'))?->count());
        self::assertSame(0, $after->bySelector(Selector::fromString('SODA'))?->count());
    }

    #[Test]
    public function restocking_sets_an_items_count(): void
    {
        $after = $this->inventory()->restock(Selector::fromString('SODA'), 5);

        self::assertSame(5, $after->bySelector(Selector::fromString('SODA'))?->count());
    }

    #[Test]
    public function restocking_an_unknown_selector_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->inventory()->restock(Selector::fromString('COLA'), 5);
    }

    #[Test]
    public function it_lists_all_items(): void
    {
        self::assertCount(2, $this->inventory()->items());
    }
}
