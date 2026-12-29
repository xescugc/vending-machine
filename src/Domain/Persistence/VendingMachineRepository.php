<?php

declare(strict_types=1);

namespace VendingMachine\Domain\Persistence;

use VendingMachine\Domain\VendingMachine;
use VendingMachine\Domain\VendingMachineId;

/**
 * Assembles the whole aggregate from its parts for the operations that need cross-entity
 * consistency (vend, service), and saves it back as a unit.
 */
interface VendingMachineRepository
{
    public function get(VendingMachineId $id): VendingMachine;

    public function save(VendingMachine $machine): void;
}
