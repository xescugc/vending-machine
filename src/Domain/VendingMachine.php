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
        private Escrow $escrow,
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

    public function escrow(): Escrow
    {
        return $this->escrow;
    }

    public function insertedAmount(): Money
    {
        return $this->escrow->total();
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
        $pool = $this->bank->addBundle($this->escrow->coins());
        $change = $this->changeStrategy->makeChange($inserted->minus($price), $pool);
        if ($change === null) {
            return [new Refused(RefusalReason::ExactChangeUnavailable)];
        }

        $this->items = $this->items->dispense($selector);
        $this->bank = $pool->withoutBundle($change);
        $this->escrow = Escrow::empty();

        $outputs = [new Dispensed($item->product())];
        foreach ($change->toCoins() as $coin) {
            $outputs[] = new CoinReturned($coin);
        }

        return $outputs;
    }

    /**
     * Operator restock. Each named coin/item is set to the given absolute count; omitted
     * entries are left unchanged. The whole command is validated against the accepted coins
     * and the catalogue *before* anything is applied, so an unknown coin/product or a
     * negative count rejects the command with nothing changed — and the aggregate stays safe
     * to call directly: it reports the problem as a value instead of throwing.
     *
     * Servicing requires the machine to be idle: if a customer has coins in escrow the
     * command is rejected (MachineNotIdle) with nothing changed, so an operator never
     * restocks mid-transaction. The escrow itself is left intact to be returned or spent.
     *
     * @param array<int, int>    $coinCounts coin value in cents => absolute count
     * @param array<string, int> $itemCounts selector value => absolute count
     */
    public function service(array $coinCounts, array $itemCounts): ServiceReport
    {
        $inserted = $this->escrow->total();
        if (!$inserted->isZero()) {
            return ServiceReport::rejected(ServiceProblem::MachineNotIdle, $inserted->format());
        }

        foreach ($coinCounts as $value => $count) {
            if (Coin::tryFrom($value) === null) {
                return ServiceReport::rejected(ServiceProblem::UnacceptedCoin, (string) $value);
            }
            if ($count < 0) {
                return ServiceReport::rejected(ServiceProblem::NegativeCount, (string) $value);
            }
        }
        foreach ($itemCounts as $selectorValue => $count) {
            // PHP coerces a numeric-string array key (e.g. "8") to int, so normalise back to
            // string at each iteration boundary — the array<string,int> hint cannot enforce it.
            $selectorValue = (string) $selectorValue;
            if (trim($selectorValue) === '' || !$this->items->has(Selector::fromString($selectorValue))) {
                return ServiceReport::rejected(ServiceProblem::UnknownProduct, $selectorValue);
            }
            if ($count < 0) {
                return ServiceReport::rejected(ServiceProblem::NegativeCount, $selectorValue);
            }
        }

        foreach ($coinCounts as $value => $count) {
            $this->bank = $this->bank->withCount(Coin::from($value), $count);
        }
        foreach ($itemCounts as $selectorValue => $count) {
            $this->items = $this->items->restock(Selector::fromString((string) $selectorValue), $count);
        }

        return ServiceReport::accepted();
    }
}
