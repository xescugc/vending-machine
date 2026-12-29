<?php

declare(strict_types=1);

namespace VendingMachine\Tests\Unit\Infrastructure\Console;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use VendingMachine\Domain\Coin;
use VendingMachine\Domain\Money;
use VendingMachine\Domain\Output\CoinReturned;
use VendingMachine\Domain\Output\Dispensed;
use VendingMachine\Domain\Output\RefusalReason;
use VendingMachine\Domain\Output\Refused;
use VendingMachine\Domain\Product;
use VendingMachine\Domain\Selector;
use VendingMachine\Infrastructure\Console\OutputRenderer;

final class OutputRendererTest extends TestCase
{
    private function water(): Product
    {
        return new Product('water', 'Water', Selector::fromString('WATER'), Money::fromCents(65));
    }

    #[Test]
    public function it_renders_a_vend_with_change_as_a_single_line(): void
    {
        $renderer = new OutputRenderer();

        $line = $renderer->renderOutputs([
            new Dispensed($this->water()),
            new CoinReturned(Coin::C25),
            new CoinReturned(Coin::C10),
        ]);

        self::assertSame('WATER, 0.25, 0.10', $line);
    }

    #[Test]
    public function it_renders_returned_coins(): void
    {
        $renderer = new OutputRenderer();

        self::assertSame('0.10, 0.10', $renderer->renderOutputs([
            new CoinReturned(Coin::C10),
            new CoinReturned(Coin::C10),
        ]));
    }

    #[Test]
    public function it_renders_nothing_for_no_outputs(): void
    {
        self::assertSame('', (new OutputRenderer())->renderOutputs([]));
    }

    #[Test]
    public function it_renders_each_refusal_reason(): void
    {
        $renderer = new OutputRenderer();

        self::assertSame('OUT OF STOCK', $renderer->renderOutputs([new Refused(RefusalReason::OutOfStock)]));
        self::assertSame('INSUFFICIENT FUNDS', $renderer->renderOutputs([new Refused(RefusalReason::InsufficientFunds)]));
        self::assertSame('EXACT CHANGE UNAVAILABLE', $renderer->renderOutputs([new Refused(RefusalReason::ExactChangeUnavailable)]));
        self::assertSame('NO SUCH PRODUCT', $renderer->renderOutputs([new Refused(RefusalReason::UnknownSelector)]));
    }
}
