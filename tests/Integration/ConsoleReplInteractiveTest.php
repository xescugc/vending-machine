<?php

declare(strict_types=1);

namespace VendingMachine\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use VendingMachine\Infrastructure\Console\LineProcessor;
use VendingMachine\Infrastructure\Console\MachineFactory;

/**
 * Exercises the REPL's interactive presentation: every action is acknowledged, including
 * coin inserts (silent in bare mode), and the running balance is shown while money is held.
 */
final class ConsoleReplInteractiveTest extends TestCase
{
    private LineProcessor $repl;

    protected function setUp(): void
    {
        $this->repl = MachineFactory::create(null, true); // in-memory, interactive
    }

    #[Test]
    public function inserting_a_coin_is_acknowledged_with_the_balance(): void
    {
        self::assertSame(
            ['  inserted 1.00', '  balance: 1.00'],
            $this->repl->process('1')->output(),
        );
    }

    #[Test]
    public function a_vend_with_change_shows_item_and_change_and_no_balance(): void
    {
        self::assertSame(
            ['  inserted 1.00', '  vended: WATER', '  change: 0.25, 0.10'],
            $this->repl->process('1, GET-WATER')->output(),
        );
    }

    #[Test]
    public function a_refused_vend_still_reports_the_held_balance(): void
    {
        self::assertSame(
            ['  inserted 0.25', '  refused: INSUFFICIENT FUNDS', '  balance: 0.25'],
            $this->repl->process('0.25, GET-WATER')->output(),
        );
    }

    #[Test]
    public function returning_coins_lists_them_back(): void
    {
        $this->repl->process('0.10');
        $this->repl->process('0.10');

        self::assertSame(['  returned: 0.10, 0.10'], $this->repl->process('RETURN-COIN')->output());
    }

    #[Test]
    public function returning_with_an_empty_escrow_says_nothing(): void
    {
        self::assertSame(['  returned: nothing'], $this->repl->process('RETURN-COIN')->output());
    }

    #[Test]
    public function meta_commands_are_unaffected_by_interactive_mode(): void
    {
        self::assertSame('Commands:', $this->repl->process('?')->output()[0]);
    }
}
