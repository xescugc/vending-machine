<?php

declare(strict_types=1);

namespace VendingMachine\Application;

use LogicException;
use VendingMachine\Domain\Persistence\PersistenceException;
use VendingMachine\Domain\Persistence\UnitOfWork;
use VendingMachine\Domain\Persistence\VendingMachineRepository;
use VendingMachine\Domain\ServiceProblem;
use VendingMachine\Domain\ServiceReport;
use VendingMachine\Domain\VendingMachineId;

/**
 * Operator restock: sets absolute coin and item counts. The validity rules live on the
 * aggregate, which returns a ServiceReport; this use case only orchestrates (load → call →
 * save inside a Unit of Work) and renders the report's structured reason into a message, so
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

                $report = $machine->service($coinCounts, $itemCounts);
                if (!$report->accepted) {
                    return ActionResult::failed($this->describe($report));
                }

                $this->machines->save($machine);

                return ActionResult::ok([]);
            });
        } catch (PersistenceException $e) {
            return ActionResult::failed($e->getMessage());
        }
    }

    private function describe(ServiceReport $report): string
    {
        $problem = $report->problem ?? throw new LogicException('A rejected report must carry a problem.');

        return match ($problem) {
            ServiceProblem::UnknownProduct => sprintf('Unknown product "%s".', $report->offender),
            ServiceProblem::UnacceptedCoin => sprintf('"%s" is not an accepted coin.', $report->offender),
            ServiceProblem::NegativeCount => sprintf('Count for "%s" cannot be negative.', $report->offender),
            ServiceProblem::MachineNotIdle => sprintf(
                'Machine is not idle: return the inserted %s before servicing.',
                $report->offender,
            ),
        };
    }
}
