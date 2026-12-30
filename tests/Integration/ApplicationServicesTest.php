<?php

declare(strict_types=1);

namespace VendingMachine\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use VendingMachine\Application\DescribeMachine;
use VendingMachine\Application\InsertCoin;
use VendingMachine\Application\ReturnCoins;
use VendingMachine\Application\SelectProduct;
use VendingMachine\Application\ServiceMachine;
use VendingMachine\Domain\Change\BoundedChangeStrategy;
use VendingMachine\Domain\Coin;
use VendingMachine\Domain\CoinBundle;
use VendingMachine\Domain\Escrow;
use VendingMachine\Domain\Item;
use VendingMachine\Domain\ItemInventory;
use VendingMachine\Domain\Money;
use VendingMachine\Domain\Output\CoinReturned;
use VendingMachine\Domain\Output\Dispensed;
use VendingMachine\Domain\Output\RefusalReason;
use VendingMachine\Domain\Output\Refused;
use VendingMachine\Domain\Persistence\VendingMachineRepository;
use VendingMachine\Domain\Product;
use VendingMachine\Domain\Selector;
use VendingMachine\Domain\VendingMachine;
use VendingMachine\Domain\VendingMachineId;
use VendingMachine\Infrastructure\Persistence\AssemblingVendingMachineRepository;
use VendingMachine\Infrastructure\Persistence\InMemory\InMemoryStore;

final class ApplicationServicesTest extends TestCase
{
    private VendingMachineId $id;
    private InMemoryStore $store;
    private AssemblingVendingMachineRepository $machines;

    protected function setUp(): void
    {
        $this->id = VendingMachineId::fromString('vm-1');
        $this->store = new InMemoryStore();
        $this->store->saveItems($this->id, new ItemInventory(
            new Item(new Product('water', 'Water', Selector::fromString('WATER'), Money::fromCents(65)), 5),
            new Item(new Product('soda', 'Soda', Selector::fromString('SODA'), Money::fromCents(150)), 0),
        ));
        $this->store->saveBank($this->id, CoinBundle::fromCounts([25 => 5, 10 => 5]));
        $this->store->saveEscrow($this->id, Escrow::empty());

        $this->machines = new AssemblingVendingMachineRepository(
            $this->store,
            $this->store,
            $this->store,
            new BoundedChangeStrategy(),
        );
    }

    private function sel(string $code): Selector
    {
        return Selector::fromString($code);
    }

    #[Test]
    public function inserting_a_coin_increases_the_balance(): void
    {
        $insert = new InsertCoin($this->store);
        $describe = new DescribeMachine($this->store, $this->store, $this->store);

        $result = $insert->insert($this->id, Coin::C100);

        self::assertTrue($result->isOk());
        self::assertSame([], $result->outputs());
        self::assertTrue($describe->insertedAmount($this->id)->equals(Money::fromCents(100)));
    }

    #[Test]
    public function returning_coins_gives_them_back_and_empties_the_escrow(): void
    {
        $insert = new InsertCoin($this->store);
        $return = new ReturnCoins($this->store);
        $describe = new DescribeMachine($this->store, $this->store, $this->store);

        $insert->insert($this->id, Coin::C25);
        $insert->insert($this->id, Coin::C10);

        $result = $return->returnAll($this->id);

        self::assertTrue($result->isOk());
        self::assertEquals([new CoinReturned(Coin::C25), new CoinReturned(Coin::C10)], $result->outputs());
        self::assertTrue($describe->insertedAmount($this->id)->isZero());
    }

    #[Test]
    public function selecting_a_product_vends_it_and_returns_change(): void
    {
        $insert = new InsertCoin($this->store);
        $select = new SelectProduct($this->machines, $this->store);

        $insert->insert($this->id, Coin::C100); // 1.00 for a 0.65 water

        $result = $select->select($this->id, $this->sel('WATER'));

        self::assertTrue($result->isOk());
        self::assertInstanceOf(Dispensed::class, $result->outputs()[0]);
        self::assertSame('Water', $result->outputs()[0]->product()->name());

        $change = CoinBundle::empty();
        foreach ($result->outputs() as $output) {
            if ($output instanceof CoinReturned) {
                $change = $change->add($output->coin());
            }
        }
        self::assertTrue($change->equals(CoinBundle::fromCounts([25 => 1, 10 => 1]))); // 0.35

        // Escrow emptied; bank absorbed the 1.00 and lost the change.
        self::assertTrue($this->store->getEscrow($this->id)->isEmpty());
        self::assertTrue($this->store->getBank($this->id)->equals(CoinBundle::fromCounts([100 => 1, 25 => 4, 10 => 4])));
    }

    #[Test]
    public function selecting_an_empty_slot_is_a_refusal_that_keeps_the_money(): void
    {
        $insert = new InsertCoin($this->store);
        $select = new SelectProduct($this->machines, $this->store);

        $insert->insert($this->id, Coin::C100);
        $insert->insert($this->id, Coin::C100);

        $result = $select->select($this->id, $this->sel('SODA')); // soda stock is 0

        // A refusal is a successful action carrying a Refused output, not a failed result.
        self::assertTrue($result->isOk());
        self::assertEquals([new Refused(RefusalReason::OutOfStock)], $result->outputs());
        self::assertTrue($this->store->getEscrow($this->id)->total()->equals(Money::fromCents(200)));
    }

    #[Test]
    public function a_refused_selection_is_not_persisted_but_a_vend_is(): void
    {
        // A repository spy that counts writes, wrapping the real assembler.
        $spy = new class ($this->machines) implements VendingMachineRepository {
            public int $saves = 0;

            public function __construct(private readonly VendingMachineRepository $inner)
            {
            }

            public function get(VendingMachineId $id): VendingMachine
            {
                return $this->inner->get($id);
            }

            public function save(VendingMachine $machine): void
            {
                ++$this->saves;
                $this->inner->save($machine);
            }
        };
        $select = new SelectProduct($spy, $this->store);

        $select->select($this->id, $this->sel('SODA')); // out of stock -> refused
        self::assertSame(0, $spy->saves, 'A refusal must not write.');

        (new InsertCoin($this->store))->insert($this->id, Coin::C100);
        $select->select($this->id, $this->sel('WATER')); // vend
        self::assertSame(1, $spy->saves, 'A successful vend writes exactly once.');
    }

    #[Test]
    public function servicing_restocks_items_and_sets_coins(): void
    {
        $service = new ServiceMachine($this->machines, $this->store);

        $result = $service->service($this->id, [100 => 3], ['SODA' => 4]);

        self::assertTrue($result->isOk());
        self::assertSame(4, $this->store->getItems($this->id)->bySelector($this->sel('SODA'))?->count());
        self::assertSame(3, $this->store->getBank($this->id)->count(Coin::C100));
    }

    #[Test]
    public function servicing_an_unknown_product_is_rejected_atomically(): void
    {
        $service = new ServiceMachine($this->machines, $this->store);

        $result = $service->service($this->id, [25 => 9], ['COLA' => 4]);

        self::assertFalse($result->isOk());
        self::assertStringContainsString('COLA', (string) $result->error());
        // Nothing applied: the coin section must not have taken effect either.
        self::assertTrue($this->store->getBank($this->id)->equals(CoinBundle::fromCounts([25 => 5, 10 => 5])));
    }

    #[Test]
    public function servicing_an_unaccepted_coin_is_rejected_atomically(): void
    {
        $service = new ServiceMachine($this->machines, $this->store);

        $result = $service->service($this->id, [50 => 1], ['WATER' => 9]);

        self::assertFalse($result->isOk());
        self::assertStringContainsString('not an accepted coin', (string) $result->error());
        // Rejected at the coin section, so the item section never applied.
        self::assertSame(5, $this->store->getItems($this->id)->bySelector($this->sel('WATER'))?->count());
    }

    #[Test]
    public function servicing_a_negative_count_is_rejected_atomically(): void
    {
        $service = new ServiceMachine($this->machines, $this->store);

        $result = $service->service($this->id, [], ['WATER' => -3]);

        self::assertFalse($result->isOk());
        self::assertStringContainsString('cannot be negative', (string) $result->error());
        self::assertSame(5, $this->store->getItems($this->id)->bySelector($this->sel('WATER'))?->count());
    }
}
