<?php

declare(strict_types=1);

namespace VendingMachine\Domain;

/**
 * The coins a customer has inserted for the current transaction, held separately from the
 * change bank until the purchase completes or the coins are returned.
 *
 * Escrow keeps the actual coins (not just a total) so they can be handed back verbatim.
 */
final readonly class Escrow
{
    private function __construct(private CoinBundle $coins)
    {
    }

    public static function empty(): self
    {
        return new self(CoinBundle::empty());
    }

    public static function fromBundle(CoinBundle $coins): self
    {
        return new self($coins);
    }

    public function insert(Coin $coin): self
    {
        return new self($this->coins->add($coin));
    }

    public function total(): Money
    {
        return $this->coins->total();
    }

    public function isEmpty(): bool
    {
        return $this->coins->isEmpty();
    }

    public function coins(): CoinBundle
    {
        return $this->coins;
    }

    /**
     * @return list<Coin> the exact coins held, largest denomination first
     */
    public function heldCoins(): array
    {
        return $this->coins->toCoins();
    }
}
