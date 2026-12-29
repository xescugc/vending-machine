<?php

declare(strict_types=1);

namespace VendingMachine\Application;

use VendingMachine\Domain\Escrow;
use VendingMachine\Domain\Output\CoinReturned;
use VendingMachine\Domain\Persistence\EscrowRepository;
use VendingMachine\Domain\Persistence\PersistenceException;
use VendingMachine\Domain\VendingMachineId;

/**
 * Gives back every coin currently held in escrow and empties it. Like InsertCoin, this is a
 * single-entity operation served by the granular escrow repository.
 */
final readonly class ReturnCoins
{
    public function __construct(private EscrowRepository $escrow)
    {
    }

    public function returnAll(VendingMachineId $id): ActionResult
    {
        try {
            $escrow = $this->escrow->getEscrow($id);

            $outputs = [];
            foreach ($escrow->heldCoins() as $coin) {
                $outputs[] = new CoinReturned($coin);
            }

            $this->escrow->saveEscrow($id, Escrow::empty());

            return ActionResult::ok($outputs);
        } catch (PersistenceException $e) {
            return ActionResult::failed($e->getMessage());
        }
    }
}
