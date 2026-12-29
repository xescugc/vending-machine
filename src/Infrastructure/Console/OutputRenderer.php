<?php

declare(strict_types=1);

namespace VendingMachine\Infrastructure\Console;

use VendingMachine\Domain\ItemInventory;
use VendingMachine\Domain\Money;
use VendingMachine\Domain\Output\CoinReturned;
use VendingMachine\Domain\Output\Dispensed;
use VendingMachine\Domain\Output\Output;
use VendingMachine\Domain\Output\RefusalReason;
use VendingMachine\Domain\Output\Refused;

/**
 * Turns domain outputs and machine state into the text the REPL prints. Kept separate from
 * parsing and dispatch so the exact wording lives in one place and can be tested on its own.
 */
final class OutputRenderer
{
    /**
     * Renders a run of outputs as a single comma-separated line, e.g. "WATER, 0.25, 0.10".
     * Returns an empty string when there is nothing to show (for example after inserting a
     * coin), so the caller can choose to print nothing.
     *
     * @param list<Output> $outputs
     */
    public function renderOutputs(array $outputs): string
    {
        $tokens = [];
        foreach ($outputs as $output) {
            $tokens[] = $this->tokenFor($output);
        }

        return implode(', ', $tokens);
    }

    /**
     * @return list<string>
     */
    public function help(ItemInventory $catalogue): array
    {
        $lines = [
            'Commands:',
            '  0.05 | 0.10 | 0.25 | 1          insert a coin',
            '  GET-<PRODUCT>                   buy a product (e.g. GET-WATER)',
            '  RETURN-COIN                     return the inserted coins',
            '  SERVICE coins:0.25=10 items:WATER=5   restock coins and/or items',
            '  STATUS                          show balance and stock',
            '  HELP | ?                        show this help',
            '  QUIT | EXIT                     leave',
            '',
            'Chain actions with commas, e.g. "1, 0.25, 0.25, GET-SODA".',
            '',
            'Products:',
        ];

        foreach ($catalogue->items() as $item) {
            $product = $item->product();
            $lines[] = sprintf(
                '  %-6s %-6s %s (%d in stock)',
                $product->selector()->value(),
                $product->price()->format(),
                $product->name(),
                $item->count(),
            );
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    public function status(Money $inserted, ItemInventory $catalogue): array
    {
        $lines = [sprintf('Inserted: %s', $inserted->format())];
        foreach ($catalogue->items() as $item) {
            $lines[] = sprintf(
                '  %-6s %-6s %d in stock',
                $item->product()->selector()->value(),
                $item->product()->price()->format(),
                $item->count(),
            );
        }

        return $lines;
    }

    private function tokenFor(Output $output): string
    {
        return match (true) {
            $output instanceof Dispensed => strtoupper($output->product()->name()),
            $output instanceof CoinReturned => $output->coin()->money()->format(),
            $output instanceof Refused => $this->refusal($output->reason()),
            default => throw new \LogicException('Unknown output type: ' . $output::class),
        };
    }

    private function refusal(RefusalReason $reason): string
    {
        return match ($reason) {
            RefusalReason::OutOfStock => 'OUT OF STOCK',
            RefusalReason::InsufficientFunds => 'INSUFFICIENT FUNDS',
            RefusalReason::ExactChangeUnavailable => 'EXACT CHANGE UNAVAILABLE',
            RefusalReason::UnknownSelector => 'NO SUCH PRODUCT',
        };
    }
}
