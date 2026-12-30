<?php

declare(strict_types=1);

namespace VendingMachine\Tests\Unit\Infrastructure\Console;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use VendingMachine\Domain\Coin;
use VendingMachine\Domain\CoinBundle;
use VendingMachine\Domain\Item;
use VendingMachine\Domain\ItemInventory;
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

    #[Test]
    public function it_acknowledges_an_inserted_coin(): void
    {
        self::assertSame('  inserted 1.00', (new OutputRenderer())->inserted(Coin::C100));
        self::assertSame('  inserted 0.05', (new OutputRenderer())->inserted(Coin::C5));
    }

    #[Test]
    public function it_reports_the_running_balance(): void
    {
        self::assertSame('  balance: 1.50', (new OutputRenderer())->balance(Money::fromCents(150)));
    }

    #[Test]
    public function it_renders_a_vend_with_change_as_labelled_lines(): void
    {
        $lines = (new OutputRenderer())->vended([
            new Dispensed($this->water()),
            new CoinReturned(Coin::C25),
            new CoinReturned(Coin::C10),
        ]);

        self::assertSame(['  vended: WATER', '  change: 0.25, 0.10'], $lines);
    }

    #[Test]
    public function it_renders_a_vend_without_change_as_a_single_line(): void
    {
        self::assertSame(['  vended: WATER'], (new OutputRenderer())->vended([new Dispensed($this->water())]));
    }

    #[Test]
    public function it_renders_a_refused_vend(): void
    {
        self::assertSame(['  refused: OUT OF STOCK'], (new OutputRenderer())->vended([new Refused(RefusalReason::OutOfStock)]));
    }

    #[Test]
    public function it_renders_returned_coins_as_a_labelled_line(): void
    {
        $lines = (new OutputRenderer())->returned([new CoinReturned(Coin::C10), new CoinReturned(Coin::C10)]);

        self::assertSame(['  returned: 0.10, 0.10'], $lines);
    }

    #[Test]
    public function it_renders_an_empty_return_as_nothing(): void
    {
        self::assertSame(['  returned: nothing'], (new OutputRenderer())->returned([]));
    }

    #[Test]
    public function the_help_lists_products_with_prices_but_no_stock_counts(): void
    {
        $inventory = new ItemInventory(new Item($this->water(), 5));

        $lines = (new OutputRenderer())->help($inventory);

        self::assertContains('Products:', $lines);
        self::assertContains('  WATER  0.65   Water', $lines);
        foreach ($lines as $line) {
            self::assertStringNotContainsString('in stock', $line); // counts live in STATUS
        }
    }

    #[Test]
    public function the_status_shows_available_change_and_stored_non_dispensable_coins(): void
    {
        $inventory = new ItemInventory(new Item($this->water(), 5));
        $bank = CoinBundle::fromCounts([100 => 10, 25 => 20, 10 => 20, 5 => 0]);

        $lines = (new OutputRenderer())->status(Money::fromCents(0), $inventory, $bank);

        self::assertContains('Change available:', $lines);
        self::assertContains('  0.25   20', $lines);
        self::assertContains('  0.10   20', $lines);
        self::assertContains('  0.05   0', $lines); // a drained dispensable coin still shows
        self::assertContains('Stored 1.00 coins: 10', $lines);
        // The 1.00 is held but never presented as change.
        self::assertNotContains('  1.00   10', $lines);
    }

    #[Test]
    public function the_status_change_section_follows_the_strategy_dispensable_list(): void
    {
        $renderer = new OutputRenderer([Coin::C25, Coin::C5]); // dimes are not dispensable here
        $inventory = new ItemInventory(new Item($this->water(), 5));
        $bank = CoinBundle::fromCounts([25 => 4, 10 => 7, 5 => 3]);

        $lines = $renderer->status(Money::fromCents(0), $inventory, $bank);

        self::assertContains('  0.25   4', $lines);
        self::assertContains('  0.05   3', $lines);
        self::assertContains('Stored 0.10 coins: 7', $lines); // the 0.10 is now "stored", not change
    }
}
