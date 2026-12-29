<?php

declare(strict_types=1);

namespace VendingMachine\Application;

use VendingMachine\Domain\Coin;
use VendingMachine\Domain\Persistence\EscrowRepository;
use VendingMachine\Domain\Persistence\PersistenceException;
use VendingMachine\Domain\VendingMachineId;

/**
 * Accepts a coin into the machine's escrow. A single-entity operation: it touches only the
 * escrow, so it uses the granular repository directly without assembling the aggregate.
 */
final readonly class InsertCoin
{
    public function __construct(private EscrowRepository $escrow)
    {
    }

    public function insert(VendingMachineId $id, Coin $coin): ActionResult
    {
        try {
            $this->escrow->saveEscrow($id, $this->escrow->getEscrow($id)->insert($coin));

            return ActionResult::ok([]);
        } catch (PersistenceException $e) {
            return ActionResult::failed($e->getMessage());
        }
    }
}
