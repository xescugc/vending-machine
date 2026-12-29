<?php

declare(strict_types=1);

namespace VendingMachine\Infrastructure\Persistence;

use VendingMachine\Domain\Change\ChangeStrategy;
use VendingMachine\Domain\Persistence\CoinBankRepository;
use VendingMachine\Domain\Persistence\EscrowRepository;
use VendingMachine\Domain\Persistence\ItemInventoryRepository;
use VendingMachine\Domain\Persistence\VendingMachineRepository;
use VendingMachine\Domain\VendingMachine;
use VendingMachine\Domain\VendingMachineId;

/**
 * Store-agnostic assembler: reconstitutes the aggregate from the granular repositories
 * (injecting the change strategy) and writes its parts back. Works over any adapter, so
 * the same class serves both the in-memory and SQLite stores.
 */
final readonly class AssemblingVendingMachineRepository implements VendingMachineRepository
{
    public function __construct(
        private ItemInventoryRepository $items,
        private CoinBankRepository $bank,
        private EscrowRepository $escrow,
        private ChangeStrategy $changeStrategy,
    ) {
    }

    public function get(VendingMachineId $id): VendingMachine
    {
        return new VendingMachine(
            $id,
            $this->items->getItems($id),
            $this->bank->getBank($id),
            $this->escrow->getEscrow($id),
            $this->changeStrategy,
        );
    }

    public function save(VendingMachine $machine): void
    {
        $this->items->saveItems($machine->id(), $machine->items());
        $this->bank->saveBank($machine->id(), $machine->bank());
        $this->escrow->saveEscrow($machine->id(), $machine->escrow());
    }
}
