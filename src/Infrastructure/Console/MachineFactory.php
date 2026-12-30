<?php

declare(strict_types=1);

namespace VendingMachine\Infrastructure\Console;

use PDO;
use RuntimeException;
use VendingMachine\Application\DescribeMachine;
use VendingMachine\Application\InsertCoin;
use VendingMachine\Application\ReturnCoins;
use VendingMachine\Application\SelectProduct;
use VendingMachine\Application\ServiceMachine;
use VendingMachine\Domain\Change\BoundedChangeStrategy;
use VendingMachine\Domain\CoinBundle;
use VendingMachine\Domain\Escrow;
use VendingMachine\Domain\Item;
use VendingMachine\Domain\ItemInventory;
use VendingMachine\Domain\Money;
use VendingMachine\Domain\Persistence\CoinBankRepository;
use VendingMachine\Domain\Persistence\EscrowRepository;
use VendingMachine\Domain\Persistence\ItemInventoryRepository;
use VendingMachine\Domain\Persistence\PersistenceException;
use VendingMachine\Domain\Persistence\UnitOfWork;
use VendingMachine\Domain\Product;
use VendingMachine\Domain\Selector;
use VendingMachine\Domain\VendingMachineId;
use VendingMachine\Infrastructure\Persistence\AssemblingVendingMachineRepository;
use VendingMachine\Infrastructure\Persistence\InMemory\InMemoryStore;
use VendingMachine\Infrastructure\Persistence\Sqlite\SqliteStore;

/**
 * Composition root for the console entry point: picks a store (in-memory by default, SQLite
 * when a path is given), seeds the default catalogue the first time, and wires the use cases
 * into a ready LineProcessor.
 */
final class MachineFactory
{
    private const string MACHINE_ID = 'default';

    public static function create(?string $databasePath = null, bool $interactive = false): LineProcessor
    {
        $id = VendingMachineId::fromString(self::MACHINE_ID);
        $store = self::store($databasePath);

        self::seedIfEmpty($store, $id);

        $changeStrategy = new BoundedChangeStrategy();
        $machines = new AssemblingVendingMachineRepository($store, $store, $store, $changeStrategy);

        return new LineProcessor(
            $id,
            new InsertCoin($store),
            new ReturnCoins($store),
            new SelectProduct($machines, $store),
            new ServiceMachine($machines, $store),
            new DescribeMachine($store, $store, $store),
            new OutputRenderer($changeStrategy->dispensableDenominations()),
            $interactive,
        );
    }

    private static function store(?string $databasePath): ItemInventoryRepository&CoinBankRepository&EscrowRepository&UnitOfWork
    {
        if ($databasePath === null) {
            return new InMemoryStore();
        }

        // SQLite will not create the file inside a missing directory, so ensure the parent
        // exists first; this lets --db point anywhere without a separate mkdir step.
        $directory = dirname($databasePath);
        if (!is_dir($directory) && !mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new RuntimeException(sprintf('Could not create database directory "%s".', $directory));
        }

        $store = new SqliteStore(new PDO('sqlite:' . $databasePath));
        $store->migrate();

        return $store;
    }

    private static function seedIfEmpty(
        ItemInventoryRepository&CoinBankRepository&EscrowRepository&UnitOfWork $store,
        VendingMachineId $id,
    ): void {
        try {
            $store->getItems($id);

            return; // Already seeded (e.g. a persisted SQLite file): keep its state.
        } catch (PersistenceException) {
            // Not seeded yet: fall through and seed the defaults.
        }

        $store->saveItems($id, new ItemInventory(
            new Item(new Product('water', 'Water', Selector::fromString('WATER'), Money::fromCents(65)), 5),
            new Item(new Product('juice', 'Juice', Selector::fromString('JUICE'), Money::fromCents(100)), 5),
            new Item(new Product('soda', 'Soda', Selector::fromString('SODA'), Money::fromCents(150)), 5),
        ));
        $store->saveBank($id, CoinBundle::fromCounts([5 => 20, 10 => 20, 25 => 20, 100 => 10]));
        $store->saveEscrow($id, Escrow::empty());
    }
}
