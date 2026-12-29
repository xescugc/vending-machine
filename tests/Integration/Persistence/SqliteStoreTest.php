<?php

declare(strict_types=1);

namespace VendingMachine\Tests\Integration\Persistence;

use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\Test;
use VendingMachine\Domain\CoinBundle;
use VendingMachine\Domain\Escrow;
use VendingMachine\Domain\Persistence\CoinBankRepository;
use VendingMachine\Domain\Persistence\EscrowRepository;
use VendingMachine\Domain\Persistence\ItemInventoryRepository;
use VendingMachine\Domain\Persistence\PersistenceException;
use VendingMachine\Domain\Persistence\UnitOfWork;
use VendingMachine\Domain\Selector;
use VendingMachine\Domain\VendingMachineId;
use VendingMachine\Infrastructure\Persistence\Sqlite\SqliteStore;

final class SqliteStoreTest extends PersistenceContractTestCase
{
    protected function createStore(): ItemInventoryRepository&CoinBankRepository&EscrowRepository&UnitOfWork
    {
        $store = new SqliteStore(new PDO('sqlite::memory:'));
        $store->migrate();

        return $store;
    }

    #[Test]
    public function state_survives_a_new_store_over_the_same_file(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'vm-sqlite-');
        self::assertIsString($file);

        try {
            $id = VendingMachineId::fromString('vm-persisted');

            $first = new SqliteStore(new PDO('sqlite:' . $file));
            $first->migrate();
            $first->saveBank($id, CoinBundle::fromCounts([100 => 7]));

            // A brand-new store over the same file simulates a process restart.
            $second = new SqliteStore(new PDO('sqlite:' . $file));
            self::assertTrue($second->getBank($id)->equals(CoinBundle::fromCounts([100 => 7])));
        } finally {
            unlink($file);
        }
    }

    #[Test]
    public function a_driver_failure_is_wrapped_as_a_persistence_exception(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $store = new SqliteStore($pdo);
        $store->migrate();
        $id = VendingMachineId::fromString('vm');
        $store->saveBank($id, CoinBundle::fromCounts([25 => 1]));

        // Pull a table out from under the store to force a genuine driver error.
        $pdo->exec('DROP TABLE bank_coins');

        try {
            $store->getBank($id);
            self::fail('Expected a PersistenceException.');
        } catch (PersistenceException $e) {
            self::assertInstanceOf(PDOException::class, $e->getPrevious());
        }
    }

    #[Test]
    public function reading_an_unknown_machine_raises_a_persistence_error(): void
    {
        $store = $this->createStore();

        $this->expectException(PersistenceException::class);
        $store->getEscrow(VendingMachineId::fromString('nope'));
    }

    #[Test]
    public function an_escrow_round_trips_through_the_normalised_tables(): void
    {
        $store = $this->createStore();
        $id = VendingMachineId::fromString('vm-1');
        $store->saveItems($id, new \VendingMachine\Domain\ItemInventory());
        $store->saveEscrow($id, Escrow::fromBundle(CoinBundle::fromCounts([25 => 2, 5 => 1])));

        self::assertTrue($store->getEscrow($id)->coins()->equals(CoinBundle::fromCounts([25 => 2, 5 => 1])));
        self::assertNull($store->getItems($id)->bySelector(Selector::fromString('WATER')));
    }
}
