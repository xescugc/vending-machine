<?php

declare(strict_types=1);

namespace VendingMachine\Tests\Integration\Persistence;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use VendingMachine\Domain\Change\BoundedChangeStrategy;
use VendingMachine\Domain\CoinBundle;
use VendingMachine\Domain\Escrow;
use VendingMachine\Domain\Item;
use VendingMachine\Domain\ItemInventory;
use VendingMachine\Domain\Money;
use VendingMachine\Domain\Persistence\CoinBankRepository;
use VendingMachine\Domain\Persistence\EscrowRepository;
use VendingMachine\Domain\Persistence\ItemInventoryRepository;
use VendingMachine\Domain\Persistence\UnitOfWork;
use VendingMachine\Domain\Product;
use VendingMachine\Domain\Selector;
use VendingMachine\Domain\VendingMachineId;
use VendingMachine\Infrastructure\Persistence\AssemblingVendingMachineRepository;

/**
 * One behavioural contract every persistence adapter must satisfy. Each concrete store
 * subclasses this and supplies a freshly seeded store, so the in-memory and SQLite adapters
 * are held to exactly the same promises — proving they are interchangeable behind the ports.
 */
abstract class PersistenceContractTestCase extends TestCase
{
    private VendingMachineId $id;
    private ItemInventoryRepository&CoinBankRepository&EscrowRepository&UnitOfWork $store;

    /**
     * @return ItemInventoryRepository&CoinBankRepository&EscrowRepository&UnitOfWork
     */
    abstract protected function createStore(): ItemInventoryRepository&CoinBankRepository&EscrowRepository&UnitOfWork;

    protected function setUp(): void
    {
        $this->id = VendingMachineId::fromString('vm-1');
        $this->store = $this->createStore();
        $this->store->saveItems($this->id, new ItemInventory(
            new Item(new Product('water', 'Water', Selector::fromString('WATER'), Money::fromCents(65)), 3),
        ));
        $this->store->saveBank($this->id, CoinBundle::fromCounts([25 => 4, 10 => 4]));
        $this->store->saveEscrow($this->id, Escrow::empty());
    }

    private function repository(): AssemblingVendingMachineRepository
    {
        return new AssemblingVendingMachineRepository(
            $this->store,
            $this->store,
            $this->store,
            new BoundedChangeStrategy(),
        );
    }

    #[Test]
    public function the_granular_repositories_round_trip_each_part(): void
    {
        self::assertTrue($this->store->getBank($this->id)->equals(CoinBundle::fromCounts([25 => 4, 10 => 4])));
        self::assertSame(3, $this->store->getItems($this->id)->bySelector(Selector::fromString('WATER'))?->count());
        self::assertTrue($this->store->getEscrow($this->id)->isEmpty());
    }

    #[Test]
    public function the_assembler_builds_the_aggregate_and_saves_it_back(): void
    {
        $repository = $this->repository();

        $machine = $repository->get($this->id);
        $machine->service([25 => 1], ['WATER' => 9]);
        $repository->save($machine);

        $reloaded = $repository->get($this->id);
        self::assertSame(9, $reloaded->items()->bySelector(Selector::fromString('WATER'))?->count());
        // Sparse service: quarters set to 1, the dimes (not named) are left unchanged.
        self::assertTrue($reloaded->bank()->equals(CoinBundle::fromCounts([25 => 1, 10 => 4])));
    }

    #[Test]
    public function the_unit_of_work_commits_on_success(): void
    {
        $this->store->transactional(function (): void {
            $this->store->saveBank($this->id, CoinBundle::fromCounts([100 => 2]));
        });

        self::assertTrue($this->store->getBank($this->id)->equals(CoinBundle::fromCounts([100 => 2])));
    }

    #[Test]
    public function the_unit_of_work_rolls_back_when_the_work_throws(): void
    {
        try {
            $this->store->transactional(function (): void {
                $this->store->saveBank($this->id, CoinBundle::fromCounts([100 => 99]));
                throw new RuntimeException('boom');
            });
        } catch (RuntimeException) {
            // The transaction is expected to propagate the failure after rolling back.
        }

        // The write inside the transaction must have been rolled back.
        self::assertTrue($this->store->getBank($this->id)->equals(CoinBundle::fromCounts([25 => 4, 10 => 4])));
    }
}
