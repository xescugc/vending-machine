<?php

declare(strict_types=1);

namespace VendingMachine\Tests\Unit\Domain;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use VendingMachine\Domain\Money;

final class MoneyTest extends TestCase
{
    #[Test]
    public function it_exposes_its_value_in_cents(): void
    {
        self::assertSame(65, Money::fromCents(65)->cents());
    }

    #[Test]
    public function zero_is_zero(): void
    {
        self::assertTrue(Money::fromCents(0)->isZero());
        self::assertFalse(Money::fromCents(1)->isZero());
    }

    #[Test]
    public function it_rejects_a_negative_amount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::fromCents(-1);
    }

    #[Test]
    public function it_adds(): void
    {
        self::assertTrue(
            Money::fromCents(65)->plus(Money::fromCents(35))->equals(Money::fromCents(100)),
        );
    }

    #[Test]
    public function it_subtracts(): void
    {
        self::assertTrue(
            Money::fromCents(100)->minus(Money::fromCents(65))->equals(Money::fromCents(35)),
        );
    }

    #[Test]
    public function it_refuses_to_subtract_below_zero(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::fromCents(65)->minus(Money::fromCents(100));
    }

    #[Test]
    public function it_compares_amounts(): void
    {
        $sixtyFive = Money::fromCents(65);
        $oneEuro = Money::fromCents(100);

        self::assertTrue($oneEuro->greaterThanOrEqual($sixtyFive));
        self::assertTrue($sixtyFive->greaterThanOrEqual($sixtyFive));
        self::assertFalse($sixtyFive->greaterThanOrEqual($oneEuro));

        self::assertTrue($sixtyFive->lessThan($oneEuro));
        self::assertFalse($oneEuro->lessThan($sixtyFive));
    }

    #[Test]
    public function it_formats_as_a_decimal_string(): void
    {
        self::assertSame('0.00', Money::fromCents(0)->format());
        self::assertSame('0.05', Money::fromCents(5)->format());
        self::assertSame('0.65', Money::fromCents(65)->format());
        self::assertSame('1.00', Money::fromCents(100)->format());
        self::assertSame('1.50', Money::fromCents(150)->format());
    }
}
