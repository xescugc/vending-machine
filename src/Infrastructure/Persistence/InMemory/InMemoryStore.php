<?php

declare(strict_types=1);

namespace VendingMachine\Infrastructure\Persistence\InMemory;

use VendingMachine\Domain\CoinBundle;
use VendingMachine\Domain\Escrow;
use VendingMachine\Domain\ItemInventory;
use VendingMachine\Domain\Persistence\CoinBankRepository;
use VendingMachine\Domain\Persistence\EscrowRepository;
use VendingMachine\Domain\Persistence\ItemInventoryRepository;
use VendingMachine\Domain\Persistence\PersistenceException;
use VendingMachine\Domain\Persistence\UnitOfWork;
use VendingMachine\Domain\VendingMachineId;

/**
 * An in-memory store backing all three granular repositories and the Unit of Work.
 *
 * The stored objects are immutable, so a transaction snapshot is a shallow copy of the
 * three maps; rolling back restores them.
 */
final class InMemoryStore implements ItemInventoryRepository, CoinBankRepository, EscrowRepository, UnitOfWork
{
    /** @var array<string, ItemInventory> */
    private array $items = [];

    /** @var array<string, CoinBundle> */
    private array $banks = [];

    /** @var array<string, Escrow> */
    private array $escrows = [];

    public function getItems(VendingMachineId $id): ItemInventory
    {
        return $this->items[$id->value()] ?? throw $this->missing('items', $id);
    }

    public function saveItems(VendingMachineId $id, ItemInventory $items): void
    {
        $this->items[$id->value()] = $items;
    }

    public function getBank(VendingMachineId $id): CoinBundle
    {
        return $this->banks[$id->value()] ?? throw $this->missing('bank', $id);
    }

    public function saveBank(VendingMachineId $id, CoinBundle $bank): void
    {
        $this->banks[$id->value()] = $bank;
    }

    public function getEscrow(VendingMachineId $id): Escrow
    {
        return $this->escrows[$id->value()] ?? throw $this->missing('escrow', $id);
    }

    public function saveEscrow(VendingMachineId $id, Escrow $escrow): void
    {
        $this->escrows[$id->value()] = $escrow;
    }

    public function transactional(callable $work): mixed
    {
        $items = $this->items;
        $banks = $this->banks;
        $escrows = $this->escrows;

        try {
            return $work();
        } catch (\Throwable $e) {
            $this->items = $items;
            $this->banks = $banks;
            $this->escrows = $escrows;

            throw $e;
        }
    }

    private function missing(string $part, VendingMachineId $id): PersistenceException
    {
        return new PersistenceException(sprintf('No %s stored for machine "%s".', $part, $id->value()));
    }
}
