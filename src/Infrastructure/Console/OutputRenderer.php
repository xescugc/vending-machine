<?php

declare(strict_types=1);

namespace VendingMachine\Infrastructure\Console;

use VendingMachine\Domain\Coin;
use VendingMachine\Domain\CoinBundle;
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
     * @param list<Coin> $dispensable coin denominations shown as available change (largest
     *                                first); the composition root passes the change strategy's
     *                                own list, so the view never drifts from what the machine
     *                                actually hands back. Any other coin held in the bank is
     *                                shown as a stored coin instead. Defaults to the sub-unit
     *                                coins (the 1.00 is accepted but never dispensed).
     */
    public function __construct(private array $dispensable = [Coin::C25, Coin::C10, Coin::C5])
    {
    }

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
            '  STATUS                          show balance, stock and change',
            '  HELP | ?                        show this help',
            '  QUIT | EXIT                     leave',
            '',
            'Chain actions with commas, e.g. "1, 0.25, 0.25, GET-SODA".',
            '',
            'Products:',
        ];

        foreach ($catalogue->items() as $item) {
            $product = $item->product();
            // The menu: selector, price and name. Live stock counts belong to STATUS, so
            // HELP stays a stable reference the customer can read.
            $lines[] = sprintf(
                '  %-6s %-6s %s',
                $product->selector()->value(),
                $product->price()->format(),
                $product->name(),
            );
        }

        return $lines;
    }

    /**
     * @return list<string>
     */
    public function status(Money $inserted, ItemInventory $catalogue, CoinBundle $bank): array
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

        // The coins the machine can actually hand back, largest first. Every dispensable
        // denomination is listed, including any at zero, so a drained coin stays visible.
        $lines[] = 'Change available:';
        foreach ($this->dispensable as $coin) {
            $lines[] = sprintf('  %-6s %d', $coin->money()->format(), $bank->count($coin));
        }

        // Coins held but never given as change (e.g. the 1.00) are stored value, shown apart
        // so they are never mistaken for available change.
        foreach ($this->storedDenominations() as $coin) {
            $lines[] = sprintf('Stored %s coins: %d', $coin->money()->format(), $bank->count($coin));
        }

        return $lines;
    }

    /**
     * Accepted denominations the strategy does not dispense as change, largest first.
     *
     * @return list<Coin>
     */
    private function storedDenominations(): array
    {
        $dispensableValues = array_map(static fn (Coin $coin): int => $coin->value, $this->dispensable);

        $stored = array_values(array_filter(
            Coin::cases(),
            static fn (Coin $coin): bool => !in_array($coin->value, $dispensableValues, true),
        ));
        usort($stored, static fn (Coin $a, Coin $b): int => $b->value <=> $a->value);

        return $stored;
    }

    /**
     * Interactive-mode acknowledgement for a single inserted coin, e.g. "  inserted 1.00".
     */
    public function inserted(Coin $coin): string
    {
        return '  inserted ' . $coin->money()->format();
    }

    /**
     * Interactive-mode running-balance line, e.g. "  balance: 1.50".
     */
    public function balance(Money $amount): string
    {
        return '  balance: ' . $amount->format();
    }

    /**
     * Interactive-mode feedback for a product selection: the vended item and any change on
     * their own labelled lines, or the refusal reason when the sale was refused.
     *
     * @param list<Output> $outputs
     *
     * @return list<string>
     */
    public function vended(array $outputs): array
    {
        $lines = [];
        $change = [];
        foreach ($outputs as $output) {
            if ($output instanceof Dispensed) {
                $lines[] = '  vended: ' . strtoupper($output->product()->name());
            } elseif ($output instanceof Refused) {
                $lines[] = '  refused: ' . $this->refusal($output->reason());
            } elseif ($output instanceof CoinReturned) {
                $change[] = $output->coin()->money()->format();
            }
        }

        if ($change !== []) {
            $lines[] = '  change: ' . implode(', ', $change);
        }

        return $lines;
    }

    /**
     * Interactive-mode feedback for RETURN-COIN: the coins handed back, or "nothing".
     *
     * @param list<Output> $outputs
     *
     * @return list<string>
     */
    public function returned(array $outputs): array
    {
        $coins = [];
        foreach ($outputs as $output) {
            if ($output instanceof CoinReturned) {
                $coins[] = $output->coin()->money()->format();
            }
        }

        return ['  returned: ' . ($coins === [] ? 'nothing' : implode(', ', $coins))];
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
