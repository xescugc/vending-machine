<?php

declare(strict_types=1);

namespace VendingMachine\Domain\Persistence;

use VendingMachine\Domain\CoinBundle;
use VendingMachine\Domain\VendingMachineId;

interface CoinBankRepository
{
    public function getBank(VendingMachineId $id): CoinBundle;

    public function saveBank(VendingMachineId $id, CoinBundle $bank): void;
}
