<?php

declare(strict_types=1);

namespace VendingMachine\Tests\Integration\Persistence;

use VendingMachine\Domain\Persistence\CoinBankRepository;
use VendingMachine\Domain\Persistence\EscrowRepository;
use VendingMachine\Domain\Persistence\ItemInventoryRepository;
use VendingMachine\Domain\Persistence\UnitOfWork;
use VendingMachine\Infrastructure\Persistence\InMemory\InMemoryStore;

final class InMemoryStoreTest extends PersistenceContractTestCase
{
    protected function createStore(): ItemInventoryRepository&CoinBankRepository&EscrowRepository&UnitOfWork
    {
        return new InMemoryStore();
    }
}
