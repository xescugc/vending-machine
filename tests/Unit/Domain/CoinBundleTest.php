<?php

declare(strict_types=1);

namespace VendingMachine\Tests\Unit\Domain;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use VendingMachine\Domain\Coin;
use VendingMachine\Domain\CoinBundle;
use VendingMachine\Domain\Money;

final class CoinBundleTest extends TestCase
{
    #[Test]
    public function an_empty_bundle_has_no_coins_and_no_value(): void
    {
        $bundle = CoinBundle::empty();

        self::assertTrue($bundle->isEmpty());
        self::assertSame(0, $bundle->count(Coin::C25));
        self::assertTrue($bundle->total()->isZero());
    }

    #[Test]
    public function it_adds_coins_and_sums_their_value(): void
    {
        $bundle = CoinBundle::empty()
            ->add(Coin::C25, 2)
            ->add(Coin::C10);

        self::assertFalse($bundle->isEmpty());
        self::assertSame(2, $bundle->count(Coin::C25));
        self::assertSame(1, $bundle->count(Coin::C10));
        self::assertTrue($bundle->total()->equals(Money::fromCents(60)));
    }

    #[Test]
    public function it_builds_from_a_map_of_counts(): void
    {
        $bundle = CoinBundle::fromCounts([25 => 2, 100 => 1]);

        self::assertTrue($bundle->total()->equals(Money::fromCents(150)));
        self::assertSame(2, $bundle->count(Coin::C25));
        self::assertSame(1, $bundle->count(Coin::C100));
    }

    #[Test]
    public function it_rejects_counts_keyed_by_a_non_coin(): void
    {
        $this->expectException(InvalidArgumentException::class);

        CoinBundle::fromCounts([50 => 1]);
    }

    #[Test]
    public function it_removes_coins(): void
    {
        $bundle = CoinBundle::fromCounts([25 => 3])->remove(Coin::C25, 2);

        self::assertSame(1, $bundle->count(Coin::C25));
    }

    #[Test]
    public function it_refuses_to_remove_more_than_it_holds(): void
    {
        $this->expectException(InvalidArgumentException::class);

        CoinBundle::fromCounts([25 => 1])->remove(Coin::C25, 2);
    }

    #[Test]
    public function it_merges_and_subtracts_whole_bundles(): void
    {
        $merged = CoinBundle::fromCounts([25 => 1])
            ->addBundle(CoinBundle::fromCounts([25 => 1, 10 => 1]));
        self::assertSame(2, $merged->count(Coin::C25));
        self::assertSame(1, $merged->count(Coin::C10));

        $left = $merged->withoutBundle(CoinBundle::fromCounts([25 => 2]));
        self::assertSame(0, $left->count(Coin::C25));
        self::assertSame(1, $left->count(Coin::C10));
    }

    #[Test]
    public function it_expands_to_a_flat_list_of_coins_largest_first(): void
    {
        $coins = CoinBundle::fromCounts([25 => 1, 10 => 2])->toCoins();

        self::assertSame([Coin::C25, Coin::C10, Coin::C10], $coins);
    }

    #[Test]
    public function it_sets_an_absolute_count_for_one_denomination_leaving_others_alone(): void
    {
        $bundle = CoinBundle::fromCounts([25 => 3, 10 => 1]);

        $updated = $bundle->withCount(Coin::C25, 5);
        self::assertSame(5, $updated->count(Coin::C25));
        self::assertSame(1, $updated->count(Coin::C10));

        self::assertSame(0, $bundle->withCount(Coin::C10, 0)->count(Coin::C10));
    }

    #[Test]
    public function it_is_immutable_when_adding(): void
    {
        $original = CoinBundle::fromCounts([25 => 1]);
        $original->add(Coin::C25);

        self::assertSame(1, $original->count(Coin::C25));
    }
}
