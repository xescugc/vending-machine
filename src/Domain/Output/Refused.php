<?php

declare(strict_types=1);

namespace VendingMachine\Domain\Output;

final readonly class Refused implements Output
{
    public function __construct(private RefusalReason $reason)
    {
    }

    public function reason(): RefusalReason
    {
        return $this->reason;
    }
}
