<?php

declare(strict_types=1);

namespace VendingMachine\Tests\Unit\Domain;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use VendingMachine\Domain\Change\BoundedChangeStrategy;
use VendingMachine\Domain\Coin;
use VendingMachine\Domain\CoinBundle;
use VendingMachine\Domain\Item;
use VendingMachine\Domain\ItemInventory;
use VendingMachine\Domain\Money;
use VendingMachine\Domain\Output\CoinReturned;
use VendingMachine\Domain\Output\Dispensed;
use VendingMachine\Domain\Output\RefusalReason;
use VendingMachine\Domain\Output\Refused;
use VendingMachine\Domain\Product;
use VendingMachine\Domain\Selector;
use VendingMachine\Domain\VendingMachine;
use VendingMachine\Domain\VendingMachineId;

final class VendingMachineTest extends TestCase
{
    private static function sel(string $code): Selector
    {
        return Selector::fromString($code);
    }

    /**
     * Standard catalogue: Water 0.65, Juice 1.00, Soda 1.50.
     */
    private function machine(CoinBundle $bank, int $water = 5, int $juice = 5, int $soda = 5): VendingMachine
    {
        $items = new ItemInventory(
            new Item(new Product('water', 'Water', self::sel('WATER'), Money::fromCents(65)), $water),
            new Item(new Product('juice', 'Juice', self::sel('JUICE'), Money::fromCents(100)), $juice),
            new Item(new Product('soda', 'Soda', self::sel('SODA'), Money::fromCents(150)), $soda),
        );

        return new VendingMachine(
            VendingMachineId::fromString('vm-1'),
            $items,
            $bank,
            CoinBundle::empty(),
            new BoundedChangeStrategy(),
        );
    }

    /**
     * @param list<\VendingMachine\Domain\Output\Output> $outputs
     */
    private static function returnedCoins(array $outputs): CoinBundle
    {
        $bundle = CoinBundle::empty();
        foreach ($outputs as $output) {
            if ($output instanceof CoinReturned) {
                $bundle = $bundle->add($output->coin());
            }
        }

        return $bundle;
    }

    #[Test]
    public function inserting_coins_increases_the_inserted_amount(): void
    {
        $machine = $this->machine(CoinBundle::empty());

        $machine->insertCoin(Coin::C25);
        $machine->insertCoin(Coin::C10);

        self::assertTrue($machine->insertedAmount()->equals(Money::fromCents(35)));
    }

    #[Test]
    public function returning_coins_gives_back_the_exact_coins_inserted_and_empties_the_escrow(): void
    {
        // Specification example 2: 0.10, 0.10, RETURN-COIN -> 0.10, 0.10
        $machine = $this->machine(CoinBundle::empty());
        $machine->insertCoin(Coin::C10);
        $machine->insertCoin(Coin::C10);

        $outputs = $machine->returnCoins();

        self::assertTrue(self::returnedCoins($outputs)->equals(CoinBundle::fromCounts([10 => 2])));
        self::assertTrue($machine->insertedAmount()->isZero());
    }

    #[Test]
    public function a_one_unit_coin_is_returned_verbatim_on_cancel(): void
    {
        $machine = $this->machine(CoinBundle::empty());
        $machine->insertCoin(Coin::C100);

        $outputs = $machine->returnCoins();

        self::assertTrue(self::returnedCoins($outputs)->equals(CoinBundle::fromCounts([100 => 1])));
    }

    #[Test]
    public function buying_with_exact_change_dispenses_the_item_and_no_change(): void
    {
        // Specification example 1: 1, 0.25, 0.25, GET-SODA -> SODA
        $machine = $this->machine(CoinBundle::empty());
        $machine->insertCoin(Coin::C100);
        $machine->insertCoin(Coin::C25);
        $machine->insertCoin(Coin::C25);

        $outputs = $machine->selectProduct(self::sel('SODA'));

        self::assertCount(1, $outputs);
        self::assertInstanceOf(Dispensed::class, $outputs[0]);
        self::assertSame('Soda', $outputs[0]->product()->name());
        self::assertTrue($machine->insertedAmount()->isZero());
    }

    #[Test]
    public function buying_with_overpayment_dispenses_the_item_and_returns_change(): void
    {
        // Specification example 3: 1, GET-WATER -> WATER, 0.25, 0.10
        $machine = $this->machine(CoinBundle::fromCounts([25 => 5, 10 => 5]));
        $machine->insertCoin(Coin::C100);

        $outputs = $machine->selectProduct(self::sel('WATER'));

        self::assertInstanceOf(Dispensed::class, $outputs[0]);
        self::assertSame('Water', $outputs[0]->product()->name());
        self::assertTrue(self::returnedCoins($outputs)->equals(CoinBundle::fromCounts([25 => 1, 10 => 1])));
        self::assertTrue($machine->insertedAmount()->isZero());
    }

    #[Test]
    public function after_a_sale_the_bank_absorbs_the_payment_and_loses_the_change(): void
    {
        $machine = $this->machine(CoinBundle::fromCounts([25 => 5, 10 => 5]));
        $machine->insertCoin(Coin::C100);

        $machine->selectProduct(self::sel('WATER'));

        // before + inserted 1.00 - change {25:1,10:1}
        self::assertTrue($machine->bank()->equals(CoinBundle::fromCounts([100 => 1, 25 => 4, 10 => 4])));
    }

    #[Test]
    public function inserted_coins_are_available_as_change(): void
    {
        // Empty bank: the change must come from the customer's own inserted coins.
        $items = new ItemInventory(
            new Item(new Product('snack', 'Snack', self::sel('SNACK'), Money::fromCents(80)), 5),
        );
        $machine = new VendingMachine(
            VendingMachineId::fromString('vm-1'),
            $items,
            CoinBundle::empty(),
            CoinBundle::empty(),
            new BoundedChangeStrategy(),
        );
        for ($i = 0; $i < 10; ++$i) {
            $machine->insertCoin(Coin::C10); // 1.00 in dimes
        }

        $outputs = $machine->selectProduct(self::sel('SNACK'));

        self::assertInstanceOf(Dispensed::class, $outputs[0]);
        self::assertTrue(self::returnedCoins($outputs)->equals(CoinBundle::fromCounts([10 => 2]))); // 0.20
    }

    #[Test]
    public function selecting_an_empty_slot_is_refused_and_keeps_the_money(): void
    {
        $machine = $this->machine(CoinBundle::fromCounts([25 => 5, 10 => 5]), water: 0);
        $machine->insertCoin(Coin::C100);

        $outputs = $machine->selectProduct(self::sel('WATER'));

        self::assertEquals([new Refused(RefusalReason::OutOfStock)], $outputs);
        self::assertTrue($machine->insertedAmount()->equals(Money::fromCents(100)));
    }

    #[Test]
    public function selecting_without_enough_money_is_refused_and_keeps_the_money(): void
    {
        $machine = $this->machine(CoinBundle::fromCounts([25 => 5, 10 => 5]));
        $machine->insertCoin(Coin::C25);

        $outputs = $machine->selectProduct(self::sel('WATER'));

        self::assertEquals([new Refused(RefusalReason::InsufficientFunds)], $outputs);
        self::assertTrue($machine->insertedAmount()->equals(Money::fromCents(25)));
    }

    #[Test]
    public function an_unknown_selector_is_refused(): void
    {
        $machine = $this->machine(CoinBundle::fromCounts([25 => 5]));
        $machine->insertCoin(Coin::C100);

        $outputs = $machine->selectProduct(self::sel('COLA'));

        self::assertEquals([new Refused(RefusalReason::UnknownSelector)], $outputs);
    }

    #[Test]
    public function a_sale_is_refused_when_exact_change_cannot_be_made(): void
    {
        // Needs 0.35 change but the bank (and escrow) can only offer a quarter.
        $machine = $this->machine(CoinBundle::fromCounts([25 => 1]));
        $machine->insertCoin(Coin::C100);

        $outputs = $machine->selectProduct(self::sel('WATER'));

        self::assertEquals([new Refused(RefusalReason::ExactChangeUnavailable)], $outputs);
        self::assertTrue($machine->insertedAmount()->equals(Money::fromCents(100)));
        self::assertSame(5, $machine->items()->bySelector(self::sel('WATER'))?->count());
        self::assertTrue($machine->bank()->equals(CoinBundle::fromCounts([25 => 1])));
    }
}
