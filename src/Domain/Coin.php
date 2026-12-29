<?php

declare(strict_types=1);

namespace VendingMachine\Domain;

/**
 * The coins the machine physically accepts, backed by their value in cents.
 *
 * This is a closed set on purpose: the coin acceptor is fixed hardware.
 */
enum Coin: int
{
    case C5 = 5;
    case C10 = 10;
    case C25 = 25;
    case C100 = 100;

    public function money(): Money
    {
        return Money::fromCents($this->value);
    }

    /**
     * Parses a user-supplied string such as "0.05", "0.25", "1" or "1.00" into a coin,
     * returning null when it is not an accepted denomination. Parsing stays in integer
     * cents (no floats).
     */
    public static function fromString(string $raw): ?self
    {
        $raw = trim($raw);

        if (preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $raw, $matches) !== 1) {
            return null;
        }

        $fraction = isset($matches[2]) ? str_pad($matches[2], 2, '0') : '00';
        $cents = ((int) $matches[1] * 100) + (int) $fraction;

        return self::tryFrom($cents);
    }
}
