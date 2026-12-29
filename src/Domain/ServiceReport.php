<?php

declare(strict_types=1);

namespace VendingMachine\Domain;

/**
 * The outcome of a service (restock) command: either accepted and applied, or rejected with
 * the reason and the offending token. It carries a structured reason plus the offender so a
 * caller can report a clear error without the domain formatting transport messages.
 */
final readonly class ServiceReport
{
    private function __construct(
        public bool $accepted,
        public ?ServiceProblem $problem,
        public string $offender,
    ) {
    }

    public static function accepted(): self
    {
        return new self(true, null, '');
    }

    public static function rejected(ServiceProblem $problem, string $offender): self
    {
        return new self(false, $problem, $offender);
    }
}
