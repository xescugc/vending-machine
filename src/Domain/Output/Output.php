<?php

declare(strict_types=1);

namespace VendingMachine\Domain\Output;

/**
 * Something the machine does in response to an action: an item dispensed, a coin returned,
 * or an action refused. Business outcomes are modelled as output values, never exceptions.
 */
interface Output
{
}
