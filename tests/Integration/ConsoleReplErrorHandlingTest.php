<?php

declare(strict_types=1);

namespace VendingMachine\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;
use VendingMachine\Application\DescribeMachine;
use VendingMachine\Application\InsertCoin;
use VendingMachine\Application\ReturnCoins;
use VendingMachine\Application\SelectProduct;
use VendingMachine\Application\ServiceMachine;
use VendingMachine\Domain\Change\BoundedChangeStrategy;
use VendingMachine\Domain\CoinBundle;
use VendingMachine\Domain\Escrow;
use VendingMachine\Domain\ItemInventory;
use VendingMachine\Domain\Persistence\CoinBankRepository;
use VendingMachine\Domain\Persistence\EscrowRepository;
use VendingMachine\Domain\Persistence\ItemInventoryRepository;
use VendingMachine\Domain\Persistence\PersistenceException;
use VendingMachine\Domain\VendingMachineId;
use VendingMachine\Infrastructure\Console\LineProcessor;
use VendingMachine\Infrastructure\Console\OutputRenderer;
use VendingMachine\Infrastructure\Persistence\AssemblingVendingMachineRepository;
use VendingMachine\Infrastructure\Persistence\InMemory\InMemoryStore;

/**
 * Proves the transport's error boundary: a read failure becomes an error line (never an
 * escaping exception), and an unexpected throw is contained so the REPL survives.
 */
final class ConsoleReplErrorHandlingTest extends TestCase
{
    private function processorReadingFrom(Throwable $readFailure): LineProcessor
    {
        // A read side that always fails, injected only into the query path (STATUS).
        $failingReads = new class ($readFailure) implements ItemInventoryRepository, EscrowRepository, CoinBankRepository {
            public function __construct(private readonly Throwable $error)
            {
            }

            public function getItems(VendingMachineId $id): ItemInventory
            {
                throw $this->error;
            }

            public function saveItems(VendingMachineId $id, ItemInventory $items): void
            {
            }

            public function getEscrow(VendingMachineId $id): Escrow
            {
                throw $this->error;
            }

            public function saveEscrow(VendingMachineId $id, Escrow $escrow): void
            {
            }

            public function getBank(VendingMachineId $id): CoinBundle
            {
                throw $this->error;
            }

            public function saveBank(VendingMachineId $id, CoinBundle $bank): void
            {
            }
        };

        $store = new InMemoryStore(); // backs the (unexercised) action use cases
        $machines = new AssemblingVendingMachineRepository($store, $store, $store, new BoundedChangeStrategy());

        return new LineProcessor(
            VendingMachineId::fromString('vm'),
            new InsertCoin($store),
            new ReturnCoins($store),
            new SelectProduct($machines, $store),
            new ServiceMachine($machines, $store),
            new DescribeMachine($failingReads, $failingReads, $failingReads),
            new OutputRenderer(),
        );
    }

    #[Test]
    public function an_infrastructure_failure_becomes_an_error_line(): void
    {
        $processor = $this->processorReadingFrom(new PersistenceException('store offline'));

        $result = $processor->process('status');

        self::assertSame(['Error: store offline'], $result->output());
        self::assertFalse($result->shouldQuit());
    }

    #[Test]
    public function an_unexpected_throw_is_contained_so_the_repl_survives(): void
    {
        $processor = $this->processorReadingFrom(new RuntimeException('kaboom'));

        $result = $processor->process('status');

        self::assertSame(['Unexpected error: kaboom'], $result->output());
        self::assertFalse($result->shouldQuit());
    }
}
