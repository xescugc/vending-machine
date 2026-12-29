<?php

declare(strict_types=1);

namespace VendingMachine\Infrastructure\Persistence\Sqlite;

use PDO;
use PDOException;
use PDOStatement;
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

/**
 * A SQLite-backed implementation of the same granular ports and the Unit of Work. State is
 * normalised across tables (items, bank_coins, escrow_coins), so nothing survives as a blob
 * and each part can be read on its own — exactly what the granular repositories promise.
 *
 * Driver failures are caught here and re-thrown as PersistenceException, the single failure
 * type the application layer turns into a failed result.
 */
final class SqliteStore implements ItemInventoryRepository, CoinBankRepository, EscrowRepository, UnitOfWork
{
    public function __construct(private readonly PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function migrate(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS machines (id TEXT PRIMARY KEY);
             CREATE TABLE IF NOT EXISTS items (
                 machine_id  TEXT NOT NULL,
                 selector    TEXT NOT NULL,
                 product_id  TEXT NOT NULL,
                 name        TEXT NOT NULL,
                 price_cents INTEGER NOT NULL,
                 count       INTEGER NOT NULL,
                 PRIMARY KEY (machine_id, selector)
             );
             CREATE TABLE IF NOT EXISTS bank_coins (
                 machine_id TEXT NOT NULL,
                 coin_value INTEGER NOT NULL,
                 count      INTEGER NOT NULL,
                 PRIMARY KEY (machine_id, coin_value)
             );
             CREATE TABLE IF NOT EXISTS escrow_coins (
                 machine_id TEXT NOT NULL,
                 coin_value INTEGER NOT NULL,
                 count      INTEGER NOT NULL,
                 PRIMARY KEY (machine_id, coin_value)
             );'
        );
    }

    public function getItems(VendingMachineId $id): ItemInventory
    {
        try {
            $this->ensureKnown($id);

            $rows = $this->fetchAll(
                'SELECT product_id, name, selector, price_cents, count FROM items WHERE machine_id = ? ORDER BY selector',
                [$id->value()],
            );

            $items = [];
            foreach ($rows as $row) {
                $items[] = new Item(
                    new Product(
                        $this->toString($row['product_id']),
                        $this->toString($row['name']),
                        Selector::fromString($this->toString($row['selector'])),
                        Money::fromCents($this->toInt($row['price_cents'])),
                    ),
                    $this->toInt($row['count']),
                );
            }

            return new ItemInventory(...$items);
        } catch (PDOException $e) {
            throw $this->wrap($e);
        }
    }

    public function saveItems(VendingMachineId $id, ItemInventory $items): void
    {
        $this->atomically(function () use ($id, $items): void {
            $this->register($id);
            $this->prepared('DELETE FROM items WHERE machine_id = ?')->execute([$id->value()]);

            $insert = $this->prepared(
                'INSERT INTO items (machine_id, selector, product_id, name, price_cents, count) VALUES (?, ?, ?, ?, ?, ?)',
            );
            foreach ($items->items() as $item) {
                $product = $item->product();
                $insert->execute([
                    $id->value(),
                    $product->selector()->value(),
                    $product->id(),
                    $product->name(),
                    $product->price()->cents(),
                    $item->count(),
                ]);
            }
        });
    }

    public function getBank(VendingMachineId $id): CoinBundle
    {
        try {
            $this->ensureKnown($id);

            return CoinBundle::fromCounts($this->readCoinCounts('bank_coins', $id));
        } catch (PDOException $e) {
            throw $this->wrap($e);
        }
    }

    public function saveBank(VendingMachineId $id, CoinBundle $bank): void
    {
        $this->atomically(function () use ($id, $bank): void {
            $this->writeCoinCounts('bank_coins', $id, $bank->counts());
        });
    }

    public function getEscrow(VendingMachineId $id): Escrow
    {
        try {
            $this->ensureKnown($id);

            return Escrow::fromBundle(CoinBundle::fromCounts($this->readCoinCounts('escrow_coins', $id)));
        } catch (PDOException $e) {
            throw $this->wrap($e);
        }
    }

    public function saveEscrow(VendingMachineId $id, Escrow $escrow): void
    {
        $this->atomically(function () use ($id, $escrow): void {
            $this->writeCoinCounts('escrow_coins', $id, $escrow->coins()->counts());
        });
    }

    public function transactional(callable $work): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $work();
            $this->pdo->commit();

            return $result;
        } catch (PDOException $e) {
            $this->rollBackQuietly();

            throw $this->wrap($e);
        } catch (\Throwable $e) {
            $this->rollBackQuietly();

            throw $e;
        }
    }

    /**
     * @return array<int, int> coin value in cents => count
     */
    private function readCoinCounts(string $table, VendingMachineId $id): array
    {
        $rows = $this->fetchAll(
            sprintf('SELECT coin_value, count FROM %s WHERE machine_id = ?', $table),
            [$id->value()],
        );

        $counts = [];
        foreach ($rows as $row) {
            $counts[$this->toInt($row['coin_value'])] = $this->toInt($row['count']);
        }

        return $counts;
    }

    /**
     * @param array<int, int> $counts coin value in cents => count
     */
    private function writeCoinCounts(string $table, VendingMachineId $id, array $counts): void
    {
        $this->register($id);
        $this->prepared(sprintf('DELETE FROM %s WHERE machine_id = ?', $table))->execute([$id->value()]);

        $insert = $this->prepared(
            sprintf('INSERT INTO %s (machine_id, coin_value, count) VALUES (?, ?, ?)', $table),
        );
        foreach ($counts as $value => $count) {
            $insert->execute([$id->value(), $value, $count]);
        }
    }

    private function ensureKnown(VendingMachineId $id): void
    {
        $stmt = $this->prepared('SELECT 1 FROM machines WHERE id = ?');
        $stmt->execute([$id->value()]);
        if ($stmt->fetchColumn() === false) {
            throw new PersistenceException(sprintf('Unknown machine "%s".', $id->value()));
        }
    }

    private function register(VendingMachineId $id): void
    {
        $this->prepared('INSERT OR IGNORE INTO machines (id) VALUES (?)')->execute([$id->value()]);
    }

    /**
     * @param list<string> $params
     *
     * @return list<array<string, mixed>>
     */
    private function fetchAll(string $sql, array $params): array
    {
        $stmt = $this->prepared($sql);
        $stmt->execute($params);

        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $rows;
    }

    private function prepared(string $sql): PDOStatement
    {
        $stmt = $this->pdo->prepare($sql);
        if ($stmt === false) {
            throw new PersistenceException(sprintf('Failed to prepare statement: %s', $sql));
        }

        return $stmt;
    }

    private function atomically(callable $work): void
    {
        if ($this->pdo->inTransaction()) {
            $work();

            return;
        }

        $this->pdo->beginTransaction();
        try {
            $work();
            $this->pdo->commit();
        } catch (PDOException $e) {
            $this->rollBackQuietly();

            throw $this->wrap($e);
        } catch (\Throwable $e) {
            $this->rollBackQuietly();

            throw $e;
        }
    }

    private function rollBackQuietly(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    private function wrap(PDOException $e): PersistenceException
    {
        return new PersistenceException($e->getMessage(), 0, $e);
    }

    private function toString(mixed $value): string
    {
        if (!is_scalar($value)) {
            throw new PersistenceException('Expected a scalar column value.');
        }

        return (string) $value;
    }

    private function toInt(mixed $value): int
    {
        if (!is_numeric($value)) {
            throw new PersistenceException('Expected a numeric column value.');
        }

        return (int) $value;
    }
}
