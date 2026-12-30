<?php

declare(strict_types=1);

namespace VendingMachine\Tests\Unit\Domain;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use VendingMachine\Domain\Change\BoundedChangeStrategy;
use VendingMachine\Domain\CoinBundle;
use VendingMachine\Domain\Escrow;
use VendingMachine\Domain\Item;
use VendingMachine\Domain\ItemInventory;
use VendingMachine\Domain\Money;
use VendingMachine\Domain\Output\CoinReturned;
use VendingMachine\Domain\Output\Dispensed;
use VendingMachine\Domain\Output\RefusalReason;
use VendingMachine\Domain\Output\Refused;
use VendingMachine\Domain\Product;
use VendingMachine\Domain\Selector;
use VendingMachine\Domain\ServiceProblem;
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
    private function machine(CoinBundle $bank, ?CoinBundle $escrow = null, int $water = 5, int $juice = 5, int $soda = 5): VendingMachine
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
            Escrow::fromBundle($escrow ?? CoinBundle::empty()),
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
    public function buying_with_exact_change_dispenses_the_item_and_no_change(): void
    {
        // Specification example 1: 1, 0.25, 0.25, GET-SODA -> SODA
        $machine = $this->machine(CoinBundle::empty(), CoinBundle::fromCounts([100 => 1, 25 => 2]));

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
        $machine = $this->machine(CoinBundle::fromCounts([25 => 5, 10 => 5]), CoinBundle::fromCounts([100 => 1]));

        $outputs = $machine->selectProduct(self::sel('WATER'));

        self::assertInstanceOf(Dispensed::class, $outputs[0]);
        self::assertSame('Water', $outputs[0]->product()->name());
        self::assertTrue(self::returnedCoins($outputs)->equals(CoinBundle::fromCounts([25 => 1, 10 => 1])));
        self::assertTrue($machine->insertedAmount()->isZero());
    }

    #[Test]
    public function after_a_sale_the_bank_absorbs_the_payment_and_loses_the_change(): void
    {
        $machine = $this->machine(CoinBundle::fromCounts([25 => 5, 10 => 5]), CoinBundle::fromCounts([100 => 1]));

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
            Escrow::fromBundle(CoinBundle::fromCounts([10 => 10])), // 1.00 in dimes
            new BoundedChangeStrategy(),
        );

        $outputs = $machine->selectProduct(self::sel('SNACK'));

        self::assertInstanceOf(Dispensed::class, $outputs[0]);
        self::assertTrue(self::returnedCoins($outputs)->equals(CoinBundle::fromCounts([10 => 2]))); // 0.20
    }

    #[Test]
    public function selecting_an_empty_slot_is_refused_and_keeps_the_money(): void
    {
        $machine = $this->machine(CoinBundle::fromCounts([25 => 5, 10 => 5]), CoinBundle::fromCounts([100 => 1]), water: 0);

        $outputs = $machine->selectProduct(self::sel('WATER'));

        self::assertEquals([new Refused(RefusalReason::OutOfStock)], $outputs);
        self::assertTrue($machine->insertedAmount()->equals(Money::fromCents(100)));
    }

    #[Test]
    public function selecting_without_enough_money_is_refused_and_keeps_the_money(): void
    {
        $machine = $this->machine(CoinBundle::fromCounts([25 => 5, 10 => 5]), CoinBundle::fromCounts([25 => 1]));

        $outputs = $machine->selectProduct(self::sel('WATER'));

        self::assertEquals([new Refused(RefusalReason::InsufficientFunds)], $outputs);
        self::assertTrue($machine->insertedAmount()->equals(Money::fromCents(25)));
    }

    #[Test]
    public function an_unknown_selector_is_refused(): void
    {
        $machine = $this->machine(CoinBundle::fromCounts([25 => 5]), CoinBundle::fromCounts([100 => 1]));

        $outputs = $machine->selectProduct(self::sel('COLA'));

        self::assertEquals([new Refused(RefusalReason::UnknownSelector)], $outputs);
    }

    #[Test]
    public function a_sale_is_refused_when_exact_change_cannot_be_made(): void
    {
        // Needs 0.35 change but the bank (and escrow) can only offer a quarter.
        $machine = $this->machine(CoinBundle::fromCounts([25 => 1]), CoinBundle::fromCounts([100 => 1]));

        $outputs = $machine->selectProduct(self::sel('WATER'));

        self::assertEquals([new Refused(RefusalReason::ExactChangeUnavailable)], $outputs);
        self::assertTrue($machine->insertedAmount()->equals(Money::fromCents(100)));
        self::assertSame(5, $machine->items()->bySelector(self::sel('WATER'))?->count());
        self::assertTrue($machine->bank()->equals(CoinBundle::fromCounts([25 => 1])));
    }

    #[Test]
    public function servicing_sets_the_bank_and_restocks_items(): void
    {
        $machine = $this->machine(CoinBundle::empty(), water: 0);

        $report = $machine->service([25 => 10], ['WATER' => 8]);

        self::assertTrue($report->accepted);
        self::assertTrue($machine->bank()->equals(CoinBundle::fromCounts([25 => 10])));
        self::assertSame(8, $machine->items()->bySelector(self::sel('WATER'))?->count());
    }

    #[Test]
    public function servicing_leaves_omitted_entries_unchanged(): void
    {
        $machine = $this->machine(CoinBundle::fromCounts([25 => 3]), water: 2, soda: 7);

        // Only restock water; the bank and the soda count must be untouched.
        $report = $machine->service([], ['WATER' => 9]);

        self::assertTrue($report->accepted);
        self::assertTrue($machine->bank()->equals(CoinBundle::fromCounts([25 => 3])));
        self::assertSame(9, $machine->items()->bySelector(self::sel('WATER'))?->count());
        self::assertSame(7, $machine->items()->bySelector(self::sel('SODA'))?->count());
    }

    #[Test]
    public function servicing_is_rejected_when_the_machine_is_not_idle(): void
    {
        // A customer has 0.25 inserted; the operator must not service mid-transaction.
        $machine = $this->machine(CoinBundle::fromCounts([5 => 1]), CoinBundle::fromCounts([25 => 1]), water: 2);

        $report = $machine->service([25 => 10], ['WATER' => 8]);

        self::assertFalse($report->accepted);
        self::assertSame(ServiceProblem::MachineNotIdle, $report->problem);
        self::assertSame('0.25', $report->offender); // the inserted amount, for a clear message
        // Nothing applied — the bank and item count are untouched.
        self::assertTrue($machine->bank()->equals(CoinBundle::fromCounts([5 => 1])));
        self::assertSame(2, $machine->items()->bySelector(self::sel('WATER'))?->count());
        // And the customer's escrow is left intact to be returned or spent.
        self::assertTrue($machine->insertedAmount()->equals(Money::fromCents(25)));
    }

    #[Test]
    public function servicing_an_unknown_product_is_rejected_without_mutation(): void
    {
        $machine = $this->machine(CoinBundle::fromCounts([25 => 3]), water: 2);

        $report = $machine->service([25 => 10], ['COLA' => 4]);

        self::assertFalse($report->accepted);
        self::assertSame(ServiceProblem::UnknownProduct, $report->problem);
        self::assertSame('COLA', $report->offender);
        // Nothing applied — not even the valid coin section before the bad item.
        self::assertTrue($machine->bank()->equals(CoinBundle::fromCounts([25 => 3])));
        self::assertSame(2, $machine->items()->bySelector(self::sel('WATER'))?->count());
    }

    #[Test]
    public function servicing_an_unaccepted_coin_is_rejected(): void
    {
        $machine = $this->machine(CoinBundle::fromCounts([25 => 3]));

        $report = $machine->service([50 => 1], []);

        self::assertFalse($report->accepted);
        self::assertSame(ServiceProblem::UnacceptedCoin, $report->problem);
        self::assertSame('50', $report->offender);
        self::assertTrue($machine->bank()->equals(CoinBundle::fromCounts([25 => 3])));
    }

    #[Test]
    public function servicing_a_negative_count_is_rejected(): void
    {
        $machine = $this->machine(CoinBundle::empty(), water: 5);

        $report = $machine->service([], ['WATER' => -1]);

        self::assertFalse($report->accepted);
        self::assertSame(ServiceProblem::NegativeCount, $report->problem);
        self::assertSame(5, $machine->items()->bySelector(self::sel('WATER'))?->count());
    }
}
