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
    public function status_lists_the_coin_bank(): void
    {
        $output = $this->repl->process('STATUS')->output();

        self::assertContains('Change available:', $output);
        self::assertContains('  0.25   20', $output);             // seeded quarters, dispensable
        self::assertContains('Stored 1.00 coins: 10', $output);   // held but never given as change
        self::assertNotContains('  1.00   10', $output);          // 1.00 is not listed as change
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
    public function service_is_refused_while_coins_are_inserted(): void
    {
        $this->repl->process('0.25');

        $output = $this->repl->process('SERVICE items:SODA=0')->output();
        self::assertStringContainsString('not idle', $output[0]);

        // The machine becomes serviceable again once the coins are returned.
        $this->repl->process('RETURN-COIN');
        self::assertSame(['OK'], $this->repl->process('SERVICE items:SODA=0')->output());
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

    #[Test]
    public function service_rejects_a_numeric_selector_cleanly(): void
    {
        // A digit-only selector coerces to an int array key; it must be reported as an
        // unknown product, not crash with a leaked engine error.
        self::assertSame(['Error: Unknown product "8".'], $this->repl->process('SERVICE items:8=5')->output());
    }

    #[Test]
    public function the_service_coins_section_sets_the_bank(): void
    {
        // Drain every dispensable coin, then overpaying must fail for lack of change —
        // proving the coins: section actually reached and changed the bank.
        self::assertSame(['OK'], $this->repl->process('SERVICE coins:0.25=0,0.10=0,0.05=0')->output());
        self::assertSame(['EXACT CHANGE UNAVAILABLE'], $this->repl->process('1, GET-WATER')->output());
    }

    #[Test]
    public function service_rejects_an_unaccepted_coin_denomination(): void
    {
        $output = $this->repl->process('SERVICE coins:0.30=5')->output();
        self::assertStringContainsString('not an accepted coin', $output[0]);
    }

    #[Test]
    public function returning_a_one_unit_coin_gives_it_back_verbatim(): void
    {
        // The 1.00 is never dispensed as change, but RETURN-COIN hands it back exactly.
        self::assertSame(['1.00'], $this->repl->process('1, RETURN-COIN')->output());
    }

    #[Test]
    public function commands_are_case_insensitive(): void
    {
        self::assertSame(['INSUFFICIENT FUNDS'], $this->repl->process('get-water')->output());
    }

    #[Test]
    public function space_separated_forms_are_accepted(): void
    {
        self::assertSame(['WATER, 0.25, 0.10'], $this->repl->process('1, GET WATER')->output());
    }

    #[Test]
    public function the_space_form_of_return_coin_is_accepted(): void
    {
        self::assertSame(['0.25'], $this->repl->process('0.25, RETURN COIN')->output());
    }

    #[Test]
    public function an_empty_selector_is_an_unknown_command(): void
    {
        self::assertSame(['Unknown command: GET-'], $this->repl->process('GET-')->output());
    }

    #[Test]
    public function an_unknown_service_section_is_rejected(): void
    {
        $output = $this->repl->process('SERVICE foo:WATER=1')->output();
        self::assertStringContainsString('expected "coins:" or "items:"', $output[0]);
    }

    #[Test]
    public function a_trailing_comma_and_blank_tokens_are_ignored(): void
    {
        self::assertSame([], $this->repl->process('0.25, , ')->output());
    }

    #[Test]
    public function a_bare_service_is_a_no_op(): void
    {
        self::assertSame(['OK'], $this->repl->process('SERVICE')->output());
    }

    #[Test]
    public function returning_with_an_empty_escrow_is_silent(): void
    {
        self::assertSame([], $this->repl->process('RETURN-COIN')->output());
    }

    #[Test]
    public function exit_also_signals_the_loop_to_stop(): void
    {
        self::assertTrue($this->repl->process('exit')->shouldQuit());
    }
}
