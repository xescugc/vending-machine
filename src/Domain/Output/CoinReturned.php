<?php

declare(strict_types=1);

namespace VendingMachine\Domain\Output;

use VendingMachine\Domain\Coin;

final readonly class CoinReturned implements Output
{
    public function __construct(private Coin $coin)
    {
    }

    public function coin(): Coin
    {
        return $this->coin;
    }
}
