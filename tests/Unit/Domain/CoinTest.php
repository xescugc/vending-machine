<?php

declare(strict_types=1);

namespace VendingMachine\Tests\Unit\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use VendingMachine\Domain\Coin;
use VendingMachine\Domain\Money;

final class CoinTest extends TestCase
{
    #[Test]
    public function a_coin_knows_its_monetary_value(): void
    {
        self::assertTrue(Coin::C5->money()->equals(Money::fromCents(5)));
        self::assertTrue(Coin::C25->money()->equals(Money::fromCents(25)));
        self::assertTrue(Coin::C100->money()->equals(Money::fromCents(100)));
    }

    #[Test]
    #[DataProvider('validStrings')]
    public function it_parses_accepted_coin_strings(string $raw, Coin $expected): void
    {
        self::assertSame($expected, Coin::fromString($raw));
    }

    /**
     * @return iterable<string, array{string, Coin}>
     */
    public static function validStrings(): iterable
    {
        yield '0.05' => ['0.05', Coin::C5];
        yield '0.10' => ['0.10', Coin::C10];
        yield '0.25' => ['0.25', Coin::C25];
        yield '1' => ['1', Coin::C100];
        yield '1.00' => ['1.00', Coin::C100];
        yield 'with spaces' => ['  0.25 ', Coin::C25];
    }

    #[Test]
    #[DataProvider('invalidStrings')]
    public function it_rejects_values_that_are_not_accepted_coins(string $raw): void
    {
        self::assertNull(Coin::fromString($raw));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidStrings(): iterable
    {
        yield '0.50 (not a coin)' => ['0.50'];
        yield '2 (not a coin)' => ['2'];
        yield 'letters' => ['abc'];
        yield 'empty' => [''];
        yield 'too many decimals' => ['0.255'];
    }
}
