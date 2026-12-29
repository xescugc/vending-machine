<?php

declare(strict_types=1);

namespace VendingMachine\Domain;

use InvalidArgumentException;

/**
 * An immutable multiset of coins (coin -> count).
 *
 * Used for the machine's change bank, the customer's escrow, and a computed set of change.
 * Mutating operations return a new bundle; the receiver is never changed.
 */
final readonly class CoinBundle
{
    /**
     * @param array<int, int> $counts coin value in cents => count, strictly positive
     */
    private function __construct(private array $counts)
    {
    }

    public static function empty(): self
    {
        return new self([]);
    }

    /**
     * @param array<int, int> $counts coin value in cents => count
     */
    public static function fromCounts(array $counts): self
    {
        $normalised = [];

        foreach ($counts as $value => $count) {
            if (Coin::tryFrom($value) === null) {
                throw new InvalidArgumentException(sprintf('%d is not an accepted coin.', $value));
            }
            if ($count < 0) {
                throw new InvalidArgumentException(sprintf('Coin count cannot be negative, got %d.', $count));
            }
            if ($count > 0) {
                $normalised[$value] = $count;
            }
        }

        return new self($normalised);
    }

    public function add(Coin $coin, int $quantity = 1): self
    {
        if ($quantity < 1) {
            throw new InvalidArgumentException(sprintf('Quantity to add must be positive, got %d.', $quantity));
        }

        $counts = $this->counts;
        $counts[$coin->value] = ($counts[$coin->value] ?? 0) + $quantity;

        return new self($counts);
    }

    public function remove(Coin $coin, int $quantity = 1): self
    {
        if ($quantity < 1) {
            throw new InvalidArgumentException(sprintf('Quantity to remove must be positive, got %d.', $quantity));
        }

        $held = $this->counts[$coin->value] ?? 0;
        if ($quantity > $held) {
            throw new InvalidArgumentException(
                sprintf('Cannot remove %d of coin %s, only %d held.', $quantity, $coin->money()->format(), $held),
            );
        }

        $counts = $this->counts;
        $remaining = $held - $quantity;
        if ($remaining === 0) {
            unset($counts[$coin->value]);
        } else {
            $counts[$coin->value] = $remaining;
        }

        return new self($counts);
    }

    /**
     * Returns a bundle with the count for one denomination set to an absolute value
     * (0 removes it); all other denominations are left unchanged.
     */
    public function withCount(Coin $coin, int $count): self
    {
        if ($count < 0) {
            throw new InvalidArgumentException(sprintf('Coin count cannot be negative, got %d.', $count));
        }

        $counts = $this->counts;
        if ($count === 0) {
            unset($counts[$coin->value]);
        } else {
            $counts[$coin->value] = $count;
        }

        return new self($counts);
    }

    public function addBundle(self $other): self
    {
        $bundle = $this;
        foreach ($other->counts as $value => $count) {
            $bundle = $bundle->add(Coin::from($value), $count);
        }

        return $bundle;
    }

    public function withoutBundle(self $other): self
    {
        $bundle = $this;
        foreach ($other->counts as $value => $count) {
            $bundle = $bundle->remove(Coin::from($value), $count);
        }

        return $bundle;
    }

    public function count(Coin $coin): int
    {
        return $this->counts[$coin->value] ?? 0;
    }

    public function isEmpty(): bool
    {
        return $this->counts === [];
    }

    public function total(): Money
    {
        $cents = 0;
        foreach ($this->counts as $value => $count) {
            $cents += $value * $count;
        }

        return Money::fromCents($cents);
    }

    /**
     * @return array<int, int> coin value in cents => count, largest denomination first
     */
    public function counts(): array
    {
        $counts = $this->counts;
        krsort($counts);

        return $counts;
    }

    /**
     * @return list<Coin> the coins expanded into a flat list, largest denomination first
     */
    public function toCoins(): array
    {
        $coins = [];
        foreach ($this->counts() as $value => $count) {
            for ($i = 0; $i < $count; ++$i) {
                $coins[] = Coin::from($value);
            }
        }

        return $coins;
    }

    public function equals(self $other): bool
    {
        return $this->counts() === $other->counts();
    }
}
