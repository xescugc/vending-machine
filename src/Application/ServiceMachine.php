<?php

declare(strict_types=1);

namespace VendingMachine\Application;

use VendingMachine\Domain\Coin;
use VendingMachine\Domain\Persistence\PersistenceException;
use VendingMachine\Domain\Persistence\UnitOfWork;
use VendingMachine\Domain\Persistence\VendingMachineRepository;
use VendingMachine\Domain\Selector;
use VendingMachine\Domain\VendingMachineId;

/**
 * Operator restock: sets absolute coin and item counts. The whole command is validated
 * against the loaded machine before anything is applied, and runs inside a Unit of Work, so
 * an unknown product or coin rejects the command atomically with nothing changed.
 */
final readonly class ServiceMachine
{
    public function __construct(
        private VendingMachineRepository $machines,
        private UnitOfWork $unitOfWork,
    ) {
    }

    /**
     * @param array<int, int>    $coinCounts coin value in cents => absolute count
     * @param array<string, int> $itemCounts selector value => absolute count
     */
    public function service(VendingMachineId $id, array $coinCounts, array $itemCounts): ActionResult
    {
        try {
            return $this->unitOfWork->transactional(function () use ($id, $coinCounts, $itemCounts): ActionResult {
                $machine = $this->machines->get($id);

                foreach ($coinCounts as $value => $count) {
                    if (Coin::tryFrom($value) === null) {
                        return ActionResult::failed(sprintf('%d is not an accepted coin.', $value));
                    }
                    if ($count < 0) {
                        return ActionResult::failed(sprintf('Coin count for %d cannot be negative.', $value));
                    }
                }

                foreach ($itemCounts as $selectorValue => $count) {
                    if (!$machine->items()->has(Selector::fromString($selectorValue))) {
                        return ActionResult::failed(sprintf('Unknown product "%s".', $selectorValue));
                    }
                    if ($count < 0) {
                        return ActionResult::failed(sprintf('Item count for "%s" cannot be negative.', $selectorValue));
                    }
                }

                $machine->service($coinCounts, $itemCounts);
                $this->machines->save($machine);

                return ActionResult::ok([]);
            });
        } catch (PersistenceException $e) {
            return ActionResult::failed($e->getMessage());
        }
    }
}
