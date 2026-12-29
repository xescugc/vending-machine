<?php

declare(strict_types=1);

namespace VendingMachine\Application;

use VendingMachine\Domain\Output\Output;

/**
 * The result of an action: either the machine's outputs, or an infrastructure failure
 * message. Business outcomes (refusals) are carried as Output values inside a successful
 * result; only genuine infrastructure failures make a result "failed".
 */
final readonly class ActionResult
{
    /**
     * @param list<Output> $outputs
     */
    private function __construct(private array $outputs, private ?string $error)
    {
    }

    /**
     * @param list<Output> $outputs
     */
    public static function ok(array $outputs): self
    {
        return new self($outputs, null);
    }

    public static function failed(string $error): self
    {
        return new self([], $error);
    }

    public function isOk(): bool
    {
        return $this->error === null;
    }

    /**
     * @return list<Output>
     */
    public function outputs(): array
    {
        return $this->outputs;
    }

    public function error(): ?string
    {
        return $this->error;
    }
}
