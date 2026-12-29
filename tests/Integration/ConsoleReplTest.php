<?php

declare(strict_types=1);

namespace VendingMachine\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use VendingMachine\Infrastructure\Console\LineProcessor;
use VendingMachine\Infrastructure\Console\MachineFactory;

final class ConsoleReplTest extends TestCase
{
    private LineProcessor $repl;

    protected function setUp(): void
    {
        $this->repl = MachineFactory::create(); // in-memory, default catalogue
    }

    #[Test]
    public function inserting_coins_produces_no_output(): void
    {
        self::assertSame([], $this->repl->process('0.25')->output());
    }

    #[Test]
    public function returning_coins_lists_them_back(): void
    {
        $this->repl->process('0.10');
        $this->repl->process('0.10');

        self::assertSame(['0.10, 0.10'], $this->repl->process('RETURN-COIN')->output());
    }

    #[Test]
    public function buying_with_change_reports_the_item_and_coins(): void
    {
        self::assertSame(['WATER, 0.25, 0.10'], $this->repl->process('1, GET-WATER')->output());
    }

    #[Test]
    public function an_unknown_token_is_reported(): void
    {
        self::assertSame(['Unknown command: FIZZ'], $this->repl->process('FIZZ')->output());
    }

    #[Test]
    public function selecting_an_unknown_product_reports_no_such_product(): void
    {
        self::assertSame(['NO SUCH PRODUCT'], $this->repl->process('GET-COLA')->output());
    }

    #[Test]
    public function status_reports_the_balance(): void
    {
        $this->repl->process('0.25');

        $output = $this->repl->process('STATUS')->output();
        self::assertSame('Inserted: 0.25', $output[0]);
    }

    #[Test]
    public function help_lists_the_commands(): void
    {
        self::assertSame('Commands:', $this->repl->process('?')->output()[0]);
    }

    #[Test]
    public function quit_signals_the_loop_to_stop(): void
    {
        self::assertTrue($this->repl->process('quit')->shouldQuit());
    }

    #[Test]
    public function service_restocks_and_sparsely_sets_items(): void
    {
        // Empty the soda slot, then a purchase attempt must be refused.
        self::assertSame(['OK'], $this->repl->process('SERVICE items:SODA=0')->output());
        self::assertSame(['OUT OF STOCK'], $this->repl->process('1, 0.25, 0.25, GET-SODA')->output());
    }

    #[Test]
    public function service_rejects_an_unknown_product(): void
    {
        $output = $this->repl->process('SERVICE items:COLA=3')->output();
        self::assertSame(['Error: Unknown product "COLA".'], $output);
    }

    #[Test]
    public function service_rejects_a_malformed_count(): void
    {
        $output = $this->repl->process('SERVICE items:WATER=lots')->output();
        self::assertStringContainsString('non-negative whole number', $output[0]);
    }
}
