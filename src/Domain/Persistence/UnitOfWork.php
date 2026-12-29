<?php

declare(strict_types=1);

namespace VendingMachine\Domain\Persistence;

/**
 * Runs a piece of work so that its writes are atomic: all are committed, or — if the work
 * throws — none are.
 */
interface UnitOfWork
{
    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function transactional(callable $work): mixed;
}
