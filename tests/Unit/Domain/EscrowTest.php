<?php

declare(strict_types=1);

namespace VendingMachine\Tests\Unit\Domain;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use VendingMachine\Domain\Coin;
use VendingMachine\Domain\CoinBundle;
use VendingMachine\Domain\Escrow;
use VendingMachine\Domain\Money;

final class EscrowTest extends TestCase
{
    #[Test]
    public function a_fresh_escrow_is_empty(): void
    {
        $escrow = Escrow::empty();

        self::assertTrue($escrow->isEmpty());
        self::assertTrue($escrow->total()->isZero());
    }

    #[Test]
    public function inserting_coins_accumulates_their_value(): void
    {
        $escrow = Escrow::empty()->insert(Coin::C25)->insert(Coin::C10);

        self::assertFalse($escrow->isEmpty());
        self::assertTrue($escrow->total()->equals(Money::fromCents(35)));
    }

    #[Test]
    public function it_exposes_the_exact_coins_held_largest_first(): void
    {
        $escrow = Escrow::empty()->insert(Coin::C10)->insert(Coin::C100)->insert(Coin::C10);

        self::assertSame([Coin::C100, Coin::C10, Coin::C10], $escrow->heldCoins());
    }

    #[Test]
    public function it_can_be_built_from_and_expose_a_bundle(): void
    {
        $bundle = CoinBundle::fromCounts([25 => 2]);

        self::assertTrue(Escrow::fromBundle($bundle)->coins()->equals($bundle));
    }
}
