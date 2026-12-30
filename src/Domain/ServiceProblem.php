<?php

declare(strict_types=1);

namespace VendingMachine\Domain;

/**
 * Why the aggregate refused an operator service command. The reason is structured (not a
 * message) so the transport decides the wording; the domain only decides validity.
 */
enum ServiceProblem
{
    case UnknownProduct;
    case UnacceptedCoin;
    case NegativeCount;
    case MachineNotIdle;
}
