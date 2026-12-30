<?php

declare(strict_types=1);

namespace VendingMachine\Infrastructure\Console;

use InvalidArgumentException;
use VendingMachine\Application\ActionResult;
use VendingMachine\Application\DescribeMachine;
use VendingMachine\Application\InsertCoin;
use VendingMachine\Application\ReturnCoins;
use VendingMachine\Application\SelectProduct;
use VendingMachine\Application\ServiceMachine;
use VendingMachine\Domain\Coin;
use VendingMachine\Domain\Output\Output;
use VendingMachine\Domain\Persistence\PersistenceException;
use VendingMachine\Domain\Selector;
use VendingMachine\Domain\VendingMachineId;

/**
 * The transport core: turns one typed line into use-case calls and a rendered reply. It owns
 * only parsing and dispatch — every business rule lives behind the use cases — so it stays
 * thin and the whole command surface is unit-testable without a terminal.
 */
final readonly class LineProcessor
{
    public function __construct(
        private VendingMachineId $id,
        private InsertCoin $insertCoin,
        private ReturnCoins $returnCoins,
        private SelectProduct $selectProduct,
        private ServiceMachine $serviceMachine,
        private DescribeMachine $describe,
        private OutputRenderer $renderer,
        private bool $interactive = false,
    ) {
    }

    public function process(string $raw): LineResult
    {
        $line = trim($raw);
        if ($line === '') {
            return LineResult::silent();
        }

        $low = strtolower($line);
        if ($low === 'quit' || $low === 'exit') {
            return LineResult::quit();
        }

        try {
            if ($low === 'help' || $low === '?') {
                return LineResult::text($this->renderer->help($this->describe->catalogue($this->id)));
            }
            if ($low === 'status') {
                return LineResult::text($this->renderer->status(
                    $this->describe->insertedAmount($this->id),
                    $this->describe->catalogue($this->id),
                    $this->describe->coinBank($this->id),
                ));
            }
            if ($low === 'service' || str_starts_with($low, 'service ')) {
                return $this->service($line);
            }

            return $this->interactive ? $this->actionsInteractive($line) : $this->actions($line);
        } catch (PersistenceException $e) {
            return LineResult::line('Error: ' . $e->getMessage());
        } catch (\Throwable $e) {
            // Last-resort net: the use cases already turn expected failures into values, so
            // reaching here means an impossible state (a panic). Degrade to an error line and
            // keep the REPL alive rather than crashing the process.
            return LineResult::line('Unexpected error: ' . $e->getMessage());
        }
    }

    private function actions(string $line): LineResult
    {
        /** @var list<Output> $outputs */
        $outputs = [];
        foreach (explode(',', $line) as $tokenRaw) {
            $token = trim($tokenRaw);
            if ($token === '') {
                continue;
            }

            $result = $this->dispatch($token);
            if ($result === null) {
                return LineResult::line(sprintf('Unknown command: %s', $token));
            }
            if (!$result->isOk()) {
                return LineResult::line('Error: ' . $result->error());
            }

            $outputs = array_merge($outputs, $result->outputs());
        }

        $rendered = $this->renderer->renderOutputs($outputs);

        return $rendered === '' ? LineResult::silent() : LineResult::line($rendered);
    }

    /**
     * The interactive counterpart to actions(): the same dispatch, but each action is turned
     * into labelled feedback lines and the line ends with the running balance while money is
     * held. The bare actions() path is left exactly as the piped/spec contract needs it.
     */
    private function actionsInteractive(string $line): LineResult
    {
        /** @var list<string> $lines */
        $lines = [];
        foreach (explode(',', $line) as $tokenRaw) {
            $token = trim($tokenRaw);
            if ($token === '') {
                continue;
            }

            $result = $this->dispatch($token);
            if ($result === null) {
                return LineResult::line(sprintf('Unknown command: %s', $token));
            }
            if (!$result->isOk()) {
                return LineResult::line('Error: ' . $result->error());
            }

            foreach ($this->feedback($token, $result->outputs()) as $feedbackLine) {
                $lines[] = $feedbackLine;
            }
        }

        $balance = $this->describe->insertedAmount($this->id);
        if (!$balance->isZero()) {
            $lines[] = $this->renderer->balance($balance);
        }

        return $lines === [] ? LineResult::silent() : LineResult::text($lines);
    }

    /**
     * Labelled feedback for one dispatched token. Classified by the same rules dispatch()
     * uses, so a coin insert (which produces no Output) is still acknowledged.
     *
     * @param list<Output> $outputs
     *
     * @return list<string>
     */
    private function feedback(string $token, array $outputs): array
    {
        $low = strtolower($token);

        if ($low === 'return-coin' || $low === 'return coin' || $low === 'return') {
            return $this->renderer->returned($outputs);
        }

        if (str_starts_with($low, 'get-') || str_starts_with($low, 'get ')) {
            return $this->renderer->vended($outputs);
        }

        $coin = Coin::fromString($token);

        return $coin === null ? [] : [$this->renderer->inserted($coin)];
    }

    private function dispatch(string $token): ?ActionResult
    {
        $low = strtolower($token);

        if ($low === 'return-coin' || $low === 'return coin' || $low === 'return') {
            return $this->returnCoins->returnAll($this->id);
        }

        if (str_starts_with($low, 'get-') || str_starts_with($low, 'get ')) {
            $selectorValue = trim(substr($token, 4));
            if ($selectorValue === '') {
                return null;
            }

            return $this->selectProduct->select($this->id, Selector::fromString($selectorValue));
        }

        $coin = Coin::fromString($token);
        if ($coin !== null) {
            return $this->insertCoin->insert($this->id, $coin);
        }

        return null;
    }

    private function service(string $line): LineResult
    {
        $rest = trim(substr($line, strlen('service')));

        try {
            [$coinCounts, $itemCounts] = $this->parseService($rest);
        } catch (InvalidArgumentException $e) {
            return LineResult::line('Error: ' . $e->getMessage());
        }

        $result = $this->serviceMachine->service($this->id, $coinCounts, $itemCounts);

        return LineResult::line($result->isOk() ? 'OK' : ('Error: ' . $result->error()));
    }

    /**
     * @return array{0: array<int, int>, 1: array<string, int>}
     */
    private function parseService(string $rest): array
    {
        $coinCounts = [];
        $itemCounts = [];
        if ($rest === '') {
            return [$coinCounts, $itemCounts];
        }

        $parts = preg_split('/\s+/', $rest) ?: [];
        foreach ($parts as $part) {
            $low = strtolower($part);
            if (str_starts_with($low, 'coins:')) {
                foreach ($this->pairs(substr($part, 6)) as [$key, $value]) {
                    $coin = Coin::fromString($key);
                    if ($coin === null) {
                        throw new InvalidArgumentException(sprintf('"%s" is not an accepted coin.', $key));
                    }
                    $coinCounts[$coin->value] = $value;
                }
            } elseif (str_starts_with($low, 'items:')) {
                foreach ($this->pairs(substr($part, 6)) as [$key, $value]) {
                    $itemCounts[strtoupper($key)] = $value;
                }
            } else {
                throw new InvalidArgumentException(sprintf('expected "coins:" or "items:", got "%s".', $part));
            }
        }

        return [$coinCounts, $itemCounts];
    }

    /**
     * @return list<array{0: string, 1: int}>
     */
    private function pairs(string $section): array
    {
        $pairs = [];
        foreach (explode(',', $section) as $pair) {
            $pair = trim($pair);
            if ($pair === '') {
                continue;
            }

            $eq = strpos($pair, '=');
            if ($eq === false) {
                throw new InvalidArgumentException(sprintf('expected key=value, got "%s".', $pair));
            }

            $key = trim(substr($pair, 0, $eq));
            $valueText = trim(substr($pair, $eq + 1));
            if ($key === '' || !ctype_digit($valueText)) {
                throw new InvalidArgumentException(sprintf('"%s" needs a non-negative whole number.', $pair));
            }

            $pairs[] = [$key, (int) $valueText];
        }

        return $pairs;
    }
}
