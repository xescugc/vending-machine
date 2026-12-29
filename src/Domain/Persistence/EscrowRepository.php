<?php

declare(strict_types=1);

namespace VendingMachine\Domain\Persistence;

use VendingMachine\Domain\Escrow;
use VendingMachine\Domain\VendingMachineId;

interface EscrowRepository
{
    public function getEscrow(VendingMachineId $id): Escrow;

    public function saveEscrow(VendingMachineId $id, Escrow $escrow): void;
}
