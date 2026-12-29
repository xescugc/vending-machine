<?php

declare(strict_types=1);

namespace VendingMachine\Tests\Unit\Domain;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use VendingMachine\Domain\Selector;

final class SelectorTest extends TestCase
{
    #[Test]
    public function it_normalises_to_an_upper_case_trimmed_code(): void
    {
        self::assertSame('WATER', Selector::fromString('  water ')->value());
    }

    #[Test]
    public function two_selectors_with_the_same_code_are_equal(): void
    {
        self::assertTrue(Selector::fromString('water')->equals(Selector::fromString('WATER')));
        self::assertFalse(Selector::fromString('water')->equals(Selector::fromString('soda')));
    }

    #[Test]
    public function it_rejects_an_empty_code(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Selector::fromString('   ');
    }
}
