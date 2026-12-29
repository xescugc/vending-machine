<?php

declare(strict_types=1);

namespace VendingMachine\Application;

use VendingMachine\Domain\ItemInventory;
use VendingMachine\Domain\Money;
use VendingMachine\Domain\Persistence\EscrowRepository;
use VendingMachine\Domain\Persistence\ItemInventoryRepository;
use VendingMachine\Domain\VendingMachineId;

/**
 * Read-side queries for the transport (status line, help catalogue). Reads go straight to
 * the granular repositories; there is no need to assemble the aggregate just to look.
 */
final readonly class DescribeMachine
{
    public function __construct(
        private ItemInventoryRepository $items,
        private EscrowRepository $escrow,
    ) {
    }

    public function insertedAmount(VendingMachineId $id): Money
    {
        return $this->escrow->getEscrow($id)->total();
    }

    public function catalogue(VendingMachineId $id): ItemInventory
    {
        return $this->items->getItems($id);
    }
}
