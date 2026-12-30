<?php

declare(strict_types=1);

namespace VendingMachine\Tests\E2e;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use VendingMachine\Infrastructure\Console\VendingReplCommand;

/**
 * Drives the real Symfony Console command end to end over a scripted input stream, and
 * checks the three examples from the challenge specification produce exactly their outputs.
 */
final class SpecExamplesTest extends TestCase
{
    /**
     * @return list<string> the reply lines, with the startup banner dropped
     */
    private function runScript(string $script): array
    {
        $stream = fopen('php://memory', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, $script);
        rewind($stream);

        $tester = new CommandTester(new VendingReplCommand($stream));
        $tester->execute([]);

        $lines = array_values(array_filter(
            array_map('rtrim', explode("\n", $tester->getDisplay())),
            static fn (string $line): bool => $line !== '',
        ));

        // A non-TTY stream (here a memory stream) is non-interactive: no banner, no prompt,
        // just the bare spec responses. So every line below is real output, nothing to drop.
        return $lines;
    }

    #[Test]
    public function example_1_buy_soda_with_exact_change(): void
    {
        self::assertSame(['SODA'], $this->runScript("1, 0.25, 0.25, GET-SODA\n"));
    }

    #[Test]
    public function example_2_return_coin_after_inserting_money(): void
    {
        self::assertSame(['0.10, 0.10'], $this->runScript("0.10, 0.10, RETURN-COIN\n"));
    }

    #[Test]
    public function example_3_buy_water_without_exact_change(): void
    {
        self::assertSame(['WATER, 0.25, 0.10'], $this->runScript("1, GET-WATER\n"));
    }

    #[Test]
    public function quit_stops_processing_further_lines(): void
    {
        // The second line must never run, so no OUT OF STOCK / SODA appears after it.
        self::assertSame(['INSUFFICIENT FUNDS'], $this->runScript("GET-WATER\nquit\n1, 0.25, 0.25, GET-SODA\n"));
    }

    #[Test]
    public function interactive_mode_shows_the_help_on_open(): void
    {
        $stream = fopen('php://memory', 'r+'); // empty input: open, then immediate EOF
        self::assertIsResource($stream);

        $tester = new CommandTester(new VendingReplCommand($stream, true));
        $tester->execute([]);
        $display = $tester->getDisplay();

        self::assertStringContainsString('Commands:', $display);
        self::assertStringContainsString('Water', $display); // the live catalogue is listed
    }

    #[Test]
    public function interactive_mode_shows_a_banner_prompt_and_confirmations(): void
    {
        $stream = fopen('php://memory', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, "1\n");
        rewind($stream);

        $tester = new CommandTester(new VendingReplCommand($stream, true));
        $tester->execute([]);
        $display = $tester->getDisplay();

        self::assertStringContainsString('Vending machine ready.', $display);
        self::assertStringContainsString('> ', $display);
        self::assertStringContainsString('inserted 1.00', $display);
    }
}
