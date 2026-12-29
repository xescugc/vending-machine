<?php

declare(strict_types=1);

namespace VendingMachine\Domain\Persistence;

use RuntimeException;

/**
 * A genuine infrastructure failure (storage unavailable, state missing). Caught at the
 * application boundary and turned into a failed result; it never reaches the transport.
 */
final class PersistenceException extends RuntimeException
{
}
