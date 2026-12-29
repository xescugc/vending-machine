<?php

declare(strict_types=1);

namespace VendingMachine\Domain;

use VendingMachine\Domain\Change\ChangeStrategy;
use VendingMachine\Domain\Output\CoinReturned;
use VendingMachine\Domain\Output\Dispensed;
use VendingMachine\Domain\Output\Output;
use VendingMachine\Domain\Output\RefusalReason;
use VendingMachine\Domain\Output\Refused;

/**
 * The aggregate root. Owns the whole machine state and every business rule; the
 * application layer only loads it, calls a method, and saves it.
 */
final class VendingMachine
{
    public function __construct(
        private readonly VendingMachineId $id,
        private ItemInventory $items,
        private CoinBundle $bank,
        private CoinBundle $escrow,
        private readonly ChangeStrategy $changeStrategy,
    ) {
    }

    public function id(): VendingMachineId
    {
        return $this->id;
    }

    public function items(): ItemInventory
    {
        return $this->items;
    }

    public function bank(): CoinBundle
    {
        return $this->bank;
    }

    public function escrow(): CoinBundle
    {
        return $this->escrow;
    }

    public function insertedAmount(): Money
    {
        return $this->escrow->total();
    }

    /**
     * @return list<Output>
     */
    public function insertCoin(Coin $coin): array
    {
        $this->escrow = $this->escrow->add($coin);

        return [];
    }

    /**
     * Returns the exact coins held in escrow (a 1.00 included) and empties it.
     *
     * @return list<Output>
     */
    public function returnCoins(): array
    {
        $outputs = [];
        foreach ($this->escrow->toCoins() as $coin) {
            $outputs[] = new CoinReturned($coin);
        }
        $this->escrow = CoinBundle::empty();

        return $outputs;
    }

    /**
     * Attempts to vend the product behind a selector. The whole operation is all-or-nothing:
     * nothing changes unless the item is in stock, the money suffices, and exact change can
     * be made.
     *
     * @return list<Output>
     */
    public function selectProduct(Selector $selector): array
    {
        $item = $this->items->bySelector($selector);
        if ($item === null) {
            return [new Refused(RefusalReason::UnknownSelector)];
        }
        if (!$item->inStock()) {
            return [new Refused(RefusalReason::OutOfStock)];
        }

        $price = $item->product()->price();
        $inserted = $this->escrow->total();
        if ($inserted->lessThan($price)) {
            return [new Refused(RefusalReason::InsufficientFunds)];
        }

        // Inserted coins are absorbed into the pool first, then change is made from it.
        $pool = $this->bank->addBundle($this->escrow);
        $change = $this->changeStrategy->makeChange($inserted->minus($price), $pool);
        if ($change === null) {
            return [new Refused(RefusalReason::ExactChangeUnavailable)];
        }

        $this->items = $this->items->dispense($selector);
        $this->bank = $pool->withoutBundle($change);
        $this->escrow = CoinBundle::empty();

        $outputs = [new Dispensed($item->product())];
        foreach ($change->toCoins() as $coin) {
            $outputs[] = new CoinReturned($coin);
        }

        return $outputs;
    }

    /**
     * Operator restock. Sets absolute values; omitted entries are left unchanged.
     *
     * @param array<string, int> $itemCounts selector value => absolute count
     */
    public function service(?CoinBundle $bank, array $itemCounts): void
    {
        if ($bank !== null) {
            $this->bank = $bank;
        }
        foreach ($itemCounts as $selectorValue => $count) {
            $this->items = $this->items->restock(Selector::fromString($selectorValue), $count);
        }
    }
}
