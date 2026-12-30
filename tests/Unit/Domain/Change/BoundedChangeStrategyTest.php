<?php

declare(strict_types=1);

namespace VendingMachine\Tests\Unit\Domain\Change;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use VendingMachine\Domain\Change\BoundedChangeStrategy;
use VendingMachine\Domain\Coin;
use VendingMachine\Domain\CoinBundle;
use VendingMachine\Domain\Money;

final class BoundedChangeStrategyTest extends TestCase
{
    private BoundedChangeStrategy $strategy;

    protected function setUp(): void
    {
        $this->strategy = new BoundedChangeStrategy();
    }

    #[Test]
    public function it_exposes_the_dispensable_denominations_largest_first(): void
    {
        self::assertSame([Coin::C25, Coin::C10, Coin::C5], $this->strategy->dispensableDenominations());
    }

    #[Test]
    public function the_dispensable_denominations_are_configurable(): void
    {
        $strategy = new BoundedChangeStrategy([Coin::C25, Coin::C5]);

        self::assertSame([Coin::C25, Coin::C5], $strategy->dispensableDenominations());
    }

    #[Test]
    public function no_change_due_returns_an_empty_bundle(): void
    {
        $change = $this->strategy->makeChange(Money::fromCents(0), CoinBundle::fromCounts([25 => 5]));

        self::assertNotNull($change);
        self::assertTrue($change->isEmpty());
    }

    #[Test]
    public function it_makes_change_with_the_fewest_coins(): void
    {
        $bank = CoinBundle::fromCounts([25 => 5, 10 => 5, 5 => 5]);

        $change = $this->strategy->makeChange(Money::fromCents(35), $bank);

        self::assertNotNull($change);
        self::assertTrue($change->equals(CoinBundle::fromCounts([25 => 1, 10 => 1])));
    }

    #[Test]
    public function it_prefers_fewer_coins_when_several_combinations_exist(): void
    {
        // 30 can be 25+5 (2 coins) or 10+10+10 (3 coins); it must pick the former.
        $bank = CoinBundle::fromCounts([25 => 1, 10 => 3, 5 => 10]);

        $change = $this->strategy->makeChange(Money::fromCents(30), $bank);

        self::assertNotNull($change);
        self::assertTrue($change->equals(CoinBundle::fromCounts([25 => 1, 5 => 1])));
    }

    #[Test]
    public function it_succeeds_where_a_greedy_algorithm_would_fail(): void
    {
        // The classic case: greedy takes the 25 then dead-ends; 10+10+10 is the answer.
        $bank = CoinBundle::fromCounts([25 => 1, 10 => 3]);

        $change = $this->strategy->makeChange(Money::fromCents(30), $bank);

        self::assertNotNull($change);
        self::assertTrue($change->equals(CoinBundle::fromCounts([10 => 3])));
    }

    #[Test]
    public function it_returns_null_when_exact_change_is_impossible(): void
    {
        // Need 5 but the bank only holds quarters.
        $change = $this->strategy->makeChange(Money::fromCents(5), CoinBundle::fromCounts([25 => 2]));

        self::assertNull($change);
    }

    #[Test]
    public function it_never_dispenses_a_one_unit_coin_as_change(): void
    {
        // 135 must come from small coins only, ignoring the 1.00 coins in the bank.
        $bank = CoinBundle::fromCounts([100 => 5, 25 => 5, 10 => 1]);

        $change = $this->strategy->makeChange(Money::fromCents(135), $bank);

        self::assertNotNull($change);
        self::assertSame(0, $change->count(Coin::C100));
        self::assertTrue($change->equals(CoinBundle::fromCounts([25 => 5, 10 => 1])));
    }

    #[Test]
    public function a_bank_of_only_one_unit_coins_cannot_make_small_change(): void
    {
        $change = $this->strategy->makeChange(Money::fromCents(50), CoinBundle::fromCounts([100 => 10]));

        self::assertNull($change);
    }
}
