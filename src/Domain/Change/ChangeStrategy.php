<?php

declare(strict_types=1);

namespace VendingMachine\Domain\Change;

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
}
