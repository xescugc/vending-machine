<?php

declare(strict_types=1);

namespace VendingMachine\Domain\Output;

enum RefusalReason
{
    case OutOfStock;
    case InsufficientFunds;
    case ExactChangeUnavailable;
    case UnknownSelector;
}
