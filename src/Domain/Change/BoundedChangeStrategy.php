<?php

declare(strict_types=1);

namespace VendingMachine\Domain\Change;

use VendingMachine\Domain\Coin;
use VendingMachine\Domain\CoinBundle;
use VendingMachine\Domain\Money;

/**
 * Makes change with the fewest coins while respecting the finite supply on hand.
 *
 * A greedy algorithm (take the largest coin that fits) is optimal only with unlimited
 * coins; with a finite bank it can dead-end on a solution that exists (e.g. 30 from a
 * single 25 and three 10s). This uses bounded-supply dynamic programming instead: each
 * available coin is a 0/1 knapsack item, and dp[v] is the fewest coins forming value v.
 *
 * By default the machine only dispenses the sub-unit coins; the 1.00 coin is accepted but
 * never given as change.
 */
final class BoundedChangeStrategy implements ChangeStrategy
{
    private const int UNREACHABLE = PHP_INT_MAX;

    /**
     * @var list<Coin> denominations the machine will dispense, largest first
     */
    private array $dispensable;

    /**
     * @param list<Coin>|null $dispensable defaults to the sub-unit coins (no 1.00)
     */
    public function __construct(?array $dispensable = null)
    {
        $this->dispensable = $dispensable ?? [Coin::C25, Coin::C10, Coin::C5];
    }

    /**
     * @return list<Coin>
     */
    public function dispensableDenominations(): array
    {
        return $this->dispensable;
    }

    public function makeChange(Money $amount, CoinBundle $available): ?CoinBundle
    {
        $target = $amount->cents();
        if ($target === 0) {
            return CoinBundle::empty();
        }

        $items = $this->dispensableItems($available);

        /** @var array<int, int> $fewestCoins value => fewest coins forming it */
        $fewestCoins = array_fill(0, $target + 1, self::UNREACHABLE);
        $fewestCoins[0] = 0;
        /** @var array<int, int> $cameFrom value => coin value used to reach it */
        $cameFrom = [];

        foreach ($items as $coinValue) {
            for ($value = $target; $value >= $coinValue; --$value) {
                $previous = $fewestCoins[$value - $coinValue];
                if ($previous !== self::UNREACHABLE && $previous + 1 < $fewestCoins[$value]) {
                    $fewestCoins[$value] = $previous + 1;
                    $cameFrom[$value] = $coinValue;
                }
            }
        }

        if ($fewestCoins[$target] === self::UNREACHABLE) {
            return null;
        }

        return $this->reconstruct($target, $cameFrom);
    }

    /**
     * Expands the available coins into individual 0/1 knapsack items, keeping only the
     * denominations the machine is allowed to dispense.
     *
     * @return list<int> coin values in cents
     */
    private function dispensableItems(CoinBundle $available): array
    {
        $items = [];
        foreach ($this->dispensable as $coin) {
            for ($i = 0, $held = $available->count($coin); $i < $held; ++$i) {
                $items[] = $coin->value;
            }
        }

        return $items;
    }

    /**
     * @param array<int, int> $cameFrom
     */
    private function reconstruct(int $target, array $cameFrom): CoinBundle
    {
        $counts = [];
        for ($value = $target; $value > 0; $value -= $cameFrom[$value]) {
            $coinValue = $cameFrom[$value];
            $counts[$coinValue] = ($counts[$coinValue] ?? 0) + 1;
        }

        return CoinBundle::fromCounts($counts);
    }
}
