<?php

declare(strict_types=1);

namespace VendingMachine\Application;

use VendingMachine\Domain\Output\Dispensed;
use VendingMachine\Domain\Persistence\PersistenceException;
use VendingMachine\Domain\Persistence\UnitOfWork;
use VendingMachine\Domain\Persistence\VendingMachineRepository;
use VendingMachine\Domain\Selector;
use VendingMachine\Domain\VendingMachineId;

/**
 * Attempts to vend a product. This spans items, bank and escrow at once, so it loads the
 * whole aggregate and runs inside a Unit of Work: the dispense, the bank update and the
 * emptied escrow all commit together, or none do.
 */
final readonly class SelectProduct
{
    public function __construct(
        private VendingMachineRepository $machines,
        private UnitOfWork $unitOfWork,
    ) {
    }

    public function select(VendingMachineId $id, Selector $selector): ActionResult
    {
        try {
            $outputs = $this->unitOfWork->transactional(function () use ($id, $selector): array {
                $machine = $this->machines->get($id);
                $outputs = $machine->selectProduct($selector);

                // A refusal never mutates the aggregate, so there is nothing to persist —
                // only a successful vend writes back.
                if ($outputs !== [] && $outputs[0] instanceof Dispensed) {
                    $this->machines->save($machine);
                }

                return $outputs;
            });

            return ActionResult::ok($outputs);
        } catch (PersistenceException $e) {
            return ActionResult::failed($e->getMessage());
        }
    }
}
