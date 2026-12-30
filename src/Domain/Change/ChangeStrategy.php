<?php

declare(strict_types=1);

namespace VendingMachine\Domain\Change;

use VendingMachine\Domain\Coin;
use VendingMachine\Domain\CoinBundle;
use VendingMachine\Domain\Money;

/**
 * Computes the coins to hand back as change for a given amount, drawn from the coins
 * currently available.
 *
 * Implementations are pure: no state, no side effects.
 */
interface ChangeStrategy
{
    /**
     * @return CoinBundle|null the coins to dispense (empty when no change is due),
     *                         or null when the exact amount cannot be formed
     */
    public function makeChange(Money $amount, CoinBundle $available): ?CoinBundle;

    /**
     * The coin denominations this strategy may hand back as change, largest first. Lets
     * callers (e.g. a status view) reflect what counts as change without duplicating the
     * knowledge; a coin the machine accepts but never dispenses is absent from this list.
     *
     * @return list<Coin>
     */
    public function dispensableDenominations(): array;
}
