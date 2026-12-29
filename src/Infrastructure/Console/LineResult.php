<?php

declare(strict_types=1);

namespace VendingMachine\Infrastructure\Console;

/**
 * The outcome of handling one input line: the lines to print, and whether the REPL should
 * stop.
 */
final readonly class LineResult
{
    /**
     * @param list<string> $output
     */
    private function __construct(private array $output, private bool $quit)
    {
    }

    public static function silent(): self
    {
        return new self([], false);
    }

    public static function line(string $line): self
    {
        return new self([$line], false);
    }

    /**
     * @param list<string> $lines
     */
    public static function text(array $lines): self
    {
        return new self($lines, false);
    }

    public static function quit(): self
    {
        return new self([], true);
    }

    /**
     * @return list<string>
     */
    public function output(): array
    {
        return $this->output;
    }

    public function shouldQuit(): bool
    {
        return $this->quit;
    }
}
