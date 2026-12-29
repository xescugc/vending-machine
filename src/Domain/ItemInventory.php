<?php

declare(strict_types=1);

namespace VendingMachine\Domain;

use InvalidArgumentException;

/**
 * The machine's items, addressed by selector. Immutable: changes return a new inventory.
 */
final readonly class ItemInventory
{
    /**
     * @var array<string, Item> selector value => item
     */
    private array $items;

    public function __construct(Item ...$items)
    {
        $bySelector = [];
        foreach ($items as $item) {
            $key = $item->product()->selector()->value();
            if (isset($bySelector[$key])) {
                throw new InvalidArgumentException(sprintf('Duplicate selector "%s".', $key));
            }
            $bySelector[$key] = $item;
        }

        $this->items = $bySelector;
    }

    public function bySelector(Selector $selector): ?Item
    {
        return $this->items[$selector->value()] ?? null;
    }

    public function has(Selector $selector): bool
    {
        return isset($this->items[$selector->value()]);
    }

    public function dispense(Selector $selector): self
    {
        return $this->replace($selector, $this->require($selector)->dispense());
    }

    public function restock(Selector $selector, int $count): self
    {
        return $this->replace($selector, $this->require($selector)->restock($count));
    }

    /**
     * @return list<Item>
     */
    public function items(): array
    {
        return array_values($this->items);
    }

    private function require(Selector $selector): Item
    {
        return $this->bySelector($selector)
            ?? throw new InvalidArgumentException(sprintf('Unknown selector "%s".', $selector->value()));
    }

    private function replace(Selector $selector, Item $item): self
    {
        $items = $this->items;
        $items[$selector->value()] = $item;

        return new self(...array_values($items));
    }
}
