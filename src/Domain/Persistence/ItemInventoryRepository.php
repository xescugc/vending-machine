<?php

declare(strict_types=1);

namespace VendingMachine\Domain\Persistence;

use VendingMachine\Domain\ItemInventory;
use VendingMachine\Domain\VendingMachineId;

interface ItemInventoryRepository
{
    public function getItems(VendingMachineId $id): ItemInventory;

    public function saveItems(VendingMachineId $id, ItemInventory $items): void;
}
